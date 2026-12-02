<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Upload;

use ArcadeCloud\Drive\Security\UserDirectoryRepository;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use ArcadeCloud\Drive\Storage\UserStorageProvisioner;
use Aws\S3\S3Client;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use RuntimeException;

final class AdminMultipartUploadService
{
    public const MAX_PHOTO_BYTES = 15 * 1024 * 1024;

    public function __construct(
        private UserDirectoryRepository $users,
        private UserStorageProvisioner $provisioner,
        private UploadCatalogRepository $catalog,
        private S3Client $s3,
        private string $bucket,
        private string $stateDir,
        private UploadTaskStore $taskStore
    ) {
    }

    public function users(): array
    {
        return $this->users->all();
    }

    public function targetUser(int $userId): array
    {
        return $this->users->requireById($userId);
    }

    public function handle(
        int $actorUserId,
        int $targetUserId,
        string $action,
        array $post,
        array $files,
        ?array $invitation = null
    ): array {
        $targetUser = $this->targetUser($targetUserId);
        $service = $this->multipartFor($targetUserId, $invitation);
        $taskPrefix = $invitation !== null
            ? 'upload-public:' . substr(hash('sha256', $invitation['folder']), 0, 16) . ':'
            : null;
        if ($taskPrefix !== null && !empty($post['task_id'])
            && !preg_match('/\A' . preg_quote($taskPrefix, '/') . '[a-f0-9]{32}\z/', (string)$post['task_id'])) {
            throw new RuntimeException('La tarea no corresponde a este expediente.', 403);
        }

        if ($action === 'progress') {
            return $this->updateTaskProgress($targetUserId, $post);
        }
        if ($action === 'fail') {
            return $this->markTaskFailed($targetUserId, $post);
        }

        if ($action === 'sign') return $service->sign($post);
        if ($action === 'part') return $service->part($post, $files);

        return $service->withStateLock(fn(): array => $this->handleStateAction(
            $service, $actorUserId, $targetUserId, $action, $post, $targetUser, $invitation, $taskPrefix
        ));
    }

    private function handleStateAction(
        PublicMultipartUploadService $service,
        int $actorUserId,
        int $targetUserId,
        string $action,
        array $post,
        array $targetUser,
        ?array $invitation,
        ?string $taskPrefix
    ): array {
        $id = $this->taskId($post, $taskPrefix);
        if ($id !== '' && in_array($action, ['resume', 'complete'], true)) {
            $job = $this->taskStore->findForUser($targetUserId, $id);
            if ($job === null || ($job['upload_mode'] ?? '') !== 'public_multipart'
                || in_array($job['status'] ?? '', ['cancelled', 'completed'], true)) {
                throw new RuntimeException('Esta subida pública ya no está disponible. Inicia una nueva subida.');
            }
        }

        try {
            $result = match ($action) {
                'init' => $service->init($post),
                'resume' => $service->resume($post),
                'complete' => $service->complete($post),
                default => throw new RuntimeException('Acción no válida.'),
            };

            $taskId = $this->taskId($result + $post, $taskPrefix);
            if ($taskId !== '' && ($action === 'init' || ($action === 'resume' && !empty($result['found'])))) {
                $fileName = trim((string)($post['filename'] ?? $result['filename'] ?? 'Archivo'));
                $fileSize = max(0, (int)($post['filesize'] ?? $result['filesize'] ?? 0));
                $parts = is_array($result['etags'] ?? null) ? count($result['etags']) : 0;
                $chunkSize = max(0, (int)($result['chunk_size'] ?? $post['chunk_size'] ?? 0));
                $uploaded = $chunkSize > 0 ? min($fileSize, $parts * $chunkSize) : 0;
                $progress = $fileSize > 0 ? min(99, (int)floor(($uploaded / $fileSize) * 100)) : 0;
                $this->taskStore->put($targetUserId, $taskId, [
                    'status' => 'running',
                    'progress' => $progress,
                    'title' => $fileName !== '' ? $fileName : 'Archivo',
                    'detail' => $action === 'resume'
                        ? 'Subida pública reanudada desde otro navegador.'
                        : 'Subida pública directa a Amazon S3.',
                    'source' => 'UP.php',
                    'upload_mode' => 'public_multipart',
                    'destination' => $invitation === null ? 'uploads/' : 'uploads/' . $invitation['label'] . '/',
                    'bytes_total' => $fileSize,
                    'bytes_uploaded' => $uploaded,
                    'parts_total' => $fileSize > 0 && $chunkSize > 0 ? (int)ceil($fileSize / $chunkSize) : 0,
                    'part_number' => $parts,
                    'service' => 'Amazon S3',
                    'provider' => 'ArcadeCloud',
                ]);
                $result['task_id'] = $taskId;
            }

            if ($action === 'complete') {
                $this->registerCompleted(
                    $result,
                    $post,
                    $actorUserId,
                    $targetUserId,
                    (string)$targetUser['email'],
                    $invitation
                );
                if ($taskId !== '') {
                    $bytes = max(0, (int)($post['filesize'] ?? 0));
                    $this->taskStore->put($targetUserId, $taskId, [
                        'status' => 'completed',
                        'progress' => 100,
                        'detail' => 'Subida pública terminada y registrada en Mi Drive.',
                        'bytes_total' => $bytes,
                        'bytes_uploaded' => $bytes,
                        'eta_seconds' => 0,
                    ]);
                    $result['task_id'] = $taskId;
                }
            }

            return $result;
        } catch (\Throwable $e) {
            if ($id !== '' && $action === 'complete') {
                try {
                    $this->taskStore->put($targetUserId, $id, [
                        'status' => 'failed',
                        'progress' => 100,
                        'detail' => $e->getMessage(),
                    ], true);
                } catch (\Throwable) {
                }
            }
            throw $e;
        }
    }

