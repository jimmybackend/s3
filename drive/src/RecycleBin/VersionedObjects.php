<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\RecycleBin;

use ArcadeCloud\Drive\Storage\S3ObjectCopyService;
use Aws\Exception\AwsException;
use Aws\S3\S3Client;

final class VersionedObjects
{
    private ?array $rules = null;

    public function __construct(private S3Client $s3, private string $bucket)
    {
    }

    public function verifyPolicy(string $key): void
    {
        if ($this->rules === null) {
            $status = $this->s3->getBucketVersioning(['Bucket' => $this->bucket]);
            if (($status['Status'] ?? '') !== 'Enabled' || ($status['MFADelete'] ?? '') === 'Enabled') {
                throw new RecycleBinException('El bucket requiere versionado activo y restauración compatible con IAM.');
            }
            $this->rules = $this->s3->getBucketLifecycleConfiguration(['Bucket' => $this->bucket])['Rules'] ?? [];
        }

        $retention = false;
        $multipart = false;
        $markers = false;
        foreach ($this->rules as $rule) {
            if (($rule['Status'] ?? '') !== 'Enabled') continue;
            $filter = $rule['Filter'] ?? [];
            $prefix = $filter['Prefix'] ?? $filter['And']['Prefix'] ?? $rule['Prefix'] ?? '';
            if (!str_starts_with($key, $prefix)) continue;
            $simple = array_diff(array_keys($filter), ['Prefix']) === [];
            $expiration = $rule['Expiration'] ?? [];
            $days = $rule['NoncurrentVersionExpiration']['NoncurrentDays'] ?? null;
            if (isset($expiration['Days']) || isset($expiration['Date'])
                || ($days !== null && (int)$days < 30)
                || isset($rule['NoncurrentVersionTransitions'])) {
                throw new RecycleBinException('La política Lifecycle puede impedir conservar o restaurar este elemento.');
            }
            if ($simple) {
                $retention = $retention || ((int)$days === 30 && !isset($rule['NoncurrentVersionExpiration']['NewerNoncurrentVersions']));
                $multipart = $multipart || ((int)($rule['AbortIncompleteMultipartUpload']['DaysAfterInitiation'] ?? 0) === 1);
                $markers = $markers || (($expiration['ExpiredObjectDeleteMarker'] ?? false) === true);
            }
        }
        if (!$retention || !$multipart || !$markers) {
            throw new RecycleBinException('Lifecycle requiere retención de 30 días, limpieza de marcadores y aborto multiparte a un día.');
        }
    }

    public function activePage(string $prefix, ?string $token): array
    {
        $request = ['Bucket' => $this->bucket, 'Prefix' => $prefix, 'MaxKeys' => 200];
        if ($token !== null) $request['ContinuationToken'] = $token;
        $page = $this->s3->listObjectsV2($request);
        return [$page['Contents'] ?? [], $page['NextContinuationToken'] ?? null];
    }

    public function head(string $key, ?string $version = null): ?array
    {
        $params = ['Bucket' => $this->bucket, 'Key' => $key];
        if ($version !== null) $params['VersionId'] = $version;
        try {
            return $this->s3->headObject($params)->toArray();
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404) return null;
            throw $e;
        }
    }

    public function latest(string $key, ?string $after = null): ?array
    {
        $params = ['Bucket' => $this->bucket, 'Prefix' => $key, 'MaxKeys' => 1];
        if ($after !== null) {
            $params['KeyMarker'] = $key;
            $params['VersionIdMarker'] = $after;
        }
        $result = $this->s3->listObjectVersions($params);
        foreach (['Versions' => false, 'DeleteMarkers' => true] as $field => $marker) {
            $entry = $result[$field][0] ?? null;
            if ($entry !== null && $entry['Key'] === $key) return $entry + ['marker' => $marker];
        }
        return null;
    }

    public function delete(string $key, string $etag): string
    {
        $result = $this->s3->deleteObject([
            'Bucket' => $this->bucket, 'Key' => $key, 'IfMatch' => $etag,
            '@retries' => 0,
        ]);
        if (empty($result['DeleteMarker']) || empty($result['VersionId']) || $result['VersionId'] === 'null') {
            throw new RecycleBinException('S3 no confirmó un marcador de eliminación recuperable.');
        }
        return (string)$result['VersionId'];
    }

    public function copyVersion(string $key, string $destination, string $marker, string $version): ?string
    {
        $source = $this->head($key, $version);
        if ($source === null) return null;
        $this->requireReadable($source);
        $top = $this->latest($key);
        $previous = ($top['marker'] ?? false) && $top['VersionId'] === $marker
            ? $this->latest($key, $marker) : null;
        if ($previous === null || $previous['marker'] || $previous['VersionId'] !== $version) {
            throw new RecycleBinException('El marcador de origen cambió desde la eliminación.');
        }
        $copy = (new S3ObjectCopyService($this->s3, $this->bucket))->copy($key, $destination, $version);
        $id = $copy['VersionId'] ?? null;
        if ($id === null || $id === 'null') throw new RecycleBinException('S3 no confirmó la versión copiada.');
        return (string)$id;
    }

    public function restore(string $key, string $marker, string $version, bool $resuming): bool
    {
        $source = $this->head($key, $version);
        if ($source === null) return false;
        $this->requireReadable($source);
        $top = $this->latest($key);
        if ($resuming && $top !== null && !$top['marker'] && $top['VersionId'] === $version) return true;
        $previous = ($top['marker'] ?? false) && $top['VersionId'] === $marker
            ? $this->latest($key, $marker) : null;
        if ($previous === null || $previous['marker'] || $previous['VersionId'] !== $version) {
            throw new RecycleBinException('La clave cambió desde la eliminación. Se requiere revisar el conflicto.');
        }
        $this->s3->deleteObject(['Bucket' => $this->bucket, 'Key' => $key, 'VersionId' => $marker]);
        $active = $this->head($key);
        if ($active === null || (string)($active['VersionId'] ?? 'null') !== $version) {
            throw new RecycleBinException('S3 aún no confirma la versión restaurada como activa.');
        }
        return true;
    }
    private function requireReadable(array $source): void
    {
        $archived = in_array($source['StorageClass'] ?? '', ['GLACIER', 'DEEP_ARCHIVE'], true)
            || in_array($source['ArchiveStatus'] ?? '', ['ARCHIVE_ACCESS', 'DEEP_ARCHIVE_ACCESS'], true);
        if ($archived && !str_contains((string)($source['Restore'] ?? ''), 'ongoing-request="false"')) {
            throw new RecycleBinException('La versión está archivada en S3 y requiere recuperación previa de su clase de almacenamiento.');
        }
    }
}
