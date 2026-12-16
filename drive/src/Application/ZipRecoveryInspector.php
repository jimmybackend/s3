<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use Aws\Exception\AwsException;
use RuntimeException;

/** Read-only inspection of a persisted recovery job. Never replays a cloud write. */
final class ZipRecoveryInspector
{
    public function __construct(private DriveApplication $app) {}

    public function inspect(int $user,string $id): array
    {
        $job=(new ZipJobStore($this->app->db()))->getForUser($user,$id);
        if ($job['Status']!=='recovery_required') throw new RuntimeException('Trabajo no recuperable.');
        if ($job['WorkerToken']!==null) return ['ready'=>false,'reason'=>'worker_not_fenced'];
        if ($job['PlanJson']===null||$job['ReceiptJson']===null) return ['ready'=>false,'reason'=>'missing_manifest'];
        $plan=json_decode($job['PlanJson'],true,64,JSON_THROW_ON_ERROR);
        $receipt=json_decode($job['ReceiptJson'],true,64,JSON_THROW_ON_ERROR);
        if (($plan['user_id']??null)!==$user) throw new RuntimeException('Plan no autorizado.');
        $dest=NativeDrivePolicy::route($this->app->userStoragePath(),$user,$plan['destination']);
        if ($dest!==$plan['destination']) throw new RuntimeException('Destino inválido.');
        $this->app->uploadDestinationService()->resolve($user,$dest);
        if ($job['Operation']==='compress') {
            $r=ZipCompressionReceipt::validate($id,$plan,$receipt);
            $objects=[['key'=>$plan['key'],'parent'=>$dest,'basename'=>$plan['basename'],'name'=>$plan['name'],'directory'=>false,'bytes'=>$r['bytes'],'sha256'=>$r['sha256']]];
        } else {
            if (($plan['job_id']??null)!==$id || ($receipt['job_id']??null)!==$id) throw new RuntimeException('Identidad inválida.');
            $objects=$plan['objects']??[];
        }
        if (!is_array($objects)||!array_is_list($objects)||count($objects)!==(int)$job['TotalItems']||count($objects)<1||count($objects)>1000) throw new RuntimeException('Plan incompleto.');
        $journal=$this->rows("SELECT EventName,PayloadJson FROM ZipManagerJournal WHERE JobId=? AND EventName IN ('write_intent','object_verified') ORDER BY id LIMIT 4001",[$id]);
        if (count($journal)>4000) throw new RuntimeException('Diario fuera de límite.');
        $intent=[];$verified=[];
        foreach ($journal as $event) {
            $data=json_decode($event['PayloadJson'],true,32,JSON_THROW_ON_ERROR);
            if (!is_string($data['key']??null)) throw new RuntimeException('Diario inválido.');
            if ($event['EventName']==='write_intent') $intent[$data['key']]=true;
            elseif (isset($intent[$data['key']])&&is_string($data['etag']??null)&&$data['etag']!=='') $verified[$data['key']]=$data['etag'];
        }
        $result=[];$seen=[];$parents=[$dest=>true];
        foreach ($objects as $o) {
            $key=$o['key'];$parent=$o['parent'];$dir=$o['directory'];
            StorageObjectNameCodec::assertS3KeyLength($key);
            if (!is_bool($dir)||isset($seen[$key])||!isset($parents[$parent])||!str_starts_with($key,$dest)
                || $key!==$parent.$o['basename'].($dir?'/':'')
                || !preg_match($dir?'/\Ad_[a-f0-9]{16}-[^\/]+\z/u':'/\Af_[a-f0-9]{16}-[^\/]+\z/u',$o['basename'])
                || substr($o['basename'],19)!==$o['name']) throw new RuntimeException('Jerarquía no autorizada.');
            $seen[$key]=true;if ($dir)$parents[$key]=true;
            $state=$this->objectState($o,$verified[$key]??null);
            $catalog=$this->catalogState($user,$id,$job['Operation'],$o);
            $result[]=['object'=>$o,'s3'=>$state,'catalog'=>$catalog,'decision'=>ZipRecoveryPolicy::decide($state,$catalog,isset($intent[$key]),isset($verified[$key]))];
        }
        return ['ready'=>true,'job'=>$job,'objects'=>$result];
    }

    private function objectState(array $o,?string $etag): string
    {
        try {
            $h=$this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$o['key'],'ChecksumMode'=>'ENABLED']);
        } catch (AwsException $e) {
            if ($e->getStatusCode()===404 && in_array($e->getAwsErrorCode(),['NotFound','NoSuchKey','404',null],true)) return 'missing';
            throw new RuntimeException('No se pudo determinar estado S3.');
        }
        if ($etag===null || !hash_equals($etag,(string)$h['ETag'])) return 'conflict';
        if ($o['directory']) return (int)$h['ContentLength']===0 && (string)$h['ContentType']==='application/x-directory'?'matching':'conflict';
        if (!preg_match('/\A[a-f0-9]{64}\z/',$o['sha256'])) return 'conflict';
        return (int)$h['ContentLength']===$o['bytes'] && hash_equals(base64_encode(hex2bin($o['sha256'])),(string)($h['ChecksumSHA256']??''))?'matching':'conflict';
    }

    private function catalogState(int $user,string $job,string $operation,array $o): string
    {
        $folders=$this->rows('SELECT Prefix,Nombre,ParentPrefix,Found,AccessType FROM S3Folders WHERE user_id_=? AND (Prefix=? OR (ParentPrefix=? AND Nombre=?))',[$user,$o['key'],$o['parent'],$o['name']]);
        $files=$this->rows('SELECT Nombre,Encriptado,Tamano,Ruta,Metadatos,Found,AccessType FROM FileS3 WHERE user_id_=? AND Ruta=? AND (Encriptado=? OR Nombre=?)',[$user,$o['parent'],$o['basename'],$o['name']]);
        if (!$folders&&!$files) return 'missing';
        if ($o['directory']) {
            if (count($folders)!==1||$files) return 'conflict';
            $r=$folders[0];
            return $r['Prefix']===$o['key']&&$r['Nombre']===$o['name']&&$r['ParentPrefix']===$o['parent']&&(int)$r['Found']===1&&$r['AccessType']==='normal'?'matching':'conflict';
        }
        if ($folders||count($files)!==1) return 'conflict';
        $r=$files[0];$meta=json_decode((string)$r['Metadatos'],true);
        $zip=$meta[$operation==='compress'?'zip_compression':'zip_extraction']??[];
        return $r['Nombre']===$o['name']&&$r['Encriptado']===$o['basename']&&$r['Ruta']===$o['parent']&&(int)$r['Tamano']===$o['bytes']&&(int)$r['Found']===1&&$r['AccessType']==='normal'&&($zip['job_id']??null)===$job&&($zip['sha256']??null)===$o['sha256']?'matching':'conflict';
    }

    private function rows(string $sql,array $args): array
    {
        $stmt=$this->app->db()->prepare($sql);
        if (!$stmt) throw new RuntimeException('Consulta de recuperación fallida.');
        try {if (!$stmt->execute($args)) throw new RuntimeException('Consulta de recuperación fallida.');return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);}
        finally {$stmt->close();}
    }
}
