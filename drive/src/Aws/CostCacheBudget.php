<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Aws;

/** Shared local-only cache for account-level Cost Explorer results. */
final class CostCacheBudget
{
    public const LIMIT = 33554432;
    public const ENTRY_LIMIT = 262144;
    public const TTL = 3600;

    public static function read(string $path): ?array
    {
        if (is_link($path) || !is_file($path)) return null;
        $mtime = @filemtime($path);
        if ($mtime === false || time() - $mtime >= self::TTL) return null;
        $raw = @file_get_contents($path, false, null, 0, self::ENTRY_LIMIT + 1);
        if (!is_string($raw) || strlen($raw) > self::ENTRY_LIMIT) return null;
        $value = json_decode($raw, true);
        return is_array($value) ? $value : null;
    }

    public static function write(string $path, array $payload): bool
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || strlen($json) > self::ENTRY_LIMIT) return false;
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) return false;
        if (realpath($dir) !== $dir || !self::allowed(basename($path)) || is_link($path)) return false;
        $lockPath = $dir . '/.cost-cache-budget.lock';
        if (is_link($lockPath)) return false;
        $lock = @fopen($lockPath, 'c+b');
        if (!is_resource($lock)) return false;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) return false;
            $entries = @opendir($dir);
            if (!is_resource($entries)) return false;
            $total = 0; $old = []; $existing = 0; $visited = 0;
            $deadline = microtime(true) + 0.05;
            try {
                while (($name = readdir($entries)) !== false) {
                    if (++$visited > 4096 || microtime(true) > $deadline) return false;
                    if (!self::allowed($name)) continue;
                    $candidate = $dir . '/' . $name;
                    if (is_link($candidate) || !is_file($candidate)) continue;
                    $s = @lstat($candidate);
                    if (!is_array($s) || ($s['mode'] & 0170000) !== 0100000) return false;
                    $total += $s['size'];
                    if ($candidate === $path) $existing = $s['size'];
                    elseif ($s['mtime'] <= time() - 86400) $old[$candidate] = $s;
                }
            } finally { closedir($entries); }
            // Keep all fresh entries and preserve the existing one-hour read TTL.
            uasort($old, static fn(array $a, array $b): int => $a['mtime'] <=> $b['mtime']);
            foreach (array_slice($old, 0, 128, true) as $candidate => $s) {
                clearstatcache(true, $candidate);
                $now = @lstat($candidate);
                if (is_array($now) && ($now['mode'] & 0170000) === 0100000 &&
                    $now['ino'] === $s['ino'] && $now['dev'] === $s['dev'] &&
                    $now['mtime'] === $s['mtime'] && $now['size'] === $s['size'] && @unlink($candidate)) {
                    $total -= $s['size'];
                }
            }
            if ($total - $existing + strlen($json) > self::LIMIT) return false;
            $free = @disk_free_space($dir); $capacity = @disk_total_space($dir);
            if ($free === false || $capacity === false || $capacity <= 0 ||
                $free - max(536870912, $capacity / 10) < strlen($json) + 65536) return false;
            $tmp = $path . '.tmp-' . bin2hex(random_bytes(8));
            $h = @fopen($tmp, 'xb');
            if (!is_resource($h)) return false;
            try {
                @chmod($tmp, 0600);
                if (fwrite($h, $json) !== strlen($json) || !fflush($h)) return false;
                fclose($h); $h = null;
                return @rename($tmp, $path);
            } finally {
                if (is_resource($h)) fclose($h);
                if (is_file($tmp)) @unlink($tmp);
            }
        } finally { fclose($lock); }
    }

    private static function allowed(string $name): bool
    {
        return $name === 'summary.json' || preg_match('/^[a-f0-9]{64}\.json$/D', $name) === 1;
    }
}
