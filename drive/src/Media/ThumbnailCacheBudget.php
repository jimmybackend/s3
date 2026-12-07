<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Media;

/**
 * Local-only JPEG payload budget. Never follows symlinks or removes lock files.
 * Writers are serialized; eviction skips entries being generated. Unknown
 * inventory or capacity means bypass the optional local cache, not the preview.
 */
final class ThumbnailCacheBudget
{
    public const DEFAULT_BYTES = 268435456;
    public const MAX_AGE = 604800;
    private const MAX_ENTRIES = 20000;
    private const SCAN_SECONDS = 0.15;
    private const RESERVE_BYTES = 536870912;

    public function __construct(private string $root, private int $limit = self::DEFAULT_BYTES) {}

    public static function configuredLimit(): int
    {
        $raw = getenv('ARCADECLOUD_THUMBNAIL_CACHE_BYTES');
        if ($raw === false || $raw === '') return self::DEFAULT_BYTES;
        $value = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483648]]);
        return $value === false ? self::DEFAULT_BYTES : $value;
    }

    /** The caller already holds the per-entry generation lock. */
    public function write(string $path, string $bytes): bool
    {
        $size = strlen($bytes);
        if ($size === 0 || $this->limit <= 0 || $size > $this->limit || $size > 16777216) return false;
        $root = realpath($this->root);
        if ($root === false || is_link($this->root) || !is_dir($root)) return false;
        if (!$this->validPath($root, $path)) return false;
        $lockPath = $root . '/.payload-budget.lock';
        $gate = self::openLock($lockPath, true);
        if (!is_resource($gate)) return false;
        try {
            if (!flock($gate, LOCK_EX | LOCK_NB)) return false;
            $entries = $this->inventory($root);
            if ($entries === null) return false;
            $total = array_sum(array_column($entries, 'size'));
            $existing = $entries[$path]['size'] ?? 0;
            uasort($entries, static fn(array $a, array $b): int => $a['mtime'] <=> $b['mtime']);
            $cutoff = time() - self::MAX_AGE;
            $removed = 0;
            foreach ($entries as $candidate => $meta) {
                if ($candidate === $path) continue;
                if ($meta['mtime'] >= $cutoff && $total - $existing + $size <= $this->limit) break;
                if ($removed >= 128) break;
                if ($this->evict($root, $candidate, $meta)) {
                    $total -= $meta['size'];
                    ++$removed;
                }
            }
            if ($total - $existing + $size > $this->limit) return false;
            $free = @disk_free_space($root);
            $capacity = @disk_total_space($root);
            if ($free === false || $capacity === false || $capacity <= 0 ||
                $free - max(self::RESERVE_BYTES, $capacity / 10) < $size + 65536) return false;
            if (!$this->validPath($root, $path)) return false;
            $tmp = $path . '.tmp-' . bin2hex(random_bytes(5));
            $fh = @fopen($tmp, 'xb');
            if (!is_resource($fh)) return false;
            try {
                @chmod($tmp, 0600);
                if (fwrite($fh, $bytes) !== $size || !fflush($fh)) return false;
                fclose($fh);
                $fh = null;
                return @rename($tmp, $path);
            } finally {
                if (is_resource($fh)) fclose($fh);
                if (is_file($tmp)) @unlink($tmp);
            }
        } finally {
            fclose($gate);
        }
    }

    private function validPath(string $root, string $path): bool
    {
        if (!str_starts_with($path, $root . '/')) return false;
        $relative = substr($path, strlen($root) + 1);
        if (!preg_match('~^[1-9][0-9]*/([a-f0-9]{2})/([a-f0-9]{64})\.jpg$~D', $relative, $m)
            || !str_starts_with($m[2], $m[1])) return false;
        return realpath(dirname($path)) === dirname($path) && !is_link($path)
            && (!file_exists($path) || is_file($path));
    }

    /** Exact three-level cache layout; never scan an arbitrary recursive tree. */
    private function inventory(string $root): ?array
    {
        $entries = [];
        $visited = 0;
        $deadline = microtime(true) + self::SCAN_SECONDS;
        $walk = function (string $directory, int $depth) use (&$walk, &$entries, &$visited, $deadline, $root): bool {
            $dir = @opendir($directory);
            if (!is_resource($dir)) return false;
            try {
                while (($name = readdir($dir)) !== false) {
                    if (++$visited > self::MAX_ENTRIES || microtime(true) > $deadline) return false;
                    if ($name === '.' || $name === '..') continue;
                    $path = $directory . '/' . $name;
                    if (is_link($path)) continue;
                    if ($depth < 2) {
                        $pattern = $depth === 0 ? '/^[1-9][0-9]*$/D' : '/^[a-f0-9]{2}$/D';
                        if (preg_match($pattern, $name) && is_dir($path)) {
                            if (realpath($path) !== $path || !$walk($path, $depth + 1)) return false;
                        }
                    } elseif ($this->validPath($root, $path) && is_file($path)) {
                        $stat = @lstat($path);
                        if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000) return false;
                        $entries[$path] = ['size' => max(0, (int)$stat['size']), 'mtime' => (int)$stat['mtime'],
                            'ino' => $stat['ino'], 'dev' => $stat['dev']];
                    }
                }
                return true;
            } finally { closedir($dir); }
        };
        return $walk($root, 0) ? $entries : null;
    }

    private function evict(string $root, string $path, array $meta): bool
    {
        // Existing writer takes entry lock before global lock; never wait here.
        // If an old cache entry has no generation lock, create a permanent one.
        $lock = self::openLock($path . '.lock', true);
        if (!is_resource($lock)) return false;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) return false;
            clearstatcache(true, $path);
            if (!$this->validPath($root, $path)) return false;
            $stat = @lstat($path);
            if (!is_array($stat) || $stat['ino'] !== $meta['ino'] || $stat['dev'] !== $meta['dev']
                || $stat['mtime'] !== $meta['mtime'] || $stat['size'] !== $meta['size']) return false;
            return @unlink($path);
        } finally { fclose($lock); }
    }

    private static function openLock(string $path, bool $create): mixed
    {
        if (is_link($path)) return false;
        $handle = $create ? @fopen($path, 'x+b') : false;
        if (is_resource($handle)) @chmod($path, 0600);
        else {
            $stat = @lstat($path);
            if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000) return false;
            $handle = @fopen($path, 'r+b');
        }
        if (!is_resource($handle)) return false;
        clearstatcache(true, $path);
        $named = @lstat($path);
        $opened = fstat($handle);
        if (!is_array($named) || !is_array($opened) || ($named['mode'] & 0170000) !== 0100000
            || $named['ino'] !== $opened['ino'] || $named['dev'] !== $opened['dev']) {
            fclose($handle);
            return false;
        }
        return $handle;
    }
}
