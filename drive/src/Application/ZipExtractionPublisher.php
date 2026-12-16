<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use RuntimeException;

/** Internal worker only. No HTTP route. Caller must persist trusted job/plan and journal. */
final class ZipExtractionPublisher
{
    public function __construct(private DriveApplication $app) {}

    public function prepare(int $userId, string $sourceKey, string $destination, string $jobId, string $sourceEtag, array $manifest): array
    {
        $row=$this->app->fileRecordLocator()->requireReadableByKey($userId,$sourceKey);
        if (strtolower(pathinfo((string)$row['Nombre'],PATHINFO_EXTENSION))!=='zip') throw new RuntimeException('Origen no ZIP.');
        $this->assertSourceEtag((string)$row['_key'],$sourceEtag);
        $destination=NativeDrivePolicy::route($this->app->userStoragePath(),$userId,$destination);
        $destination=$this->app->uploadDestinationService()->resolve($userId,$destination);
        return (new ZipExtractionPublicationPlan(new StorageObjectNameCodec()))->build($destination,$jobId,$manifest)
            + ['user_id'=>$userId,'source_key'=>(string)$row['_key'],'source_etag'=>$sourceEtag];
    }

    /** Journal callback must durably record events and throw on failure. No automatic rollback of S3. */
    public function publish(int $userId, array $plan, callable $journal): array
    {
        if (getenv('ARCADECLOUD_ZIP_PUBLISH_ENABLED')!=='1') throw new RuntimeException('Publicación deshabilitada.');
        if (($plan['user_id']??null)!==$userId) throw new RuntimeException('Trabajo no autorizado.');
        $this->app->fileRecordLocator()->requireReadableByKey($userId,$plan['source_key']);
        $this->assertSourceEtag($plan['source_key'],$plan['source_etag']);
        $destination=NativeDrivePolicy::route($this->app->userStoragePath(),$userId,$plan['destination']);
        $this->app->uploadDestinationService()->resolve($userId,$destination);
        $s3=$this->app->s3(); $bucket=$this->app->bucket(); $db=$this->app->db();
        $journal('prepared',$plan);
        foreach ($plan['objects'] as $o) {
            $this->assertNoVisibleConflict($userId,$o['parent'],$o['name']);
            if (!$o['directory']) {
                $head=$s3->headObject(['Bucket'=>$bucket,'Key'=>$o['staging_key']]);
                if ((int)$head['ContentLength']!==$o['bytes'] || (string)$head['ETag']!==$o['etag']) throw new RuntimeException('Objeto temporal cambió.');
            }
        }
        foreach ($plan['objects'] as $o) {
            $journal('write_intent',['key'=>$o['key']]);
            if ($o['directory']) {
                $s3->putObject(['Bucket'=>$bucket,'Key'=>$o['key'],'Body'=>'','ContentType'=>'application/x-directory','IfNoneMatch'=>'*']);
            } else {
                $s3->copyObject(['Bucket'=>$bucket,'Key'=>$o['key'],'CopySource'=>rawurlencode($bucket.'/'.$o['staging_key']),
                    'CopySourceIfMatch'=>$o['etag'],'IfNoneMatch'=>'*','ChecksumAlgorithm'=>'SHA256']);
            }
            $head=$s3->headObject(['Bucket'=>$bucket,'Key'=>$o['key'],'ChecksumMode'=>'ENABLED']);
            if ((int)$head['ContentLength']!==($o['directory']?0:$o['bytes'])) throw new RuntimeException('Tamaño final inválido.');
            if (!$o['directory'] && !hash_equals(base64_encode(hex2bin($o['sha256'])),(string)($head['ChecksumSHA256']??''))) throw new RuntimeException('Checksum final inválido.');
            $journal('object_verified',['key'=>$o['key'],'etag'=>(string)$head['ETag']]);
        }
        if (!$db->begin_transaction()) throw new RuntimeException('No se pudo iniciar la transacción.');
        try {
            foreach ($plan['objects'] as $o) {
                $this->assertNoVisibleConflict($userId,$o['parent'],$o['name']);
                if ($o['directory']) {
                    $stmt=$db->prepare("INSERT INTO S3Folders (user_id_,Prefix,Nombre,ParentPrefix,Found,AccessType) VALUES (?,?,?,?,1,'normal')");
                    $stmt->bind_param('isss',$userId,$o['key'],$o['name'],$o['parent']);
                } else {
                    $metadata=json_encode(['zip_extraction'=>['job_id'=>$plan['job_id'],'sha256'=>$o['sha256']]],JSON_THROW_ON_ERROR);
                    $stmt=$db->prepare("INSERT INTO FileS3 (Nombre,Encriptado,Tamano,Metadatos,Ruta,Found,AccessType,user_id_) VALUES (?,?,?,?,?,1,'normal',?)");
                    $stmt->bind_param('ssissi',$o['name'],$o['basename'],$o['bytes'],$metadata,$o['parent'],$userId);
                }
                try { if (!$stmt->execute() || $stmt->affected_rows!==1) throw new RuntimeException('Registro no confirmado.'); }
                finally { $stmt->close(); }
            }
            foreach ($plan['objects'] as $o) $this->verifyCatalogRecord($userId,$o);
            if (!$db->commit()) throw new RuntimeException('No se pudo confirmar la transacción.');
        } catch (\Throwable $error) {
            $db->rollback();
            throw $error;
        }
        $journal('catalog_committed',['job_id'=>$plan['job_id'],'objects'=>count($plan['objects'])]);
        return ['published'=>true,'job_id'=>$plan['job_id'],'objects'=>count($plan['objects']),'total_bytes'=>$plan['total_bytes']];
    }

