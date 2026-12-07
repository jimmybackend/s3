<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\System;

use RuntimeException;

/** Local admission lease shared by ZIP and Federation producers in the same temporary directory. */
final class LocalDiskAdmission
{
    private const MIN_RESERVE = 536870912;
    private const MESSAGE = 'Capacidad insuficiente o nodo ocupado. Cancela o abre FastDrive para comprobar su capacidad: https://fastdrive.esforzados.com/';

    private function __construct(private mixed $lock) {}

    public static function requiredBytes(int $sourceBytes, int $entries): int
    {
        if ($sourceBytes < 0 || $entries < 1 || $entries > 1000 ||
            $sourceBytes > intdiv(PHP_INT_MAX - 16777216 - $entries * 65536, 3)) {
            throw new RuntimeException(self::MESSAGE, 507);
        }
        // Original files + archive + bounded metadata and compression overhead.
        return $sourceBytes * 3 + $entries * 65536 + 16777216;
    }

    public static function federationBytes(int $sourceBytes): int
    {
        if ($sourceBytes < 0 || $sourceBytes > 5368709120) {
            throw new RuntimeException(self::MESSAGE, 507);
        }
        // Parts and assembled file coexist; allow extra space for transfer overhead.
        return $sourceBytes * 3 + 16777216;
    }

    public static function mediaBytes(int $sourceBytes): int
    {
        if ($sourceBytes <= 0 || $sourceBytes > 8589934592) throw new RuntimeException(self::MESSAGE, 507);
        return $sourceBytes * 3 + 16777216;
    }

    public static function officeBytes(int $sourceBytes): int
    {
        if ($sourceBytes < 0 || $sourceBytes > intdiv(PHP_INT_MAX - 16777216, 3)) throw new RuntimeException(self::MESSAGE, 507);
        return $sourceBytes * 3 + 16777216;
    }

    public static function permits(int $required, int $free, int $total): bool
    {
        if ($required <= 0 || $total <= 0 || $free < 0 || $free > $total) return false;
        $reserve = max(self::MIN_RESERVE, intdiv($total, 10));
        return $free >= $reserve && $required <= $free - $reserve;
    }

    public static function acquire(string $directory, int $required): self
    {
        $directory = realpath($directory);
        if ($directory === false || !is_dir($directory) || !function_exists('posix_geteuid')) {
            throw new RuntimeException(self::MESSAGE, 507);
        }
        $lockDirectory = $directory;
        $lockName = '.arcadecloud-zip-admission.lock';
        $configured = trim((string)(getenv('ARCADECLOUD_DISK_ADMISSION_LOCK_DIR') ?: ''));
        if ($configured !== '') {
            $lockDirectory = realpath($configured);
            $volume = @stat($directory);
            $lockStat = $lockDirectory !== false ? @stat($lockDirectory) : false;
            if ($lockDirectory === false || !is_array($volume) || !is_array($lockStat) ||
                !is_dir($lockDirectory) || $lockStat['uid'] !== posix_geteuid() ||
                ($lockStat['mode'] & 0077) !== 0) {
                throw new RuntimeException(self::MESSAGE, 507);
            }
            return self::acquireReservation($directory, $lockDirectory, (string)$volume['dev'], $required);
        }
        $path = $lockDirectory . '/' . $lockName;
        // Never unlink this inode while other processes might hold it.
        $handle = @fopen($path, 'x+b');
        if (is_resource($handle)) {
            @chmod($path, 0600);
        } else {
            $before = @lstat($path);
            if (!is_array($before) || ($before['mode'] & 0170000) !== 0100000 ||
                $before['uid'] !== posix_geteuid() || ($before['mode'] & 0077) !== 0) {
                throw new RuntimeException(self::MESSAGE, 507);
            }
            $handle = @fopen($path, 'r+b');
        }
        if (!is_resource($handle)) throw new RuntimeException(self::MESSAGE, 507);
        try {
            clearstatcache(true, $path);
            $actual = fstat($handle);
            $named = @lstat($path);
            if (!is_array($actual) || !is_array($named) ||
                ($named['mode'] & 0170000) !== 0100000 ||
                $actual['uid'] !== posix_geteuid() || ($actual['mode'] & 0077) !== 0 ||
                $actual['ino'] !== $named['ino'] || $actual['dev'] !== $named['dev'] ||
                !flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException(self::MESSAGE, 507);
            }
            $free = @disk_free_space($directory);
            $total = @disk_total_space($directory);
            if ($free === false || $total === false || !self::permits($required, (int)$free, (int)$total)) {
                throw new RuntimeException(self::MESSAGE, 507);
            }
            return new self($handle);
        } catch (\Throwable $error) {
            fclose($handle);
            throw $error;
        }
    }

