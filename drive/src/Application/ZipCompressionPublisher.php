<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use RuntimeException;

/** Private worker service. Only persisted, server-generated plans and receipts may enter here. */
final class ZipCompressionPublisher
{
    public function __construct(private DriveApplication $app) {}

    public function publish(int $userId,string $jobId,array $plan,array $receipt,callable $journal): array
    {
        if (getenv('ARCADECLOUD_ZIP_PUBLISH_ENABLED')!=='1') throw new RuntimeException('Publicación deshabilitada.');
        if ($userId<=0 || ($plan['user_id']??null)!==$userId) throw new RuntimeException('Trabajo no autorizado.');
        $receipt=ZipCompressionReceipt::validate($jobId,$plan,$receipt);
        $destination=$plan['destination']??'';
        if (!is_string($destination) || $destination==='') throw new RuntimeException('Destino inválido.');
        $route=$this->app->uploadDestinationService()->resolve($userId,NativeDrivePolicy::route($this->app->userStoragePath(),$userId,$destination));
        if ($route!==$destination) throw new RuntimeException('Destino modificado.');
        $name=$plan['name']??'';
        $basename=$plan['basename']??'';
        if (!is_string($name) || !preg_match('//u',$name) || strlen($name)>180 || trim($name," .")!==$name
            || ArchiveFormat::output($name)!==($plan['format']??'zip') || preg_match('/[\x00-\x1f\x7f]/',$name)
            || strpbrk($name,'\\/:*?"<>|')!==false || !is_string($basename)
            || !preg_match('/\Af_[a-f0-9]{16}-(.+)\z/u',$basename,$match) || $match[1]!==$name
            || ($plan['key']??null)!==$route.$basename) throw new RuntimeException('Nombre de destino inválido.');
        $key=$route.$basename;
        StorageObjectNameCodec::assertS3KeyLength($key);
        $this->assertFolderAccess($userId,$route);
        // Rebuild the authorized snapshot, including empty and protected folders.
        // Ignore the freshly generated destination basename; reuse the persisted key.
        $fresh=(new ZipCompressionPlan($this->app))->build($userId,$plan['selection']??[],$route,$name);
        if ($fresh['entries']!==$plan['entries'] || $fresh['total_bytes']!==$plan['total_bytes'])
            throw new RuntimeException('La selección de origen cambió.');
        $s3=$this->app->s3(); $bucket=$this->app->bucket(); $db=$this->app->db();
        // Revalidate file authorization and current revision before copying.
        foreach ($plan['entries'] as $entry) {
            if (($entry['directory']??null)===true) continue;
            $row=$this->app->fileRecordLocator()->requireReadableByKey($userId,$entry['key']);
            $this->assertFolderAccess($userId,(string)$row['Ruta']);
            $head=$s3->headObject(['Bucket'=>$bucket,'Key'=>$entry['key']]);
            if ((string)$head['ETag']!==$entry['etag'] || (int)$head['ContentLength']!==$entry['bytes'])
                throw new RuntimeException('Archivo origen modificado.');
        }
        $this->assertAvailable($userId,$route,$name);
        ZipCompressionReceipt::verifyObject($s3->headObject(['Bucket'=>$bucket,'Key'=>$receipt['staging_key']])->toArray(),$receipt,false);
        $journal('prepared',['plan'=>$plan,'receipt'=>$receipt]);
        $journal('write_intent',['key'=>$key]);
        $s3->copyObject(['Bucket'=>$bucket,'Key'=>$key,'CopySource'=>rawurlencode($bucket.'/'.$receipt['staging_key']),
            'CopySourceIfMatch'=>$receipt['etag'],'IfNoneMatch'=>'*','ChecksumAlgorithm'=>'SHA256']);
        $head=$s3->headObject(['Bucket'=>$bucket,'Key'=>$key,'ChecksumMode'=>'ENABLED']);
        ZipCompressionReceipt::verifyObject($head->toArray(),$receipt,true);
        $journal('object_verified',['key'=>$key,'etag'=>(string)$head['ETag'],'sha256'=>$receipt['sha256']]);
        if (!$db->begin_transaction()) throw new RuntimeException('No se pudo iniciar la transacción.');
        try {
            $this->assertFolderAccess($userId,$route);
            $this->assertAvailable($userId,$route,$name);
            $metadata=json_encode(['zip_compression'=>['job_id'=>$jobId,'sha256'=>$receipt['sha256'],
                'entries'=>$receipt['count'],'source_bytes'=>$receipt['source_bytes']]],JSON_THROW_ON_ERROR);
            $bytes=$receipt['bytes'];
            $stmt=$db->prepare("INSERT INTO FileS3 (Nombre,Encriptado,Tamano,Metadatos,Ruta,Found,AccessType,user_id_) VALUES (?,?,?,?,?,1,'normal',?)");
            if (!$stmt) throw new RuntimeException('No se pudo preparar el registro.');
            try {
                $stmt->bind_param('ssissi',$name,$basename,$bytes,$metadata,$route,$userId);
                if (!$stmt->execute() || $stmt->affected_rows!==1) throw new RuntimeException('Registro no confirmado.');
                $id=(int)$stmt->insert_id;
            } finally {$stmt->close();}
            $stmt=$db->prepare('SELECT Nombre,Encriptado,Tamano,Ruta,Metadatos FROM FileS3 WHERE id_=? AND user_id_=? AND Found=1');
            if (!$stmt) throw new RuntimeException('No se pudo preparar la verificación.');
            try {
                $stmt->bind_param('ii',$id,$userId);
                if (!$stmt->execute()) throw new RuntimeException('Consulta fallida.');
                $result=$stmt->get_result(); $row=$result->fetch_assoc();
                if (!$row || $result->num_rows!==1 || $row['Nombre']!==$name || $row['Encriptado']!==$basename
                    || (int)$row['Tamano']!==$bytes || $row['Ruta']!==$route
                    || json_decode((string)$row['Metadatos'],true)!==json_decode($metadata,true)) throw new RuntimeException('Catálogo inconsistente.');
            } finally {$stmt->close();}
            if (!$db->commit()) throw new RuntimeException('No se pudo confirmar la transacción.');
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        $journal('catalog_committed',['job_id'=>$jobId,'id'=>$id,'key'=>$key]);
        return ['published'=>true,'job_id'=>$jobId,'id'=>$id,'name'=>$name,'bytes'=>$bytes];
    }

    private function assertFolderAccess(int $userId,string $route): void
    {
        $root=$this->app->userStoragePath()->rootForUser($userId);
        $cursor=$route;
        for ($depth=0;$cursor!==$root;$depth++) {
            if ($depth>=64 || !str_starts_with($cursor,$root)) throw new RuntimeException('Jerarquía inválida.');
            $stmt=$this->app->db()->prepare('SELECT ParentPrefix,AccessType FROM S3Folders WHERE user_id_=? AND Prefix=? AND Found=1');
            if (!$stmt) throw new RuntimeException('Consulta de carpeta fallida.');
            try {
                $stmt->bind_param('is',$userId,$cursor);
                if (!$stmt->execute()) throw new RuntimeException('Consulta de carpeta fallida.');
                $result=$stmt->get_result(); $row=$result->fetch_assoc();
                if (!$row || $result->num_rows!==1 || !in_array($row['AccessType'],['normal','unlocked'],true)) throw new RuntimeException('Carpeta no accesible.');
            } finally {$stmt->close();}
            $parent=(string)$row['ParentPrefix'];
            if ($parent==='' || strlen($parent)>=strlen($cursor) || !str_starts_with($cursor,$parent)) throw new RuntimeException('Jerarquía inválida.');
            $cursor=$parent;
        }
    }

    private function assertAvailable(int $userId,string $route,string $name): void
    {
        foreach (['SELECT 1 FROM FileS3 WHERE user_id_=? AND Ruta=? AND Nombre=? AND Found=1 LIMIT 1',
                  'SELECT 1 FROM S3Folders WHERE user_id_=? AND ParentPrefix=? AND Nombre=? AND Found=1 LIMIT 1'] as $sql) {
            $stmt=$this->app->db()->prepare($sql);
            if (!$stmt) throw new RuntimeException('Consulta de colisión fallida.');
            try {
                $stmt->bind_param('iss',$userId,$route,$name);
                if (!$stmt->execute()) throw new RuntimeException('Consulta de colisión fallida.');
                $stmt->store_result();
                if ($stmt->num_rows>0) throw new RuntimeException('Nombre de destino ocupado.');
            } finally {$stmt->close();}
        }
    }
}
