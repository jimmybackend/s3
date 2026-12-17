<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Upload;

use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use RuntimeException;

final class SingleUploadService
{
    public function __construct(
        private S3Client $s3,
        private string $bucket,
        private UploadCatalogRepository $catalog,
        private StorageObjectNameCodec $codec
    ) {
    }

    public function upload(
        string $tmpPath,
        string $originalName,
        string $route,
        int $userId,
        string $mimeType,
        int $fileSize,
        string $remoteAddr = 'unknown',
        string $userAgent = 'unknown',
        ?string $reservedName = null,
        bool $verifyChecksum = false
    ): array {
        $originalName = trim($originalName);
        if ($originalName === '') {
            throw new RuntimeException('El nombre original del archivo es obligatorio.');
        }
        if ($userId <= 0 || $tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Datos de subida inválidos.');
        }

        $route = $this->normalizePrefix($route);
        if ($reservedName !== null && (!preg_match('/\Af_[a-f0-9]{16}-.+\z/uD', $reservedName)
            || str_contains($reservedName, '/') || str_contains($reservedName, '\\')
            || preg_match('/[\x00-\x1f\x7f]/', $reservedName) || mb_strlen($route,'UTF-8') > 256
            || filesize($tmpPath) !== $fileSize)) {
            throw new RuntimeException('La reserva del objeto no es válida.');
        }
        $physicalName = $reservedName ?? $this->codec->createFileObjectName($originalName);
        $key = $this->normalizeKey($route . $physicalName);
        StorageObjectNameCodec::assertS3KeyLength($key);

        $sha256 = (string)(hash_file('sha256', $tmpPath) ?: '');
        if ($sha256 === '') {
            throw new RuntimeException('No se pudo calcular la huella SHA-256 del archivo.');
        }
        if ($this->catalog->isContentBlocked($sha256)) {
            throw new RuntimeException('Este contenido está bloqueado por moderación y no puede volver a subirse.');
        }

        $object = [
            'Bucket' => $this->bucket,
            'Key' => $key,
            'SourceFile' => $tmpPath,
            'ContentType' => $mimeType,
            'ACL' => 'private',
        ];
        if ($reservedName !== null) {
            $object['IfNoneMatch'] = '*';
            $object['Metadata'] = ['arcadecloud-sha256'=>$sha256];
        }
        if ($verifyChecksum) {
            $object['ContentLength'] = $fileSize;
            $object['ChecksumSHA256'] = base64_encode(hex2bin($sha256));
            $object['@retries'] = 0;
            $object['@http'] = ['timeout' => 120];
        }
        try {
            $written = $this->s3->putObject($object);
            if ($verifyChecksum && (empty($written['ETag']) || ($written['ChecksumSHA256'] ?? null) !== $object['ChecksumSHA256'])) {
                throw new RuntimeException('S3 no confirmó la huella del archivo creado.');
            }
        } catch (AwsException $error) {
            if ($reservedName === null || $error->getStatusCode() !== 412) throw $error;
            $existing = $this->s3->headObject(['Bucket'=>$this->bucket, 'Key'=>$key]);
            if ((int)($existing['ContentLength'] ?? -1) !== $fileSize
                || ($existing['Metadata']['arcadecloud-sha256'] ?? null) !== $sha256) {
                throw new RuntimeException('El objeto reservado pertenece a otro contenido.');
            }
        }
        $catalogKey = $reservedName === null ? $key : $physicalName;
        $registered = $reservedName === null ? null : $this->catalog->findActiveObject($userId, $route, $catalogKey);
        if ($registered !== null && ((int)$registered['Tamano'] !== $fileSize
            || (json_decode((string)$registered['Metadatos'], true, 6)['hash_sha256'] ?? null) !== $sha256)) {
            throw new RuntimeException('El catálogo contiene una referencia incompatible.');
        }

        $metadata = json_encode([
            'ip_origen' => $remoteAddr,
            'user_agent' => $userAgent,
            'fecha' => date('Y-m-d'),
            'hora' => date('H:i:s'),
            'hash_sha256' => $sha256,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $id = $registered === null ? $this->catalog->insert([
                'Nombre' => $originalName,
                'Encriptado' => $catalogKey,
                'Tamano' => $fileSize,
                'Metadatos' => $metadata,
                'Ruta' => $route,
                'Found' => 1,
                'AccessType' => 'normal',
                'PasswordHash' => null,
                'SecureHint' => null,
                'SecureUpdatedAt' => null,
                'Fecha' => date('Y-m-d H:i:s'),
                'user_id_' => $userId,
            ]) : (int)$registered['id_'];
        } catch (\Throwable $error) {
            if ($reservedName === null) {
                try {
                    $this->s3->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
                } catch (\Throwable) {
                }
            }
            throw $error;
        }

        return [
            'id' => $id,
            'nombre_original' => $originalName,
            'nombre_encriptado' => $key,
            'ruta' => $route,
            'key_s3' => $key,
            'tamano' => $fileSize,
        ];
    }

    private function normalizePrefix(string $prefix): string
    {
        $prefix = $this->normalizeKey($prefix);
        return $prefix === '' ? '' : rtrim($prefix, '/') . '/';
    }

    private function normalizeKey(string $key): string
    {
        $key = str_replace('\\', '/', trim($key));
        $key = preg_replace('~/+~', '/', $key) ?? $key;
        return ltrim($key, '/');
    }
}
