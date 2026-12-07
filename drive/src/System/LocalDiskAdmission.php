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
            $lockName = '.arcadecloud-disk-' . (string)$volume['dev'] . '.lock';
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

    public function release(): void
    {
        if (is_resource($this->lock)) fclose($this->lock);
        $this->lock = null;
    }

    public function __destruct() { $this->release(); }
}