    public function cancelForUser(int $userId, string $id): string
    {
        $service = $this->multipartFor($userId, null);
        return $service->withStateLock(function () use ($service, $userId, $id): string {
            $job = $this->taskStore->findForUser($userId, $id);
            if ($job === null || !self::isPublicUpload($job)) {
                throw new RuntimeException('Subida pública no encontrada.');
            }
            if ($job['status'] === 'cancelled') return (string)$job['detail'];
            if ($job['status'] === 'completed') {
                throw new RuntimeException('La subida ya terminó. Puedes quitarla de Tareas.');
            }

            $aborted = $service->abortForTask($id);
            $detail = $aborted
                ? 'Subida cancelada. Puedes eliminar su registro de Tareas.'
                : 'Tarea cancelada. El servidor ya no tiene el estado de reanudación de esta subida.';
            $this->taskStore->put($userId, $id, ['status' => 'cancelled', 'detail' => $detail], true);
            return $detail;
        });
    }

    public static function isPublicUpload(array $job): bool
    {
        return ($job['source'] ?? '') === 'UP.php'
            && ($job['upload_mode'] ?? '') === 'public_multipart'
            && preg_match('/\Aupload-public:[a-f0-9]{32}\z/', (string)($job['id'] ?? '')) === 1;
    }

    private function updateTaskProgress(int $targetUserId, array $post): array
    {
        $taskId = $this->taskId($post);
        $job = $taskId !== '' ? $this->taskStore->findForUser($targetUserId, $taskId) : null;
        if ($job === null || ($job['upload_mode'] ?? '') !== 'public_multipart') {
            throw new RuntimeException('Subida pública no encontrada.');
        }
        $status = strtolower(trim((string)($post['status'] ?? 'running')));
        if (!in_array($status, ['queued','pending','running'], true)) $status = 'running';
        $this->taskStore->put($targetUserId, $taskId, [
            'status' => $status,
            'progress' => isset($post['progress']) ? (int)$post['progress'] : null,
            'detail' => (string)($post['detail'] ?? 'Subida pública en progreso.'),
            'bytes_total' => (int)($post['bytes_total'] ?? 0),
            'bytes_uploaded' => (int)($post['bytes_uploaded'] ?? 0),
            'parts_total' => (int)($post['parts_total'] ?? 0),
            'part_number' => (int)($post['part_number'] ?? 0),
        ], true);
        return ['ok' => true, 'task_id' => $taskId];
    }

    private function markTaskFailed(int $targetUserId, array $post): array
    {
        $taskId = $this->taskId($post);
        $job = $taskId !== '' ? $this->taskStore->findForUser($targetUserId, $taskId) : null;
        if ($job === null || ($job['upload_mode'] ?? '') !== 'public_multipart') {
            throw new RuntimeException('Subida pública no encontrada.');
        }
        $this->taskStore->put($targetUserId, $taskId, [
            'status' => 'failed',
            'progress' => 100,
            'detail' => (string)($post['detail'] ?? 'La subida pública falló.'),
        ], true);
        return ['ok' => true, 'task_id' => $taskId];
    }

    private function taskId(array $input, ?string $prefix = null): string
    {
        $uploadId = trim((string)($input['uploadId'] ?? ''));
        $key = trim((string)($input['key'] ?? ''));
        if ($uploadId !== '' && $key !== '') {
            return PublicMultipartUploadService::taskId($uploadId, $key, $prefix ?? 'upload-public:');
        }

        return trim((string)($input['task_id'] ?? ''));
    }

