<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media\ImageEditor;

use ArcadeCloud\Drive\Core\DriveApplication;
use RuntimeException;

/** Internal orchestration only; not yet exposed through an HTTP endpoint. */
final class ImageReplacementCoordinator
{
    private ImageRecoveryRepository $journal;
    public function __construct(private DriveApplication $app)
    {
        $this->journal=new ImageRecoveryRepository($app->db());
    }

    private function requirePilotScope(int $user, string $key): void
    {
        if (getenv('ARCADECLOUD_IMAGE_ORIGINAL_ENABLED') !== '1'
            || $user !== 1 || !str_starts_with($key, 'Data/')
            || preg_match('~(?:^|/)(?:\.{1,2})(?:/|$)~', $key)
            || str_contains($key, '\\') || str_contains($key, '//')) {
            throw new RuntimeException('Sustitución de originales no habilitada para este archivo.', 403);
        }
    }

    public function replace(int $user,string $key,string $etag,string $version,string $path,string $operation): array
    {
        $row=$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
        $key=(string)$row['_key'];$id=(int)$row['id_'];
        $this->requirePilotScope($user,$key);
        if (trim((string)($row['Metadatos']??''))!=='' && !is_array(json_decode((string)$row['Metadatos'],true))) {
            throw new RuntimeException('Metadatos heredados requieren revisión.');
        }
        $authorize=function()use($user,$key,$id):void{
            $current=$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
            $this->requirePilotScope($user,(string)$current['_key']);
            if((int)$current['id_']!==$id)throw new RuntimeException('La referencia del archivo cambió.',409);
        };
        $hash=hash_file('sha256',$path);
        if(!$hash||$this->app->uploadCatalogRepository()->isContentBlocked($hash))throw new RuntimeException('Contenido no admitido.');
        $service=new ImageVersionedReplacement($this->app->s3(),$this->app->bucket());
        $saved=$service->replace($key,$etag,$version,$path,$authorize,function(array $record)use($operation,$user,$id,$hash):bool{
            if(!hash_equals($hash,$record['sha256']))throw new RuntimeException('El contenido temporal cambió.');
            return $this->journal->prepare($operation,$user,$id,$record);
        },$operation);
        $this->journal->markWritten($operation,$user,$id,$saved['version'],$saved['etag']);
        $this->finalize($operation,$user,$id,$key);
        return $saved;
    }

    /** Confirm an ambiguous write without repeating PUT. Only adopts the current
     * version if its operation marker, byte count and actual digest agree. */
    public function reconcile(int $user,string $key,string $operation): void
    {
        $row=$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
        $key=(string)$row['_key'];$id=(int)$row['id_'];
        $this->requirePilotScope($user,$key);
        $record=$this->journal->find($operation,$user,$id);
        if(!$record||$record['ObjectKey']!==$key)throw new RuntimeException('Operación no encontrada.');
        if($record['State']==='complete')return;
        if($record['State']==='prepared'){
            $request=['Bucket'=>$this->app->bucket(),'Key'=>$key];
            $head=$this->app->s3()->headObject($request);
            $version=$head['VersionId']??'';$etag=$head['ETag']??'';
            if(!$version||$version==='null'||!$etag||$version===$record['PreviousVersion']
                ||($head['Metadata']['arcadecloud-image-operation']??null)!==$operation
                ||($head['Metadata']['arcadecloud-sha256']??null)!==$record['TargetSHA256']
                ||(int)($head['ContentLength']??-1)!==(int)$record['TargetSize'])throw new RuntimeException('Resultado incierto; requiere revisión manual.',409);
            $object=$this->app->s3()->getObject($request+['VersionId'=>$version,'IfMatch'=>$etag,'@http'=>['stream'=>true]]);
            $body=$object['Body'];$count=0;$hash=hash_init('sha256');
            try{
                if(($object['VersionId']??null)!==$version||($object['ETag']??null)!==$etag)throw new RuntimeException('Versión no verificable.');
                while(!$body->eof()){
                    $chunk=$body->read(8192);
                    if($chunk===''||($count+=strlen($chunk))>(int)$record['TargetSize'])throw new RuntimeException('Lectura incompleta.');
                    hash_update($hash,$chunk);
                }
            }finally{$body->close();}
            if($count!==(int)$record['TargetSize']||!hash_equals($record['TargetSHA256'],hash_final($hash)))throw new RuntimeException('Huella de recuperación incompatible.');
            $this->journal->markWritten($operation,$user,$id,$version,$etag);
        }
        $this->finalize($operation,$user,$id,$key);
    }