    /**
     * Exclude admissions for the temporary directory's device until maintenance ends.
     * This protects only producers sharing the same UID, namespace and configuration.
     * No free-space requirement: maintenance must remain possible on a full disk.
     */
    public static function acquireMaintenance(string $directory): self
    {
        $directory = realpath($directory);
        if ($directory === false || !is_dir($directory) || !function_exists('posix_geteuid')) {
            throw new RuntimeException(self::MESSAGE, 507);
        }
        $configured = trim((string)(getenv('ARCADECLOUD_DISK_ADMISSION_LOCK_DIR') ?: ''));
        if ($configured === '') {
            $mutex = self::openPrivate($directory . '/.arcadecloud-zip-admission.lock');
            try {
                if (!flock($mutex, LOCK_EX | LOCK_NB)) throw new RuntimeException(self::MESSAGE, 507);
                return new self($mutex);
            } catch (\Throwable $error) {
                fclose($mutex);
                throw $error;
            }
        }
        $root = realpath($configured);
        $volume = @stat($directory);
        $s = $root !== false ? @stat($root) : false;
        if ($root === false || !is_array($s) || !is_array($volume) || !is_dir($root) ||
            $s['uid'] !== posix_geteuid() || ($s['mode'] & 0077) !== 0) {
            throw new RuntimeException(self::MESSAGE, 507);
        }
        $device = (string)$volume['dev'];
        $mutex = self::openPrivate($root . '/.disk-' . $device . '.mutex');
        try {
            if (!flock($mutex, LOCK_EX | LOCK_NB)) throw new RuntimeException(self::MESSAGE, 507);
            if (self::readReservations($root, $device, true)['active'] !== 0) {
                throw new RuntimeException(self::MESSAGE, 507);
            }
            return new self($mutex);
        } catch (\Throwable $error) {
            fclose($mutex);
            throw $error;
        }
    }

    private static function acquireReservation(string $directory, string $root, string $device, int $required): self
    {
        $mutex = self::openPrivate($root . '/.disk-' . $device . '.mutex');
        try {
            if (!flock($mutex, LOCK_EX | LOCK_NB)) throw new RuntimeException(self::MESSAGE, 507);
            $committed = self::readReservations($root, $device, true);
            $free = @disk_free_space($directory);
            $total = @disk_total_space($directory);
            if ($committed['active'] >= 256 || $free === false || $total === false || $committed['bytes'] > $free ||
                !self::permits($required, (int)$free - $committed['bytes'], (int)$total)) {
                throw new RuntimeException(self::MESSAGE, 507);
            }
            $path = $root . '/.disk-' . $device . '-' . bin2hex(random_bytes(16)) . '.lease';
            $lease = self::openPrivate($path);
            try {
                if (!flock($lease, LOCK_EX | LOCK_NB)) throw new RuntimeException(self::MESSAGE, 507);
                $record = (string)$required;
                if (fwrite($lease, $record) !== strlen($record) || !fflush($lease)) throw new RuntimeException(self::MESSAGE, 507);
                return new self($lease);
            } catch (\Throwable $error) {
                @unlink($path);
                fclose($lease);
                throw $error;
            }
        } finally { fclose($mutex); }
    }

