<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\System;

use RuntimeException;

/** Private, per-operation ZIP workspace. Only this protocol is eligible for reaping. */
final class ZipWorkDirectory
{
    public const ROOT_NAME = 'arcadecloud-zip-work-v1';
    public const FEDERATION_ROOT_NAME = 'arcadecloud-federation-work-v1';
    private const AGE = 86400;
    private function __construct(public readonly string $path, private mixed $lease, private string $kind) {}

    public static function create(string $base, string $kind = 'zip'): self
    {
        $root = self::root($base, true, $kind);
        if ($root === null) throw new RuntimeException('Directorio ZIP privado no disponible.', 507);
        $gate = self::lock($root . '/.gate', true);
        if (!is_resource($gate)) throw new RuntimeException('Bloqueo ZIP no disponible.', 507);
        try {
            if (!flock($gate, LOCK_EX | LOCK_NB)) throw new RuntimeException('Mantenimiento ZIP en curso.', 507);
            $path = $root . '/' . bin2hex(random_bytes(16));
            if (!@mkdir($path, 0700)) throw new RuntimeException('No se pudo crear el espacio ZIP.', 507);
            $lease = self::lock($path . '/.lease', true);
            if (!is_resource($lease) || !flock($lease, LOCK_EX | LOCK_NB)) {
                if (is_resource($lease)) fclose($lease);
                // Leave incomplete creation untouched: never remove a lock inode
                // if ownership of that inode could not be verified.
                throw new RuntimeException('No se pudo proteger el espacio ZIP.', 507);
            }
            return new self($path, $lease, $kind);
        } finally { fclose($gate); }
    }

    /** Normal completion removes only known files. Unknown files remain untouched. */
    public function cleanup(): void
    {
        if (!is_resource($this->lease)) return;
        try { self::removeContents($this->path, $this->lease, null, $this->kind); }
        finally { fclose($this->lease); $this->lease = null; }
    }

    public function __destruct() { $this->cleanup(); }

    /**
     * Unprivileged maintenance only. Exact protocol directories, never legacy
     * files in /tmp. A live flock wins over age, including very long downloads.
     */
    public static function reap(string $base, string $kind = 'zip'): array
    {
        $result = ['available' => false, 'removed_files' => 0, 'logical_bytes' => 0, 'workspaces' => 0, 'partial' => false];
        $root = self::root($base, false, $kind);
        if ($root === null) return $result;
        $gate = self::lock($root . '/.gate', false);
        if (!is_resource($gate)) return $result;
        try {
            if (!flock($gate, LOCK_EX | LOCK_NB)) return $result;
            $dir = @opendir($root);
            if (!is_resource($dir)) return $result;
            $result['available'] = true;
            $visited = 0; $deadline = microtime(true) + 0.25;
            try {
                while (($name = readdir($dir)) !== false) {
                    if (++$visited > 1024 || microtime(true) > $deadline || $result['workspaces'] >= 32) {
                        $result['partial'] = true; break;
                    }
                    if (!preg_match('/^[a-f0-9]{32}$/D', $name)) continue;
                    $path = $root . '/' . $name;
                    if (!self::privateDirectory($path)) continue;
                    $lease = self::lock($path . '/.lease', false);
                    if (!is_resource($lease)) continue;
                    try {
                        if (!flock($lease, LOCK_EX | LOCK_NB)) continue;
                        $stat = fstat($lease);
                        clearstatcache(true, $path);
                        $directoryStat = @lstat($path);
                        if (!is_array($stat) || !is_array($directoryStat) ||
                            max($stat['mtime'], $directoryStat['mtime']) > time() - self::AGE) continue;
                        $removed = self::removeContents($path, $lease, time() - self::AGE, $kind);
                        $result['removed_files'] += $removed['files'];
                        $result['logical_bytes'] += $removed['bytes'];
                        $result['workspaces'] += (int)$removed['complete'];
                    } finally { fclose($lease); }
                }
            } finally { closedir($dir); }
            return $result;
        } finally { fclose($gate); }
    }

    /** Count only leases demonstrably locked in this UID and temporary namespace. */
    public static function activeSnapshot(string $base, string $kind = 'zip'): array
    {
        $out = ['active' => null, 'partial' => true];
        $root = self::root($base, false, $kind);
        if ($root === null) return $out;
        $gate = self::lock($root . '/.gate', false);
        if (!is_resource($gate)) return $out;
        try {
            if (!flock($gate, LOCK_SH | LOCK_NB)) return $out;
            $dir = @opendir($root);
            if (!is_resource($dir)) return $out;
            $active = 0; $partial = false; $visited = 0; $deadline = microtime(true) + 0.05;
            try {
                while (($name = readdir($dir)) !== false) {
                    if (++$visited > 1024 || microtime(true) > $deadline) { $partial = true; break; }
                    if (!preg_match('/^[a-f0-9]{32}$/D', $name)) continue;
                    $path = $root . '/' . $name;
                    if (!self::privateDirectory($path)) { $partial = true; continue; }
                    $lease = self::lock($path . '/.lease', false);
                    if (!is_resource($lease)) { $partial = true; continue; }
                    try {
                        $blocked = 0;
                        if (!flock($lease, LOCK_SH | LOCK_NB, $blocked)) {
                            if ($blocked === 1) ++$active;
                            else $partial = true;
                        }
                    } finally { fclose($lease); }
                }
            } finally { closedir($dir); }
            return ['active' => $active, 'partial' => $partial];
        } finally { fclose($gate); }
    }

