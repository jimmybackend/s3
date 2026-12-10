<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** Reuses ciphertext from an interrupted conditional S3 write. Authentication follows in the archive store. */
final class MailBackupObjectReader
{
    public function __construct(private readonly S3Client $s3, private readonly string $bucket)
    {
    }

    public function read(string $key, mixed $target, int $size, ?string $version = null): bool
    {
        try {
            $request = ['Bucket'=>$this->bucket, 'Key'=>$key, 'Range'=>'bytes=0-'.$size, '@http'=>['stream'=>true]];
            if ($version !== null) $request['VersionId'] = $version;
            $response = $this->s3->getObject($request);
        } catch (AwsException $error) {
            if ($error->getStatusCode() === 404) return false;
            throw $error;
        }

        $body = $response['Body'] ?? null;
        if (!$body instanceof StreamInterface) throw new RuntimeException('Pending backup stream unavailable.');
        try {
            if ((int)($response['ContentLength'] ?? -1) !== $size) throw new RuntimeException('Pending backup size differs.');
            $remaining = $size;
            while ($remaining > 0) {
                $chunk = $body->read(min($remaining, 65536));
                if ($chunk === '' || fwrite($target, $chunk) !== strlen($chunk)) throw new RuntimeException('Pending backup is incomplete.');
                $remaining -= strlen($chunk);
            }
            if ($body->read(1) !== '') throw new RuntimeException('Unexpected pending backup data.');
            return true;
        } finally {
            $body->close();
        }
    }
}
