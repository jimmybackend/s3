<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\System;

use mysqli;

/** Read-only, scoped counts. Records are not equivalent to live workers. */
final class NodeOperationCounts
{
    public static function snapshot(mysqli $db, string $instanceId): array
    {
        $temp = sys_get_temp_dir();
        $uploadDir = trim((string)(getenv('ARCADECLOUD_UPLOAD_TASK_DIR') ?: ''));
        if ($uploadDir === '') $uploadDir = $temp . '/arcadecloud-drive-upload-tasks';
        return [
            'zip' => ZipWorkDirectory::activeSnapshot($temp),
            'federation' => ZipWorkDirectory::activeSnapshot($temp, 'federation'),
            'uploads' => self::uploadRecords($uploadDir),
            'media' => self::databaseCounts($db, "SELECT Status, COUNT(*) AS n FROM MediaProcessingJobs WHERE Status IN ('queued','running','cancel_requested') GROUP BY Status", ['queued','running','cancel_requested']),
            'office' => $instanceId === '' ? null : self::databaseCounts($db, "SELECT Status, COUNT(*) AS n FROM OfficeDocumentSessions WHERE InstanceId=? AND Status IN ('preparing','ready','syncing','conflict') GROUP BY Status", ['preparing','ready','syncing','conflict'], $instanceId),
            'book_ai' => self::lockBusy($temp . '/arcadecloud-book-layout-v1/budget.lock'),
            'external_ai' => null,
            'sample_at' => gmdate('c'),
        ];
    }

    /** Observe only existing files, never instantiate a store that creates/chmods directories. */
    public static function uploadRecords(string $directory): array
    {
        $out = ['available'=>false,'partial'=>true,'queued'=>0,'running_recent'=>0,'running_unconfirmed'=>0];
        if (!function_exists('posix_geteuid') || is_link($directory)) return $out;
        $root = realpath($directory);
        if ($root === false) return $out;
        $s = @lstat($root);
        if (!is_array($s) || ($s['mode'] & 0170000) !== 0040000 || $s['uid'] !== posix_geteuid() || ($s['mode'] & 0077) !== 0) return $out;
        $dir = @opendir($root);
        if (!is_resource($dir)) return $out;
        $out['available'] = true; $out['partial'] = false;
        $deadline = microtime(true) + 0.05; $visited = 0; $cutoff = time() - 900;
        try {
            while (($name = readdir($dir)) !== false) {
                if (++$visited > 2048 || microtime(true) > $deadline) { $out['partial'] = true; break; }
                if (!preg_match('/^[a-f0-9]{64}\.json$/D', $name)) continue;
                $path = $root . '/' . $name;
                $h = self::openExisting($path);
                if (!is_resource($h)) { $out['partial'] = true; continue; }
                try {
                    if (!flock($h, LOCK_SH | LOCK_NB)) { $out['partial'] = true; continue; }
                    $raw = stream_get_contents($h, 65537);
                    $job = is_string($raw) && strlen($raw) <= 65536 ? json_decode($raw, true) : null;
                    if (!is_array($job) || !is_string($job['id'] ?? null) ||
                        hash('sha256', $job['id']) . '.json' !== $name || (int)($job['user_id'] ?? 0) <= 0) {
                        $out['partial'] = true; continue;
                    }
                    if (in_array($job['status'] ?? '', ['queued','pending'], true)) ++$out['queued'];
                    elseif (($job['status'] ?? '') === 'running') {
                        $stamp = strtotime((string)($job['updated_at'] ?? ''));
                        ++$out[$stamp !== false && $stamp >= $cutoff && $stamp <= time()+60 ? 'running_recent' : 'running_unconfirmed'];
                    }
                } finally { fclose($h); }
            }
        } finally { closedir($dir); }
        return $out;
    }

    private static function openExisting(string $path): mixed
    {
        clearstatcache(true, $path);
        $s = @lstat($path);
        if (!is_array($s) || ($s['mode'] & 0170000) !== 0100000 || $s['uid'] !== posix_geteuid() || $s['nlink'] !== 1 || ($s['mode'] & 0077) !== 0) return false;
        $h = @fopen($path, 'rb');
        if (!is_resource($h)) return false;
        $f = fstat($h);
        if (!is_array($f) || $f['ino'] !== $s['ino'] || $f['dev'] !== $s['dev']) { fclose($h); return false; }
        return $h;
    }

    /** Budget lock includes cache lookup and formatting; not a paid inference counter. */
    public static function lockBusy(string $path): ?bool
    {
        if (!function_exists('posix_geteuid')) return null;
        $h = self::openExisting($path);
        if (!is_resource($h)) return null;
        try {
            $blocked = 0;
            if (flock($h, LOCK_SH | LOCK_NB, $blocked)) return false;
            return $blocked === 1 ? true : null;
        } finally { fclose($h); }
    }

    private static function databaseCounts(mysqli $db, string $sql, array $statuses, ?string $instance = null): ?array
    {
        $stmt = null;
        try {
            $stmt = $db->prepare($sql);
            if (!$stmt) return null;
            if ($instance !== null) $stmt->bind_param('s', $instance);
            if (!$stmt->execute()) return null;
            $result = $stmt->get_result();
            if (!$result) return null;
            $out = array_fill_keys($statuses, 0);
            try {
                while ($row = $result->fetch_assoc()) {
                    if (!array_key_exists($row['Status'], $out) || !is_numeric($row['n'])) return null;
                    $out[$row['Status']] = (int)$row['n'];
                }
            } finally { $result->free(); }
            return $out;
        } catch (\Throwable) { return null; }
        finally { if ($stmt) $stmt->close(); }
    }
}