    private function assertSourceEtag(string $key,string $etag): void
    {
        if ($etag==='') throw new RuntimeException('Falta ETag del ZIP.');
        $head=$this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$key]);
        if (!hash_equals($etag,(string)$head['ETag'])) throw new RuntimeException('El ZIP original cambió.');
    }

    private function verifyCatalogRecord(int $userId,array $o): void
    {
        $db=$this->app->db();
        if ($o['directory']) {
            $stmt=$db->prepare('SELECT Nombre,ParentPrefix FROM S3Folders WHERE user_id_=? AND Prefix=? AND Found=1');
            $stmt->bind_param('is',$userId,$o['key']);
        } else {
            $stmt=$db->prepare('SELECT Nombre,Tamano,Ruta FROM FileS3 WHERE user_id_=? AND Ruta=? AND Encriptado=? AND Found=1');
            $stmt->bind_param('iss',$userId,$o['parent'],$o['basename']);
        }
        try {
            if (!$stmt->execute()) throw new RuntimeException('No se pudo verificar el catálogo.');
            $result=$stmt->get_result();
            $row=$result->fetch_assoc();
            if (!$row || $result->num_rows!==1 || (string)$row['Nombre']!==$o['name']
                || ($o['directory'] ? (string)$row['ParentPrefix']!==$o['parent'] : ((int)$row['Tamano']!==$o['bytes'] || (string)$row['Ruta']!==$o['parent']))) throw new RuntimeException('Registro no coincide.');
        } finally { $stmt->close(); }
    }

    private function assertNoVisibleConflict(int $userId,string $parent,string $name): void
    {
        $db=$this->app->db();
        foreach (['SELECT 1 FROM S3Folders WHERE user_id_=? AND ParentPrefix=? AND Nombre=? AND Found=1 LIMIT 1',
                  'SELECT 1 FROM FileS3 WHERE user_id_=? AND Ruta=? AND Nombre=? AND Found=1 LIMIT 1'] as $sql) {
            $stmt=$db->prepare($sql);
            try {
                $stmt->bind_param('iss',$userId,$parent,$name);
                if (!$stmt->execute()) throw new RuntimeException('Consulta de colisión fallida.');
                $stmt->store_result();
                if ($stmt->num_rows>0) throw new RuntimeException('Ya existe un elemento con ese nombre.');
            } finally { $stmt->close(); }
        }
    }
}
