<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Upload;

use RuntimeException;

/**
 * Estado persistente del Centro de Tareas para subidas.
 *
 * No guarda URLs prefirmadas, tokens ni credenciales. El archivo contiene
 * únicamente estado visual/operativo y se separa por usuario.
 */
final class UploadTaskStore
{
    private const RETENTION_SECONDS = 604800; // 7 días
    public const DIRECT_PUT_TOKEN_TTL_SECONDS = 7200;

    public function __construct(private string $directory)
    {
        $this->directory = rtrim($this->directory, '/');
        if ($this->directory === '') {
            throw new RuntimeException('Directorio de tareas de subida inválido.');
        }
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('No se pudo crear el directorio de tareas de subida.');
        }
        @chmod($this->directory, 0700);
    }

    public function put(int $userId, string $id, array $changes, bool $existingOnly = false): array
    {
        $id = $this->normalizeId($id);
        $job = $this->withTaskLease($id, function () use ($userId, $id, $changes, $existingOnly): array {
            clearstatcache(true, $this->path($id) . '.removed');
            if (is_file($this->path($id) . '.removed')) {
                throw new RuntimeException('La tarea fue eliminada; inicia una nueva subida.');
            }
            return $this->writeTask($userId, $id, $changes, $existingOnly);
        });
        $this->purgeOlderThan(self::RETENTION_SECONDS);
        return $job;
    }

    private function withTaskLease(string $id, callable $callback, bool $nonBlocking = false): mixed
    {
        // Fixed number of locks; never unlink a lock while another request can use it.
        $lock = @fopen($this->directory . '/lease-' . substr(hash('sha256', $id), 0, 2) . '.lock', 'c+');
        if (!$lock) throw new RuntimeException('No se pudo abrir el bloqueo de tareas.');
        try {
            if (!flock($lock, LOCK_EX | ($nonBlocking ? LOCK_NB : 0))) {
                if ($nonBlocking) return null;
                throw new RuntimeException('No se pudo bloquear la tarea.');
            }
            return $callback();
        } finally {
            fclose($lock);
        }
    }

    /** Inactivity is a warning only: a direct S3 part may still be transferring. */
    public static function isPossiblyAbandoned(array $job): bool
    {
        $updated = strtotime((string)($job['updated_at'] ?? ''));
        return in_array($job['status'] ?? '', ['queued', 'pending', 'running'], true)
            && $updated !== false && $updated <= time() - 900;
    }

    /** Only ordinary UP.php tasks; invitation/expediente IDs use another scope. */
    public static function isOrdinaryPublicUpload(array $job): bool
    {
        return ($job['source'] ?? '') === 'UP.php'
            && ($job['upload_mode'] ?? '') === 'public_multipart'
            && preg_match('/\Aupload-public:[a-f0-9]{32}\z/', (string)($job['id'] ?? '')) === 1;
    }

    public static function isBlockedPreparation(array $job): bool
    {
        $updated = strtotime((string)($job['updated_at'] ?? ''));
        return ($job['upload_mode'] ?? '') === 'local_put'
            && in_array($job['status'] ?? '', ['queued', 'pending', 'running'], true)
            && array_key_exists('progress', $job) && $job['progress'] !== null
            && (int)$job['progress'] <= 1
            && (int)($job['bytes_uploaded'] ?? 0) === 0
            && trim((string)($job['object_key'] ?? '')) === ''
            && $updated !== false && $updated <= time() - 900;
    }

    public static function canRemoveBlocked(array $job): bool
    {
        if (self::isBlockedPreparation($job)) return true;

        // A direct PUT is performed by the browser. After its confirmation
        // token expires, this JSON is only a record of the attempt.
        $updated = strtotime((string)($job['updated_at'] ?? ''));
        return ($job['upload_mode'] ?? '') === 'local_put'
            && self::isPossiblyAbandoned($job)
            && $updated !== false
            && $updated <= time() - self::DIRECT_PUT_TOKEN_TTL_SECONDS;
    }

    public function removeBlockedPreparation(int $userId, string $id): void
    {
        $id = $this->normalizeId($id);
        $this->withTaskLease($id, function () use ($userId, $id): void {
            $job = $this->findForUser($userId, $id);
            if (!$job || !self::canRemoveBlocked($job)) {
                throw new RuntimeException('La tarea no pertenece al usuario o sigue activa o no es una subida directa bloqueada.');
            }
            $this->removeWithMarker($id);
        });
    }

    public function confirmIfUnchanged(array $job, int $bytes): bool
    {
        $id = $this->normalizeId((string)$job['id']);
        $userId = (int)$job['user_id'];
        return $this->withTaskLease($id, function () use ($job, $userId, $id, $bytes): bool {
            if ($this->findForUser($userId, $id) !== $job
                || in_array($job['status'] ?? '', ['completed', 'cancelled'], true)) {
                return false;
            }
            $this->writeTask($userId, $id, [
                'status' => 'completed',
                'progress' => 100,
                'detail' => 'Archivo confirmado en Amazon S3 y FileS3.',
                'bytes_total' => $bytes,
                'bytes_uploaded' => $bytes,
                'eta_seconds' => 0,
            ], true);
            return true;
        });
    }

    public function recordPath(string $id): string
    {
        return $this->path($this->normalizeId($id));
    }

    private function writeTask(int $userId, string $id, array $changes, bool $existingOnly): array
    {
        if ($userId <= 0) throw new RuntimeException('Usuario de tarea de subida inválido.');
        $id = $this->normalizeId($id);
        $path = $this->path($id);
        $fh = @fopen($path, $existingOnly ? 'r+' : 'c+');
        if (!$fh) throw new RuntimeException('No se pudo abrir la tarea de subida.');

        try {
            if (!flock($fh, LOCK_EX)) throw new RuntimeException('No se pudo bloquear la tarea de subida.');
            rewind($fh);
            $raw = stream_get_contents($fh);
            $job = $raw !== '' ? json_decode((string)$raw, true) : null;
            if (!is_array($job)) {
                if ($existingOnly) throw new RuntimeException('Tarea de subida no encontrada.');
                $now = gmdate('c');
                $job = [
                    'id' => $id,
                    'user_id' => $userId,
                    'status' => 'queued',
                    'title' => 'Subida',
                    'detail' => 'Subida registrada en Tareas.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            } elseif ((int)($job['user_id'] ?? 0) !== $userId) {
                throw new RuntimeException('La tarea de subida pertenece a otro usuario.');
            }

            // Una señal de progreso retrasada no puede reabrir una tarea terminal.
            // La confirmación autorizada del servidor es la fuente de verdad.
            $currentStatus = (string)($job['status'] ?? '');
            $nextStatus = (string)($changes['status'] ?? $currentStatus);
            if (in_array($currentStatus, ['completed', 'failed', 'cancelled'], true)
                && !in_array($nextStatus, ['completed', 'failed', 'cancelled'], true)) {
                flock($fh, LOCK_UN);
                return $job;
            }
            // En particular, un fallo tardío del navegador no revierte un éxito
            // ya confirmado por el backend y su registro FileS3.
            if (($currentStatus === 'cancelled' && ($job['upload_mode'] ?? '') === 'public_multipart')
                || ($currentStatus === 'completed' && $nextStatus !== 'completed')) {
                flock($fh, LOCK_UN);
                return $job;
            }

            foreach ($this->sanitizeChanges($changes) as $key => $value) {
                $job[$key] = $value;
            }
            $job['updated_at'] = gmdate('c');
            if (in_array((string)($job['status'] ?? ''), ['completed', 'failed', 'cancelled'], true)
                && empty($job['completed_at'])) {
                $job['completed_at'] = $job['updated_at'];
            }

            rewind($fh);
            ftruncate($fh, 0);
            fwrite($fh, json_encode($job, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            fflush($fh);
            flock($fh, LOCK_UN);
            @chmod($path, 0600);
        } finally {
            fclose($fh);
        }

        return $job;
    }

    /** Scan a bounded set of stale tasks without exposing cross-user records. */
    public function staleLocalUploads(int $minAgeSeconds = 180, int $limit = 20): array
    {
        $cutoff = time() - max(60, $minAgeSeconds);
        $rows = [];
        foreach (glob($this->directory . '/*.json') ?: [] as $path) {
            if (count($rows) >= max(1, min(100, $limit))) break;
            $raw = @file_get_contents($path);
            $job = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($job) || (string)($job['upload_mode'] ?? '') !== 'local_put'
                || !in_array((string)($job['status'] ?? ''), ['queued','pending','running','failed'], true)
                || (int)($job['user_id'] ?? 0) < 1
                || trim((string)($job['object_key'] ?? '')) === '') continue;
            $updated = strtotime((string)($job['updated_at'] ?? ''));
            if ($updated === false || $updated > $cutoff) continue;
            $rows[] = $job;
        }
        return $rows;
    }

    public function recentForUser(int $userId, int $limit = 50): array
    {
        if ($userId <= 0) return [];
        $rows = [];
        foreach (glob($this->directory . '/*.json') ?: [] as $path) {
            $raw = @file_get_contents($path);
            $job = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($job) || (int)($job['user_id'] ?? 0) !== $userId) continue;
            $rows[] = $job;
        }
        usort($rows, static fn(array $a, array $b): int =>
            strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? ''))
        );
        return array_slice($rows, 0, max(1, min(150, $limit)));
    }

    public function findForUser(int $userId, string $id): ?array
    {
        $fh = @fopen($this->path($this->normalizeId($id)), 'rb');
        if (!$fh) return null;

        try {
            if (!flock($fh, LOCK_SH)) throw new RuntimeException('No se pudo leer la tarea de subida.');
            $job = json_decode((string)stream_get_contents($fh), true);
            return is_array($job) && (int)($job['user_id'] ?? 0) === $userId ? $job : null;
        } finally {
            fclose($fh);
        }
    }

    public function deleteForUser(int $userId, string $id): void
    {
        $id = $this->normalizeId($id);
        $this->withTaskLease($id, function () use ($userId, $id): void {
            $job = $this->findForUser($userId, $id);
            if (!$job) throw new RuntimeException('Tarea de subida no encontrada.');
            if (!in_array($job['status'] ?? '', ['completed', 'failed', 'cancelled'], true)) {
                throw new RuntimeException('Una subida activa no se puede eliminar de Tareas.');
            }
            if (($job['status'] ?? '') === 'failed' && self::isOrdinaryPublicUpload($job)) {
                throw new RuntimeException('Cancela primero la transferencia multipart pendiente antes de eliminar el registro.');
            }
            $this->removeWithMarker($id);
        });
    }

    private function removeWithMarker(string $id): void
    {
        $path = $this->path($id);
        $marker = $path . '.removed';
        if (file_put_contents($marker, '', LOCK_EX) === false) {
            throw new RuntimeException('No se pudo proteger la eliminación.');
        }
        @chmod($marker, 0600);
        if (!@unlink($path)) {
            @unlink($marker);
            throw new RuntimeException('No se pudo eliminar el registro de subida.');
        }
    }

    private function sanitizeChanges(array $changes): array
    {
        $out = [];
        $stringFields = [
            'title' => 255,
            'detail' => 500,
            'source' => 80,
            'upload_mode' => 40,
            'destination' => 500,
            'service' => 80,
            'provider' => 80,
            // Asignado exclusivamente por el controlador después de init.
            'object_key' => 1024,
        ];
        foreach ($stringFields as $key => $max) {
            if (!array_key_exists($key, $changes)) continue;
            $out[$key] = mb_substr(trim((string)$changes[$key]), 0, $max);
        }

        if (array_key_exists('status', $changes)) {
            $status = strtolower(trim((string)$changes['status']));
            $out['status'] = in_array($status, ['queued','pending','running','completed','failed','cancelled'], true)
                ? $status
                : 'pending';
        }
        if (array_key_exists('progress', $changes)) {
            $progress = $changes['progress'];
            $out['progress'] = $progress === null ? null : max(0, min(100, (int)$progress));
        }
        foreach (['bytes_total','bytes_uploaded','speed_bps','eta_seconds','parts_total','part_number'] as $key) {
            if (array_key_exists($key, $changes)) $out[$key] = max(0, (int)$changes[$key]);
        }
        if (array_key_exists('completed_at', $changes)) {
            $out['completed_at'] = mb_substr(trim((string)$changes['completed_at']), 0, 64);
        }
        return $out;
    }

    private function normalizeId(string $id): string
    {
        $id = trim($id);
        if ($id === '' || strlen($id) > 160 || preg_match('/[\x00-\x1F\x7F]/', $id)) {
            throw new RuntimeException('Identificador de tarea de subida inválido.');
        }
        return $id;
    }

    private function path(string $id): string
    {
        return $this->directory . '/' . hash('sha256', $id) . '.json';
    }

    private function purgeOlderThan(int $seconds): void
    {
        $cutoff = time() - max(3600, $seconds);
        // Never delete active/failed or unrecognizable records by mtime alone.
        // Failed uploads can still be reconciled or retried. Cancelled multipart
        // records require explicit cancellation/cleanup via the existing service.
        $entries = @opendir($this->directory);
        if (!is_resource($entries)) return;
        $visited = 0;
        $deadline = microtime(true) + 0.025;
        try {
            while (($name = readdir($entries)) !== false && ++$visited <= 512 && microtime(true) < $deadline) {
                if (!preg_match('/^[a-f0-9]{64}\\.json$/D', $name)) continue;
                $path = $this->directory . '/' . $name;
                clearstatcache(true, $path);
                if (is_link($path) || !is_file($path)) continue;
                $mtime = @filemtime($path);
                if ($mtime === false || $mtime >= $cutoff || @filesize($path) > 65536) continue;
                $raw = @file_get_contents($path, false, null, 0, 65537);
                $candidate = is_string($raw) ? json_decode($raw, true) : null;
                if (!is_array($candidate) || !is_string($candidate['id'] ?? null) ||
                    ($candidate['status'] ?? '') !== 'completed') continue;
                $id = $candidate['id'];
                if ($this->path($id) !== $path || (int)($candidate['user_id'] ?? 0) < 1) continue;
                try {
                    $this->withTaskLease($id, function () use ($id, $path, $cutoff, $candidate): void {
                        clearstatcache(true, $path);
                        if (is_link($path) || !is_file($path)) return;
                        $mtime = @filemtime($path);
                        if ($mtime === false || $mtime >= $cutoff) return;
                        $job = $this->findForUser((int)$candidate['user_id'], $id);
                        if (($job['status'] ?? '') !== 'completed' || ($job['id'] ?? '') !== $id) return;
                        $updated = strtotime((string)($job['updated_at'] ?? ''));
                        $completed = strtotime((string)($job['completed_at'] ?? ''));
                        if ($updated === false || $completed === false || max($updated, $completed) >= $cutoff) return;
                        $this->removeWithMarker($id);
                    }, true);
                } catch (RuntimeException) {
                    // Retention is best effort; never fail an otherwise successful upload.
                }
            }
        } finally {
            closedir($entries);
        }
    }
}