    private static function openPrivate(string $path, bool $create = true): mixed
    {
        $handle = $create ? @fopen($path, 'x+b') : false;
        if (is_resource($handle)) @chmod($path, 0600);
        else {
            $s = @lstat($path);
            if (!is_array($s) || ($s['mode'] & 0170000) !== 0100000 || $s['uid'] !== posix_geteuid() || ($s['mode'] & 0077) !== 0) throw new RuntimeException(self::MESSAGE, 507);
            $handle = @fopen($path, 'r+b');
        }
        if (!is_resource($handle)) throw new RuntimeException(self::MESSAGE, 507);
        clearstatcache(true, $path);
        $s = @lstat($path); $h = fstat($handle);
        if (!is_array($s) || !is_array($h) || ($s['mode'] & 0170000) !== 0100000 ||
            $h['uid'] !== posix_geteuid() || ($h['mode'] & 0077) !== 0 ||
            $s['ino'] !== $h['ino'] || $s['dev'] !== $h['dev']) {
            fclose($handle); throw new RuntimeException(self::MESSAGE, 507);
        }
        return $handle;
    }

    /** Caller holds the device mutex. Locked files are active, never expire by time. */
    private static function readReservations(string $root, string $device, bool $cleanup): array
    {
        $files = glob($root . '/.disk-' . $device . '-*.lease', GLOB_NOSORT);
        if ($files === false || count($files) > 256) throw new RuntimeException(self::MESSAGE, 507);
        $sum = 0; $active = 0;
        foreach ($files as $path) {
            $h = self::openPrivate($path, false);
            try {
                if (flock($h, LOCK_EX | LOCK_NB)) {
                    if ($cleanup && !@unlink($path)) throw new RuntimeException(self::MESSAGE, 507);
                    continue;
                }
                rewind($h);
                $value = filter_var(stream_get_contents($h, 32), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($value === false || $value > PHP_INT_MAX - $sum) throw new RuntimeException(self::MESSAGE, 507);
                $sum += $value; ++$active;
            } finally { fclose($h); }
        }
        return ['bytes' => $sum, 'active' => $active];
    }

    /** Aggregate only: no paths, process IDs, or user identities. */
    public static function snapshot(string $directory): array
    {
        $configured = trim((string)(getenv('ARCADECLOUD_DISK_ADMISSION_LOCK_DIR') ?: ''));
        if ($configured === '' || !function_exists('posix_geteuid')) return ['available' => false];
        $root = realpath($configured);
        $volume = @stat($directory);
        $s = $root !== false ? @stat($root) : false;
        if ($root === false || !is_array($s) || !is_array($volume) || !is_dir($root) ||
            $s['uid'] !== posix_geteuid() || ($s['mode'] & 0077) !== 0) return ['available' => false];
        try {
            $mutex = self::openPrivate($root . '/.disk-' . $volume['dev'] . '.mutex', false);
            try {
                if (!flock($mutex, LOCK_EX | LOCK_NB)) return ['available' => false];
                $r = self::readReservations($root, (string)$volume['dev'], false);
                $free = @disk_free_space($directory); $total = @disk_total_space($directory);
                if ($free === false || $total === false || $total <= 0 || $free < 0 || $free > $total) return ['available' => false];
                $reserve = max(self::MIN_RESERVE, intdiv((int)$total, 10));
                return ['available' => true, 'committed_bytes' => $r['bytes'], 'active' => $r['active'],
                    'free_bytes' => (int)$free, 'reserve_bytes' => $reserve,
                    'admissible_bytes' => max(0, (int)$free - $reserve - $r['bytes'])];
            } finally { fclose($mutex); }
        } catch (\Throwable) { return ['available' => false]; }
    }

    public function release(): void
    {
        if (is_resource($this->lock)) fclose($this->lock);
        $this->lock = null;
    }

    public function __destruct() { $this->release(); }
}
