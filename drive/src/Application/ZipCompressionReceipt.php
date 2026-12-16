<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use RuntimeException;

/** Validates the private stage_compress response against the persisted server plan. */
final class ZipCompressionReceipt
{
    public static function validate(string $jobId, array $plan, array $receipt): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $jobId)
            || ($receipt['job_id'] ?? null) !== $jobId
            || ($receipt['staged'] ?? null) !== true
            || ($receipt['published'] ?? null) !== false) {
            throw new RuntimeException('Respuesta de compresión inválida.');
        }
        $format=$plan['format']??'zip';
        if (($receipt['format']??'zip')!==$format) throw new RuntimeException('Formato de resultado incompatible.');
        $key = 'arcadecloud-lambda-results/zip-jobs/'.$jobId.'/'.ArchiveFormat::stagingName($format);
        $bytes = $receipt['bytes'] ?? null;
        $hash = $receipt['sha256'] ?? null;
        $etag = $receipt['etag'] ?? null;
        $entries = $plan['entries'] ?? null;
        $total = $plan['total_bytes'] ?? null;
        if (!is_array($entries) || !array_is_list($entries) || count($entries)<1 || count($entries)>200
            || !is_int($total) || $total<0 || $total>268435456
            || ($receipt['count'] ?? null)!==count($entries)
            || ($receipt['source_bytes'] ?? null)!==$total
            || ($receipt['staging_key'] ?? null)!==$key
            || !is_int($bytes) || $bytes<($format==='zip'?22:1) || $bytes>276824064
            || !is_string($hash) || !preg_match('/\A[a-f0-9]{64}\z/',$hash)
            || !is_string($etag) || !preg_match('/\A"[a-f0-9]{32}"\z/i',$etag)) {
            throw new RuntimeException('Manifiesto ZIP incompatible con el trabajo.');
        }
        return ['job_id'=>$jobId,'staging_key'=>$key,'bytes'=>$bytes,'sha256'=>$hash,'etag'=>$etag,
            'count'=>count($entries),'source_bytes'=>$total];
    }

    public static function verifyObject(array $head, array $receipt, bool $checksumRequired): void
    {
        if (!isset($head['ContentLength']) || (int)$head['ContentLength']!==$receipt['bytes'])
            throw new RuntimeException('Tamaño ZIP incorrecto.');
        if (!$checksumRequired && ($head['ETag'] ?? null)!==$receipt['etag'])
            throw new RuntimeException('Objeto temporal modificado.');
        if ($checksumRequired && !hash_equals(base64_encode(hex2bin($receipt['sha256'])),(string)($head['ChecksumSHA256']??'')))
            throw new RuntimeException('Checksum SHA-256 incorrecto.');
    }
}
