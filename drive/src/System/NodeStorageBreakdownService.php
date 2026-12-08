<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\System;

/** Bounded, read-only accounting on the same filesystem as Drive. */
final class NodeStorageBreakdownService
{
    private const TTL = 300;
    private const LABELS = [
        'os' => 'Sistema operativo', 'apps' => 'Aplicaciones web', 'git' => 'Repositorios Git',
        'database' => 'MariaDB / MySQL', 'nginx_logs' => 'Logs Nginx', 'php_logs' => 'Logs PHP',
        'system_logs' => 'Otros logs del sistema', 'swap' => 'Swap en disco', 'sessions' => 'Sesiones PHP',
        'thumbnails' => 'Miniaturas', 'ai' => 'Inteligencia artificial', 'zip' => 'Temporales ZIP',
        'federation' => 'FederationCloud', 'media' => 'Multimedia', 'tasks' => 'Tareas JSON',
        'office' => 'ArcadeCloud Office', 'temp' => 'Otros temporales',
    ];

    public function snapshot(string $diskPath): array
    {
        // No uncached recursive scanning from PHP-FPM when shared cache is unavailable.
        if (!function_exists('apcu_fetch') || !function_exists('apcu_add') || !apcu_enabled()) {
            return ['state' => 'unavailable', 'message' => 'Se requiere APCu activo para limitar las mediciones.', 'categories' => []];
        }
        $key = 'arcadecloud.node.storage.v3.' . hash('sha256', $diskPath);
        $cached = apcu_fetch($key, $hit);
        if ($hit && is_array($cached)) return $cached;
        if (!apcu_add($key . '.lock', 1, 30)) {
            return ['state' => 'unavailable', 'message' => 'Medición en curso.', 'categories' => []];
        }
        $stage = 'roots';
        try {
            $temp = rtrim(sys_get_temp_dir(), '/');
            $roots = [
                '/usr' => 'os', '/etc' => 'os', '/boot' => 'os',
                '/var/www' => 'apps', dirname(__DIR__, 3) => 'apps',
                '/var/lib/mysql' => 'database',
                '/var/log' => 'system_logs', '/var/log/nginx' => 'nginx_logs',
                '/var/log/php-fpm' => 'php_logs', '/var/log/php-fpm-drive' => 'php_logs',
                $temp => 'temp',
                '/var/lib/arcadecloud-disk-admission' => 'tasks',
                '/var/lib/arcadecloud-node-history' => 'tasks',
                ZipWorkDirectory::storageRoot($temp) => 'zip',
                ZipWorkDirectory::storageRoot($temp, 'federation') => 'federation',
                $temp . '/arcadecloud-drive-thumbnails' => 'thumbnails',
                $temp . '/arcadecloud-book-layout-v1' => 'ai',
                $temp . '/arcadecloud-sync-jobs' => 'tasks',
                $temp . '/arcadecloud-public-upload-state' => 'tasks',
                (getenv('ARCADECLOUD_UPLOAD_TASK_DIR') ?: $temp . '/arcadecloud-drive-upload-tasks') => 'tasks',
                (getenv('ARCADECLOUD_MOVE_JOB_DIR') ?: $temp . '/arcadecloud-drive-move-jobs') => 'tasks',
                (getenv('ARCADECLOUD_MAINTENANCE_JOB_DIR') ?: $temp . '/arcadecloud-server-maintenance') => 'tasks',
                (getenv('ARCADECLOUD_FOLDER_TEXTRACT_JOB_DIR') ?: $temp . '/arcadecloud-folder-textract') => 'ai',
                (getenv('ARCADECLOUD_MEDIA_TMP') ?: '/var/lib/arcadecloud-media/tmp') => 'media',
                (getenv('ARCADECLOUD_OFFICE_WORKSPACE_ROOT') ?: '/var/lib/arcadecloud-office/phase1-workspace') => 'office',
            ];
            $session = (string)session_save_path();
            $session = self::sessionDirectory($session);
            if (ini_get('session.save_handler') === 'files' && str_starts_with($session, '/') && $session !== $temp) $roots[$session] = 'sessions';
            $upload = ini_get('upload_tmp_dir');
            if (is_string($upload) && str_starts_with($upload, '/') && $upload !== $temp && !isset($roots[$upload])) $roots[$upload] = 'temp';
            $swaps = @file('/proc/swaps', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach (array_slice(is_array($swaps) ? $swaps : [], 1) as $line) {
                $fields = preg_split('/\s+/', trim($line));
                if (($fields[1] ?? '') === 'file') $roots[$fields[0]] = 'swap';
            }
            $stage = 'measure';
            $result = self::measure($diskPath, $roots, 20000, 0.8);
            $stage = 'cache';
            apcu_store($key, $result, self::TTL);
            return $result;
        } catch (\Throwable $error) {
            // Log only the exception type; messages can contain private paths or credentials.
            error_log('ArcadeCloud storage measurement failed: ' . get_class($error) . ' stage=' . $stage . ' line=' . $error->getLine());
            $result = self::physicalFallback($diskPath);
            apcu_store($key, $result, self::TTL);
            return $result;
        } finally { apcu_delete($key . '.lock'); }
    }

    /** PHP files handler accepts an optional depth/mode prefix. */
    public static function sessionDirectory(string $session): string
    {
        if ($session !== '' && str_contains($session, ';')) {
            return substr($session, strrpos($session, ';') + 1);
        }
        return $session;
    }

    /** Preserve physical totals without pretending that categories were measured. */
    public static function physicalFallback(string $diskPath): array
    {
        $total = function_exists('disk_total_space') ? @disk_total_space($diskPath) : false;
        $free = function_exists('disk_free_space') ? @disk_free_space($diskPath) : false;
        $valid = $total !== false && $free !== false && $total > 0 && $free >= 0 && $free <= $total;
        return [
            'state' => $valid ? 'partial' : 'unavailable',
            'sample_at' => gmdate('c'),
            'ttl_seconds' => self::TTL,
            'total_bytes' => $valid ? (int)$total : null,
            'free_bytes' => $valid ? (int)$free : null,
            'used_bytes' => $valid ? (int)($total - $free) : null,
            'classified_bytes' => null,
            'unclassified_bytes' => null,
            'categories' => [],
            'message' => 'Distribución por categorías no disponible. Consulte el registro PHP del nodo.',
        ];
    }

    /** Trusted server-side roots only; no request parameters. Allocated blocks, not logical length. */
    public static function measure(string $diskPath, array $roots, int $maxEntries = 20000, float $seconds = 0.8): array
    {
        $device = @stat($diskPath);
        $total = @disk_total_space($diskPath);
        $free = @disk_free_space($diskPath);
        if (!is_array($device) || $total === false || $free === false || $total <= 0 || $free < 0 || $free > $total) {
            return ['state' => 'unavailable', 'message' => 'Filesystem no disponible.', 'categories' => []];
        }
        $roots = array_filter($roots, static fn($category, $path) => is_string($path) && $path !== '/' && str_starts_with($path, '/') && isset(self::LABELS[$category]), ARRAY_FILTER_USE_BOTH);
        $normalized = [];
        foreach ($roots as $path => $category) {
            $path = rtrim($path, '/');
            if ($path !== '' && !preg_match('~(?:^|/)\.\.?(?:/|$)~', $path)) $normalized[$path] = $category;
        }
        $roots = $normalized;
        // Nested roots are excluded from parent traversals. Scan more specific categories first.
        uksort($roots, static fn($a, $b) => strlen($b) <=> strlen($a));
        $rows = [];
        foreach (self::LABELS as $id => $label) $rows[$id] = ['id' => $id, 'label' => $label, 'bytes' => null, 'measured_bytes' => 0, 'state' => 'unavailable'];
        $seen = []; $count = 0; $deadline = hrtime(true) + (int)($seconds * 1e9); $partial = [];
        $scan = function (string $path, string $category, string $root, int $depth) use (&$scan, &$rows, &$seen, &$count, &$partial, $roots, $device, $deadline, $maxEntries): void {
            if ($path !== $root && isset($roots[$path])) return;
            if ($depth > 32 || $count >= $maxEntries || hrtime(true) >= $deadline) { $partial[$category] = true; return; }
            ++$count;
            $name = basename($path);
            if ($category === 'apps' && $name === '.git') $category = 'git';
            if ($category === 'temp') {
                if (preg_match('/^drive_(zip|s3)_/', $name)) $category = 'zip';
                elseif (preg_match('/^arcadecloud-(range|multisource|share|drop-ingress|replica)-/', $name)) $category = 'federation';
                elseif (str_starts_with($name, 'sess_')) $category = 'sessions';
            }
            $s = @lstat($path);
            if (!is_array($s)) { $partial[$category] = true; return; }
            $type = $s['mode'] & 0170000;
            if ($type === 0120000 || (int)$s['dev'] !== (int)$device['dev']) { $partial[$category] = true; return; }
            if ($type !== 0040000 && $type !== 0100000) return;
            if ($type === 0100000 && $s['nlink'] > 1) {
                $key = $s['dev'] . ':' . $s['ino'];
                if (isset($seen[$key])) return;
                $seen[$key] = true;
            }
            if (!isset($s['blocks']) || $s['blocks'] < 0) { $partial[$category] = true; return; }
            $rows[$category]['state'] = 'measured';
            $rows[$category]['measured_bytes'] += (int)$s['blocks'] * 512;
            if ($type !== 0040000) return;
            $dir = @opendir($path);
            if ($dir === false) { $partial[$category] = true; return; }
            try {
                while (($entry = readdir($dir)) !== false) {
                    if ($entry === '.' || $entry === '..') continue;
                    if ($count >= $maxEntries || hrtime(true) >= $deadline) { $partial[$category] = true; break; }
                    $scan($path . '/' . $entry, $category, $root, $depth + 1);
                }
            } finally { closedir($dir); }
        };
        foreach ($roots as $path => $category) {
            // Reject symlink ancestors as well as the leaf; do not traverse outside configured roots.
            if (@realpath($path) !== $path) { $partial[$category] = true; continue; }
            $scan($path, $category, $path, 0);
        }
        // Discovered nested categories cannot be called complete after a bounded parent scan.
        if (isset($partial['apps']) && !in_array('git', $roots, true)) $partial['git'] = true;
        if (isset($partial['temp'])) foreach (['zip','federation','sessions'] as $id) $partial[$id] = true;
        $sum = 0;
        foreach ($rows as $id => &$row) {
            if (isset($partial[$id])) $row['state'] = $row['state'] === 'measured' ? 'partial' : 'unavailable';
            if ($row['state'] === 'measured') $row['bytes'] = $row['measured_bytes'];
            $sum += $row['measured_bytes'];
        }
        unset($row);
        $used = (int)($total - $free);
        return ['state' => 'partial', 'sample_at' => gmdate('c'), 'ttl_seconds' => self::TTL,
            'total_bytes' => (int)$total, 'free_bytes' => (int)$free, 'used_bytes' => $used,
            'classified_bytes' => $sum, 'unclassified_bytes' => $sum <= $used ? $used - $sum : null,
            'categories' => array_values($rows),
            'message' => 'Bloques asignados en el volumen de Drive; medición acotada. No clasificado incluye archivos inaccesibles, otros datos y diferencias del filesystem.'];
    }
}
