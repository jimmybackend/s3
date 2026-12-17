<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Storage;

use Aws\Exception\MultipartUploadException;
use Aws\S3\MultipartCopy;
use Aws\S3\S3Client;

/** Server-side copying; no object bytes pass through PHP memory or disk. */
final class S3ObjectCopyService
{
    public function __construct(private S3Client $s3, private string $bucket) {}

    public function copy(string $sourceKey, string $destinationKey, ?string $sourceVersion = null): array
    {
        StorageObjectNameCodec::assertS3KeyLength($destinationKey);
        $head = ['Bucket' => $this->bucket, 'Key' => $sourceKey];
        if ($sourceVersion !== null) $head['VersionId'] = $sourceVersion;
        $source = $this->s3->headObject($head);
        $encryption = [];
        if ($sourceVersion !== null) {
            foreach (['ServerSideEncryption', 'SSEKMSKeyId', 'BucketKeyEnabled'] as $field) {
                if (isset($source[$field])) $encryption[$field] = $source[$field];
            }
        }
        if ((int)$source['ContentLength'] <= 5 * 1024 * 1024 * 1024) {
            $params = [
                'Bucket' => $this->bucket,
                'Key' => $destinationKey,
                'CopySource' => rawurlencode($this->bucket . '/' . $sourceKey)
                    . ($sourceVersion === null ? '' : '?versionId=' . rawurlencode($sourceVersion)),
                'ACL' => 'private',
                'MetadataDirective' => 'COPY',
                'IfNoneMatch' => '*',
            ] + $encryption;
            if (!empty($source['ETag'])) $params['CopySourceIfMatch'] = (string)$source['ETag'];
            return $this->s3->copyObject($params)->toArray();
        }

        $origin = ['source_bucket' => $this->bucket, 'source_key' => $sourceKey];
        if ($sourceVersion !== null) $origin['source_version_id'] = $sourceVersion;
        $encodedSource = rawurlencode($this->bucket . '/' . $sourceKey);
        $copy = new MultipartCopy($this->s3, $origin, [
            'bucket' => $this->bucket,
            'key' => $destinationKey,
            'acl' => 'private',
            // The SDK derives the explicit VersionId when it builds the versioned HEAD request.
            'source_metadata' => $sourceVersion === null ? $source : null,
            'concurrency' => 2,
            'part_size' => 512 * 1024 * 1024,
            'before_initiate' => static function (\Aws\CommandInterface $command) use ($encryption): void {
                foreach ($encryption as $field => $value) $command[$field] = $value;
            },
            'before_upload' => static function (\Aws\CommandInterface $command) use ($sourceVersion, $encodedSource): void {
                if ($sourceVersion !== null) {
                    $command['CopySource'] = $encodedSource . '?versionId=' . rawurlencode($sourceVersion);
                }
            },
            'before_complete' => static function (\Aws\CommandInterface $command): void {
                $command['IfNoneMatch'] = '*';
            },
        ]);
        try {
            return $copy->copy()->toArray();
        } catch (MultipartUploadException $error) {
            $upload = $error->getState()->getId();
            if (!empty($upload['UploadId'])) {
                try { $this->s3->abortMultipartUpload($upload); } catch (\Throwable) {}
            }
            throw $error;
        }
    }
}