    private function multipartFor(int $targetUserId, ?array $invitation): PublicMultipartUploadService
    {
        $root = $this->provisioner->ensureRoot($targetUserId);
        $prefix = rtrim($root, '/') . '/uploads';
        if ($invitation !== null) {
            $prefix .= '/' . $invitation['folder'];
        }

        return new PublicMultipartUploadService(
            $this->s3,
            $this->bucket,
            $this->stateDir,
            $prefix,
            $invitation !== null
        );
    }

    private function registerCompleted(
        array &$result,
        array $post,
        int $actorUserId,
        int $targetUserId,
        string $targetEmail,
        ?array $invitation = null,
        ?string $verifiedHash = null,
        array $relativeFolders = []
    ): void {
        $key = trim((string)($result['key'] ?? ''));
        if ($key === '') {
            throw new RuntimeException('S3 no devolvió la key final.');
        }

        $head = $this->s3->headObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
        ]);

        $size = (int)($head['ContentLength'] ?? 0);
        $visibleName = basename(trim((string)($post['filename'] ?? basename($key))));
        $physicalName = basename($key);
        $dir = dirname($key);
        $route = $dir === '.' ? '' : rtrim($dir, '/') . '/';
        $uploadedAt = gmdate('Y-m-d H:i:s');

        $lastModified = $head['LastModified'] ?? null;
        if ($lastModified instanceof DateTimeInterface) {
            $uploadedAt = DateTimeImmutable::createFromInterface($lastModified)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d H:i:s');
        }

        $sha256 = $verifiedHash ?? $this->hashObject($key, $size);
        if ($this->catalog->isContentBlocked($sha256)) {
            try {
                $this->s3->deleteObject([
                    'Bucket' => $this->bucket,
                    'Key' => $key,
                ]);
            } catch (\Throwable $cleanupError) {
                throw new RuntimeException(
                    'El contenido está bloqueado y no pudo limpiarse el objeto S3 temporal.',
                    0,
                    $cleanupError
                );
            }
            throw new RuntimeException(
                'Este contenido está bloqueado por moderación y no puede volver a subirse.',
                409
            );
        }

        $metadata = json_encode([
            'source' => $verifiedHash === null ? 'up.php' : 'zoneup.php',
            'uploaded_by_user_id' => $actorUserId,
            'uploaded_at_utc' => $uploadedAt,
            'hash_sha256' => $sha256,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($metadata === false) {
            throw new RuntimeException('No se pudieron construir los metadatos de la subida.');
        }

        if ($route !== '') {
            $destinationRoute = $relativeFolders === []
                ? $route
                : dirname(rtrim(array_key_first($relativeFolders), '/')) . '/';
            $folderName = $invitation['label'] ?? basename(rtrim($destinationRoute, '/'));
            $parentDir = dirname(rtrim($destinationRoute, '/'));
            $parentPrefix = $parentDir === '.'
                ? null
                : rtrim($parentDir, '/') . '/';

            if ($invitation !== null && $parentPrefix !== null) {
                $root = dirname(rtrim($parentPrefix, '/'));
                $rootPrefix = $root === '.' ? null : rtrim($root, '/') . '/';
                $this->catalog->ensureFolder($targetUserId, $parentPrefix, 'uploads', $rootPrefix);
            }

            $this->catalog->ensureFolder(
                $targetUserId,
                $destinationRoute,
                $folderName,
                $parentPrefix
            );

            $parentPrefix = $destinationRoute;
            foreach ($relativeFolders as $prefix => $label) {
                $this->catalog->ensureFolder($targetUserId, $prefix, $label, $parentPrefix);
                $parentPrefix = $prefix;
            }
        }

        $this->catalog->upsertCompletedMultipart(
            $targetUserId,
            $visibleName,
            $physicalName,
            $size,
            $metadata,
            $route,
            $uploadedAt
        );

        $result['registered'] = true;
        $result['registered_at_utc'] = $uploadedAt;
        $result['registered_route'] = $route;
        $result['target_user_id'] = $targetUserId;
        $result['target_email'] = $targetEmail;
    }

    public function uploadPhoto(
        int $actorUserId, int $targetUserId, array $invitation, array $file, mixed $relativeFolder = ''
    ): array {
        $tmp = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);
        if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)
            || $size <= 0 || $size > self::MAX_PHOTO_BYTES) {
            throw new RuntimeException('No se recibió una foto válida de hasta 15 MB.', 400);
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $extensions = [
            'image/jpeg' => ['jpg', 'jpeg', 'jpe'], 'image/png' => ['png'], 'image/webp' => ['webp'],
            'image/avif' => ['avif'], 'image/heic' => ['heic', 'heif'], 'image/heif' => ['heic', 'heif'],
        ];
        $name = basename(str_replace('\\', '/', (string)($file['name'] ?? '')));
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), $extensions[$mime] ?? [], true)) {
            throw new RuntimeException('Selecciona una foto JPEG, PNG, WebP, AVIF, HEIC o HEIF con su extensión original.', 400);
        }
        if (!preg_match('/\A[^\x00-\x1F\x7F]{1,220}\z/u', $name)) {
            throw new RuntimeException('El nombre de la foto es inválido o demasiado largo.', 400);
        }
        $sha256 = hash_file('sha256', $tmp);
        if ($sha256 === false) {
            throw new RuntimeException('No se pudo leer la foto recibida.');
        }
        if ($this->catalog->isContentBlocked($sha256)) {
            throw new RuntimeException('Este contenido está bloqueado por moderación.', 409);
        }

        $target = $this->targetUser($targetUserId);
        $route = rtrim($this->provisioner->ensureRoot($targetUserId), '/') . '/uploads/' . $invitation['folder'] . '/';
        $relativeFolders = $this->photoFolders($route, $relativeFolder);
        $route = array_key_last($relativeFolders) ?? $route;
        // Repetir una petición después de perder la respuesta conserva la misma clave.
        $objectName = 'f_' . substr(hash('sha256', $name . "\0" . $sha256), 0, 32) . '-' . $name;
        if (mb_strlen($route) > 256 || mb_strlen($objectName) > 255) {
            throw new RuntimeException('Acorta la referencia o el nombre de la foto.', 400);
        }
        $key = $route . $objectName;
        if (strlen($key) > StorageObjectNameCodec::MAX_S3_KEY_BYTES) {
            throw new RuntimeException('La ruta completa de la foto es demasiado larga.', 400);
        }
        $this->s3->putObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'SourceFile' => $tmp,
            'ContentType' => $mime,
            'ACL' => 'private',
        ]);

        $result = ['ok' => true, 'key' => $key];
        $this->registerCompleted($result, ['filename' => $name], $actorUserId, $targetUserId,
            (string)$target['email'], $invitation, $sha256, $relativeFolders);
        return ['ok' => true, 'name' => $name];
    }

    /** @return array<string, string> Storage prefixes mapped to visible folder names. */
    private function photoFolders(string $route, mixed $relativeFolder): array
    {
        if ($relativeFolder === '') {
            return [];
        }
        if (!is_string($relativeFolder) || strlen($relativeFolder) > StorageObjectNameCodec::MAX_S3_KEY_BYTES) {
            throw new RuntimeException('La ruta de la carpeta es inválida o demasiado larga.', 400);
        }

        $folders = [];
        foreach (explode('/', $relativeFolder) as $label) {
            if ($label !== trim($label) || $label === '.' || $label === '..'
                || str_contains($label, '\\') || !preg_match('/\A[^\x00-\x1F\x7F]{1,180}\z/u', $label)) {
                throw new RuntimeException('La ruta contiene un nombre de carpeta inválido.', 400);
            }

            // Keep the full identifier inside S3Folders' unique 191-character prefix index.
            $identifier = 'd_' . substr(hash('sha256', $route . $label), 0, 16);
            if (mb_strlen($route . $identifier) > 191) {
                throw new RuntimeException('Acorta los nombres de carpeta o reduce el número de subcarpetas.', 400);
            }
            $route .= $identifier . '-' . $label . '/';
            $folders[$route] = $label;
        }
        return $folders;
    }

    private function hashObject(string $key, int $expectedBytes): string
    {
        try {
            $result = $this->s3->getObject([
                'Bucket' => $this->bucket,
                'Key' => $key,
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException(
                'No se pudo leer el multipart completado para verificar moderación.',
                0,
                $e
            );
        }

        $body = $result['Body'] ?? null;
        if (!is_object($body) || !method_exists($body, 'read') || !method_exists($body, 'eof')) {
            throw new RuntimeException('S3 no devolvió un stream verificable para moderación.');
        }

        $hash = hash_init('sha256');
        $bytes = 0;
        try {
            while (!$body->eof()) {
                $chunk = $body->read(1048576);
                if (!is_string($chunk) || $chunk === '') {
                    if ($body->eof()) break;
                    throw new RuntimeException('No se pudo completar SHA-256 del multipart.');
                }
                $bytes += strlen($chunk);
                if ($expectedBytes > 0 && $bytes > $expectedBytes) {
                    throw new RuntimeException('El multipart excedió el tamaño esperado durante SHA-256.');
                }
                hash_update($hash, $chunk);
            }
        } finally {
            if (method_exists($body, 'close')) $body->close();
        }

        if ($expectedBytes > 0 && $bytes !== $expectedBytes) {
            throw new RuntimeException('El tamaño del multipart cambió durante SHA-256.');
        }

        return hash_final($hash);
    }
}
