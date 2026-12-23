<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Upload;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use mysqli;
use Throwable;

/**
 * Conservative reconciliation: never creates or deletes S3/FileS3 objects.
 * Success requires the server-issued key to exist in S3 AND in FileS3 for
 * the same owner, with matching size. Unverified jobs remain recoverable.
 */
final class UploadTaskReconciler
{
    public function __construct(
        private UploadTaskStore $store,
        private mysqli $db,
        private S3Client $s3,
        private string $bucket
    ) {}

    public function run(int $limit = 20): array
    {
        $stats = ['checked' => 0, 'completed' => 0, 'unverified' => 0, 'errors' => 0];
        foreach ($this->store->staleLocalUploads(180, $limit) as $job) {
            ++$stats['checked'];
            try {
                $result = $this->inspect($job, false);
                if ($result['state'] === 'confirmed' && $this->store->confirmIfUnchanged($job, $result['bytes'])) {
                    ++$stats['completed'];
                } else {
                    ++$stats['unverified'];
                }
            } catch (Throwable $e) {
                ++$stats['errors'];
                error_log('[ArcadeCloud upload reconcile] ' . $e::class . ': ' . $e->getMessage());
            }
        }
        return $stats;
    }

    public function verifyForUser(int $userId, string $id): string
    {
        $job = $this->store->findForUser($userId, $id);
        if (!$job || ($job['upload_mode'] ?? '') !== 'local_put') {
            throw new \RuntimeException('Subida directa no encontrada.');
        }
        if (trim((string)($job['object_key'] ?? '')) === '') {
            return 'El servidor conserva el JSON de la tarea, pero no registró una clave de S3 para verificar el archivo.';
        }

        $result = $this->inspect($job, true);
        if ($result['state'] === 'confirmed') {
            $this->store->confirmIfUnchanged($job, $result['bytes']);
            return 'Archivo confirmado en Amazon S3 y en el catálogo de Drive.';
        }
        if ($result['state'] === 'missing' && UploadTaskStore::canRemoveBlocked($job)) {
            return $this->store->removeBlockedForUser($userId, $id, $job)
                ? 'Amazon S3 confirmó que el objeto no existe. Se eliminó el JSON de la subida bloqueada.'
                : 'La tarea cambió durante la verificación. Actualiza la lista para ver su estado.';
        }

        return match ($result['state']) {
            'missing' => 'No se encontró el objeto de esta subida en Amazon S3.',
            'unregistered' => 'El objeto existe en Amazon S3, pero no figura como archivo de tu Drive.',
            'different_size' => 'El objeto existe en Amazon S3, pero su tamaño no coincide con el registro de la subida.',
            default => 'No se pudo comprobar si el objeto existe en Amazon S3.',
        };
    }

    private function inspect(array $job, bool $checkUnregistered): array
    {
        $userId = (int)$job['user_id'];
        $key = (string)$job['object_key'];
        $name = basename($key);
        $route = substr($key, 0, strlen($key) - strlen($name));
        $stmt = $this->db->prepare(
            'SELECT id_, Tamano FROM FileS3 WHERE user_id_ = ? AND Found = 1'
            . ' AND ((Ruta = ? AND Encriptado = ?) OR Encriptado = ?) LIMIT 1'
        );
        if (!$stmt) throw new \RuntimeException('No se pudo consultar el catálogo de archivos.');
        try {
            $stmt->bind_param('isss', $userId, $route, $name, $key);
            if (!$stmt->execute()) throw new \RuntimeException('No se pudo consultar el catálogo de archivos.');
            $stmt->bind_result($fileId, $fileSize);
            $registered = $stmt->fetch() && (int)$fileId > 0;
        } finally {
            $stmt->close();
        }
        if (!$registered && !$checkUnregistered) return ['state' => 'unregistered'];

        try {
            $head = $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $key]);
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404 && $e->getAwsErrorCode() !== 'NoSuchBucket') {
                return ['state' => 'missing'];
            }
            if ($checkUnregistered) {
                // A 403 or transport error does not establish that an object is missing.
                return ['state' => 'unknown'];
            }
            throw $e;
        }
        if (!$registered) return ['state' => 'unregistered'];

        $bytes = (int)($head['ContentLength'] ?? -1);
        $expected = (int)($job['bytes_total'] ?? 0);
        if ($bytes < 0 || $bytes !== (int)$fileSize || ($expected > 0 && $bytes !== $expected)) {
            return ['state' => 'different_size'];
        }
        return ['state' => 'confirmed', 'bytes' => $bytes];
    }
}