    /** Restore an earlier verified version as a NEW version, never delete history.
     * Caller supplies the currently opened version and a fresh operation ID. */
    public function restore(int $user,string $key,string $priorOperation,string $currentEtag,string $currentVersion,string $operation): array
    {
        $row=$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
        $key=(string)$row['_key'];$id=(int)$row['id_'];
        $this->requirePilotScope($user,$key);
        $record=$this->journal->find($priorOperation,$user,$id);
        if(!$record||$record['ObjectKey']!==$key||$record['State']!=='complete')throw new RuntimeException('Respaldo no disponible.');
        $request=['Bucket'=>$this->app->bucket(),'Key'=>$key,'VersionId'=>$record['PreviousVersion'],'IfMatch'=>$record['PreviousETag']];
        $head=$this->app->s3()->headObject($request);
        $size=(int)($head['ContentLength']??-1);
        if($size<1||$size>ImageExportPolicy::MAX_BYTES||($head['VersionId']??null)!==$record['PreviousVersion'])throw new RuntimeException('Respaldo fuera del límite o no disponible.');
        $tmp=tmpfile();
        if(!is_resource($tmp))throw new RuntimeException('No se pudo preparar la restauración.');
        try{
            $object=$this->app->s3()->getObject($request+['@http'=>['stream'=>true]]);
            $body=$object['Body'];$count=0;
            try{
                if(($object['VersionId']??null)!==$record['PreviousVersion']||($object['ETag']??null)!==$record['PreviousETag'])throw new RuntimeException('Respaldo incompatible.');
                while(!$body->eof()){
                    $chunk=$body->read(8192);
                    if($chunk===''||($count+=strlen($chunk))>$size||fwrite($tmp,$chunk)!==strlen($chunk))throw new RuntimeException('Lectura incompleta.');
                }
            }finally{$body->close();}
            $path=stream_get_meta_data($tmp)['uri'];
            if($count!==$size||!fflush($tmp)||!hash_equals($record['PreviousSHA256'],(string)hash_file('sha256',$path)))throw new RuntimeException('Huella del respaldo incompatible.');
            return $this->replace($user,$key,$currentEtag,$currentVersion,$path,$operation);
        }finally{fclose($tmp);}
    }

    /** Retry only catalog/thumbnail finalization; never replay an uncertain PUT. */
    public function finalize(string $operation,int $user,int $id,string $key): void
    {
        $this->requirePilotScope($user,$key);
        $record=$this->journal->find($operation,$user,$id);
        if(!$record||$record['State']!=='written'||$record['ObjectKey']!==$key)throw new RuntimeException('No hay una escritura confirmada para reconciliar.');
        $row=$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
        if((int)$row['id_']!==$id)throw new RuntimeException('La referencia del archivo cambió.',409);
        $head=$this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$key]);
        if(($head['VersionId']??null)!==$record['NewVersion']||($head['ETag']??null)!==$record['NewETag']||(int)($head['ContentLength']??-1)!==(int)$record['TargetSize'])throw new RuntimeException('La versión actual cambió; requiere revisión.',409);
        $metadata=json_decode((string)($row['Metadatos']??''),true);
        if(!is_array($metadata)){
            if(trim((string)($row['Metadatos']??''))!=='')throw new RuntimeException('Metadatos heredados requieren revisión.');
            $metadata=[];
        }
        $metadata['hash_sha256']=$record['TargetSHA256'];
        $metadata['image_editor_version']=$record['NewVersion'];
        $metadata['image_editor_etag']=$record['NewETag'];
        $json=json_encode($metadata,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        $size=(int)$record['TargetSize'];$route=(string)$row['Ruta'];$physical=(string)$row['Encriptado'];
        $stmt=$this->app->db()->prepare('UPDATE FileS3 SET Tamano=?,Fecha=NOW(),Metadatos=? WHERE id_=? AND user_id_=? AND Found=1 AND Ruta=? AND Encriptado=? AND Metadatos <=> ?');
        if(!$stmt)throw new RuntimeException('No se pudo preparar la sincronización.');
        try{
            $previous=$row['Metadatos'];
            $stmt->bind_param('isiisss',$size,$json,$id,$user,$route,$physical,$previous);
            if(!$stmt->execute())throw new RuntimeException('No se pudo sincronizar el catálogo.');
        }finally{$stmt->close();}
        $check=$this->app->fileRecordLocator()->requireReadableByKey($user,$key);
        if((int)$check['id_']!==$id||(int)$check['Tamano']!==$size||($check['Metadatos']??null)!==$json)throw new RuntimeException('Catálogo pendiente de reconciliar.');
        $this->app->thumbnailService()->invalidateForFile($user,$key);
        $head=$this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$key]);
        if(($head['VersionId']??null)!==$record['NewVersion']||($head['ETag']??null)!==$record['NewETag'])throw new RuntimeException('Versión modificada durante la sincronización.',409);
        $this->journal->markComplete($operation,$user,$id);
    }
}
