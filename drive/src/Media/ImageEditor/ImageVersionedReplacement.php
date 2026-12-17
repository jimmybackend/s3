<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media\ImageEditor;

use Aws\S3\S3Client;
use RuntimeException;

/** Internal versioned replacement primitive. Not exposed by a production endpoint. */
final class ImageVersionedReplacement
{
    public function __construct(private S3Client $s3, private string $bucket) {}

    public function replace(string $key, string $etag, string $version, string $path, callable $authorize, callable $persistRecovery, string $operation): array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D',$operation)) throw new RuntimeException('Operación inválida.');
        if ($key==='' || $etag==='' || $version==='' || $version==='null') throw new RuntimeException('Versión original no verificable.');
        $info=ImageExportPolicy::inspect($path);
        $request=['Bucket'=>$this->bucket,'Key'=>$key];
        $status=$this->s3->getBucketVersioning(['Bucket'=>$this->bucket]);
        if (($status['Status']??null)!=='Enabled') throw new RuntimeException('Versionado no habilitado; guarda una copia.');
        $authorize();
        $head=$this->s3->headObject($request);
        if (($head['ETag']??null)!==$etag || ($head['VersionId']??null)!==$version) throw new RuntimeException('El original cambió.',409);
        if (($head['ContentType']??null)!==$info['mime']) throw new RuntimeException('No se permite cambiar el formato del original.');
        // Refuse metadata we cannot faithfully carry into a new version.
        if (!empty($head['ContentEncoding']) || !empty($head['ObjectLockMode'])
            || !empty($head['ObjectLockRetainUntilDate']) || !empty($head['ObjectLockLegalHoldStatus'])
            || !empty($head['SSECustomerAlgorithm']) || !empty($head['WebsiteRedirectLocation'])
            || !empty($head['MissingMeta'])) {
            throw new RuntimeException('El original tiene propiedades especiales; guarda una copia.');
        }
        $size=(int)($head['ContentLength']??-1);
        if ($size<1 || $size>ImageExportPolicy::MAX_BYTES) throw new RuntimeException('Original fuera del límite.');
        // Read the immutable previous version into a bounded temporary file.
        $tmp=tmpfile();
        if (!is_resource($tmp)) throw new RuntimeException('No se pudo preparar la verificación del respaldo.');
        try {
            $old=$this->s3->getObject($request+['VersionId'=>$version,'IfMatch'=>$etag,'@http'=>['stream'=>true]]);
            $body=$old['Body'];
            $written=0;
            try {
                while (!$body->eof()) {
                    $chunk=$body->read(8192);
                    if ($chunk==='') throw new RuntimeException('Lectura incompleta del respaldo.');
                    $written+=strlen($chunk);
                    if ($written>$size || fwrite($tmp,$chunk)!==strlen($chunk)) throw new RuntimeException('Respaldo no verificable.');
                }
            } finally { $body->close(); }
            if ($written!==$size || ($old['VersionId']??null)!==$version || ($old['ETag']??null)!==$etag) throw new RuntimeException('Respaldo no verificable.');
            $oldInfo=ImageExportPolicy::inspect(stream_get_meta_data($tmp)['uri']);
            if ($oldInfo['mime']!==$info['mime']) throw new RuntimeException('Formato original incompatible.');
            $backupHash=hash_file('sha256',stream_get_meta_data($tmp)['uri']);
            $newHash=hash_file('sha256',$path);
            if (!$backupHash || !$newHash) throw new RuntimeException('No se pudo verificar la huella.');
            if (hash_equals($backupHash,$newHash)) throw new RuntimeException('La imagen no contiene cambios de bytes.');
            $authorize();
            // Require an acknowledged recovery record before the conditional write.
            $record=['key'=>$key,'previous_version'=>$version,'previous_etag'=>$etag,'previous_sha256'=>$backupHash,'sha256'=>$newHash,'size'=>$info['size']];
            if ($persistRecovery($record)!==true) throw new RuntimeException('No se confirmó el registro de recuperación.');
            $current=$this->s3->headObject($request);
            if (($current['ETag']??null)!==$etag || ($current['VersionId']??null)!==$version) throw new RuntimeException('El original cambió.',409);
            $put=$request+['@retries'=>0,'IfMatch'=>$etag,'SourceFile'=>$path,'ContentType'=>$info['mime'],'ChecksumSHA256'=>base64_encode(hex2bin($newHash))];
            foreach (['Metadata','CacheControl','ContentDisposition','ContentLanguage','Expires','StorageClass','ServerSideEncryption','SSEKMSKeyId','BucketKeyEnabled'] as $field) if (isset($head[$field])) $put[$field]=$head[$field];
            $put['Metadata']=array_merge($put['Metadata']??[],['arcadecloud-image-operation'=>$operation,'arcadecloud-sha256'=>$newHash]);
            $saved=$this->s3->putObject($put);
            if (empty($saved['VersionId']) || $saved['VersionId']==='null' || empty($saved['ETag'])) throw new RuntimeException('Escritura no confirmada; requiere reconciliación del registro.');
            return ['previous_version'=>$version,'previous_sha256'=>$backupHash,'version'=>$saved['VersionId']??null,'etag'=>$saved['ETag']??null,'sha256'=>$newHash,'size'=>$info['size']];
        } finally { fclose($tmp); }
    }
}
