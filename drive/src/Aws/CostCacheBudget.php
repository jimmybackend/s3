<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Aws;

/** Optional, bounded local Cost Explorer cache; never touches accounting data. */
final class CostCacheBudget
{
    public const LIMIT = 33554432;
    private const ENTRY_LIMIT = 262144;
    private const TTL = 3600;
    private const MAX_SCAN = 4096;

    public function __construct(private string $directory, private int $limit = self::LIMIT) {}

    private static function validName(string $name): bool
    {
        return preg_match('/^(?:summary|[a-f0-9]{64})\.json$/D', $name) === 1;
    }

    public function read(string $name): ?array
    {
        if (!self::validName($name) || is_link($this->directory)) return null;
        $path = rtrim($this->directory, '/') . '/' . $name;
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path)) return null;
        $stat = @lstat($path);
        if (!is_array($stat) || $stat['mtime'] <= time() - self::TTL || $stat['size'] > self::ENTRY_LIMIT) return null;
        $raw = @file_get_contents($path, false, null, 0, self::ENTRY_LIMIT + 1);
        if (!is_string($raw) || strlen($raw) > self::ENTRY_LIMIT) return null;
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    public function write(string $name, array $payload): bool
    {
        if (!self::validName($name)) return false;
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || strlen($json) > min(self::ENTRY_LIMIT, $this->limit)) return false;
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) return false;
        $root = realpath($this->directory);
        if ($root === false || is_link($this->directory) || !function_exists('posix_geteuid')) return false;
        $rootStat = @stat($root);
        if (!is_array($rootStat) || $rootStat['uid'] !== posix_geteuid() || ($rootStat['mode'] & 0002) !== 0) return false;
        $lockPath = $root . '/.cost-cache-budget.lock';
        if (is_link($lockPath)) return false;
        $lock = @fopen($lockPath, 'x+b');
        if (is_resource($lock)) @chmod($lockPath, 0600);
        else {
            $s = @lstat($lockPath);
            if (!is_array($s) || ($s['mode'] & 0170000) !== 0100000 || $s['uid'] !== posix_geteuid() || ($s['mode'] & 0077) !== 0) return false;
            $lock = @fopen($lockPath, 'r+b');
        }
        if (!is_resource($lock)) return false;
        try {
            clearstatcache(true, $lockPath);
            $s = @lstat($lockPath); $h = fstat($lock);
            if (!is_array($s) || !is_array($h) || ($s['mode'] & 0170000) !== 0100000 ||
                $h['uid'] !== posix_geteuid() || ($h['mode'] & 0077) !== 0 || $s['ino'] !== $h['ino'] ||
                $s['dev'] !== $h['dev'] || !flock($lock, LOCK_EX | LOCK_NB)) return false;
            $entries = []; $total = 0; $visited = 0;
            $dir = @opendir($root);
            if (!is_resource($dir)) return false;
            $deadline = microtime(true) + 0.05;
            try {
                while (($entry = readdir($dir)) !== false) {
                    if (++$visited > self::MAX_SCAN || microtime(true) > $deadline) return false;
                    if (!self::validName($entry)) continue;
                    $path = $root . '/' . $entry;
                    $stat = @lstat($path);
                    if (!is_array($stat) || ($stat['mode'] & 0170000) !== 0100000) continue;
                    $entries[$entry] = $stat;
                    $total += $stat['size'];
                }
            } finally { closedir($dir); }
            $old = $entries[$name]['size'] ?? 0;
            $size = strlen($json);
            $removed = 0;
            foreach ($entries as $entry => $stat) {
                if ($entry === $name || $stat['mtime'] > time() - self::TTL || $removed >= 128) continue;
                $path = $root . '/' . $entry;
                clearstatcache(true, $path);
                $current = @lstat($path);
                if (!is_array($current) || ($current['mode'] & 0170000) !== 0100000 ||
                    $current['ino'] !== $stat['ino'] || $current['dev'] !== $stat['dev'] ||
                    $current['mtime'] !== $stat['mtime'] || $current['size'] !== $stat['size']) continue;
                if (@unlink($path)) { $total -= $stat['size']; ++$removed; }
            }
            // Never evict a fresh result just to admit a new one.
            if ($total - $old + $size > $this->limit) return false;
            $free = @disk_free_space($root); $capacity = @disk_total_space($root);
            if ($free === false || $capacity === false || $capacity <= 0 ||
                $free - max(536870912, $capacity / 10) < $size + 65536) return false;
            $target = $root . '/' . $name;
            if (is_link($target) || (file_exists($target) && !is_file($target))) return false;
            $tmp = $target . '.tmp-' . bin2hex(random_bytes(8));
            $fh = @fopen($tmp, 'xb');
            if (!is_resource($fh)) return false;
            try {
                @chmod($tmp, 0600);
                if (fwrite($fh, $json) !== $size || !fflush($fh)) return false;
                fclose($fh); $fh = null;
                return @rename($tmp, $target);
            } finally {
                if (is_resource($fh)) fclose($fh);
                if (is_file($tmp)) @unlink($tmp);
            }
        } finally { fclose($lock); }
    }
}