    private static function root(string $base, bool $create, string $kind): ?string
    {
        // This service is deliberately not a root cleanup helper.
        if (!function_exists('posix_geteuid') || posix_geteuid() === 0) return null;
        $base = realpath($base);
        if ($base === false || !is_dir($base)) return null;
        $root = self::storageRoot($base, $kind);
        if ($create && !is_dir($root)) @mkdir($root, 0700);
        return self::privateDirectory($root) ? $root : null;
    }

    public static function storageRoot(string $base, string $kind = 'zip'): string
    {
        $name = match ($kind) { 'zip' => self::ROOT_NAME, 'federation' => self::FEDERATION_ROOT_NAME, default => throw new RuntimeException('Tipo de espacio temporal no permitido.') };
        return rtrim($base, '/') . '/' . $name . '-' . (function_exists('posix_geteuid') ? posix_geteuid() : 'unknown');
    }

    private static function allowedName(string $name, string $kind): bool
    {
        return match ($kind) {
            'zip' => preg_match('/^(?:drive_zip_[a-f0-9]{32}\.zip|drive_s3_[a-f0-9]{32})$/D', $name) === 1,
            'federation' => preg_match('/^arcadecloud-(?:replica|range|multisource|share|drop-ingress)-[a-f0-9]{32}$/D', $name) === 1,
            default => false,
        };
    }

    /** Allocate a named private file without tempnam's fallback to global /tmp. */
    public function federationFile(string $type): string
    {
        if ($this->kind !== 'federation' || !is_resource($this->lease) ||
            !in_array($type, ['replica','range','multisource','share','drop-ingress'], true)) {
            throw new RuntimeException('Temporal Federation no permitido.', 507);
        }
        $path = $this->path . '/arcadecloud-' . $type . '-' . bin2hex(random_bytes(16));
        $h = @fopen($path, 'xb');
        if (!is_resource($h)) throw new RuntimeException('No se pudo crear temporal Federation.', 507);
        @chmod($path, 0600);
        fclose($h);
        return $path;
    }

    private static function privateDirectory(string $path): bool
    {
        clearstatcache(true, $path);
        $s = @lstat($path);
        return is_array($s) && ($s['mode'] & 0170000) === 0040000 &&
            $s['uid'] === posix_geteuid() && ($s['mode'] & 0077) === 0 && realpath($path) === $path;
    }

    private static function lock(string $path, bool $create): mixed
    {
        $h = $create ? @fopen($path, 'x+b') : false;
        if (is_resource($h)) @chmod($path, 0600);
        else {
            clearstatcache(true, $path);
            $s = @lstat($path);
            if (!self::privateFile($s)) return false;
            $h = @fopen($path, 'r+b');
        }
        if (!is_resource($h)) return false;
        clearstatcache(true, $path);
        $s = @lstat($path); $f = fstat($h);
        if (!self::privateFile($s) || !self::privateFile($f) || $s['ino'] !== $f['ino'] || $s['dev'] !== $f['dev']) {
            fclose($h); return false;
        }
        return $h;
    }

    private static function privateFile(mixed $s): bool
    {
        return is_array($s) && ($s['mode'] & 0170000) === 0100000 &&
            $s['uid'] === posix_geteuid() && ($s['mode'] & 0077) === 0 && $s['nlink'] === 1;
    }

    /** All entries validated before deletion; no recursive traversal. */
    private static function removeContents(string $path, mixed $lease, ?int $cutoff, string $kind): array
    {
        $out = ['files' => 0, 'bytes' => 0, 'complete' => false];
        if (!self::privateDirectory($path)) return $out;
        $dir = @opendir($path);
        if (!is_resource($dir)) return $out;
        $entries = []; $visited = 0;
        try {
            while (($name = readdir($dir)) !== false) {
                if (++$visited > 1010) return $out;
                if (in_array($name, ['.', '..', '.lease'], true)) continue;
                if (!self::allowedName($name, $kind)) return $out;
                $file = $path . '/' . $name;
                $s = @lstat($file);
                // The containing directory is mode 0700; some SDK-created files
                // have umask-dependent read bits, but never allow links or other owners.
                if (!is_array($s) || ($s['mode'] & 0170000) !== 0100000 ||
                    $s['uid'] !== posix_geteuid() || $s['nlink'] !== 1 ||
                    ($cutoff !== null && $s['mtime'] > $cutoff)) return $out;
                $entries[$file] = $s;
            }
        } finally { closedir($dir); }
        foreach ($entries as $file => $s) {
            clearstatcache(true, $file);
            $now = @lstat($file);
            if (!is_array($now) || $now['ino'] !== $s['ino'] || $now['dev'] !== $s['dev'] ||
                $now['mode'] !== $s['mode'] || $now['nlink'] !== 1 ||
                $now['size'] !== $s['size'] || $now['mtime'] !== $s['mtime'] || !@unlink($file)) return $out;
            ++$out['files']; $out['bytes'] += $s['size'];
        }
        // Directory names are random and never reused. Remove lease only after
        // all work files are gone, while still holding its lock.
        $lockPath = $path . '/.lease';
        clearstatcache(true, $lockPath);
        $named = @lstat($lockPath); $opened = fstat($lease);
        if (self::privateFile($named) && self::privateFile($opened) &&
            $named['ino'] === $opened['ino'] && $named['dev'] === $opened['dev'] && @unlink($lockPath)) {
            $out['complete'] = @rmdir($path);
        }
        return $out;
    }
}
