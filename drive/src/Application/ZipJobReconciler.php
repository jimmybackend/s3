<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use RuntimeException;

/** First recovery mode: restore catalog only when every permanent object is proven.
 * Optional conditional copies for previously untouched keys; no deletes or Lambda calls.
 */
final class ZipJobReconciler
{
    public function __construct(private DriveApplication $app,private ZipJobStore $store) {}

    public function recover(int $user,string $id): array
    {
        if (getenv('ARCADECLOUD_ZIP_RECOVERY_ENABLED')!=='1' || getenv('ARCADECLOUD_ZIP_SAME_BUCKET_VERIFIED')!=='1')
            throw new RuntimeException('Recuperación ZIP deshabilitada.');
        $this->store->prepareRecovery($user,$id);
        return $this->store->reconcileStopped($user,$id,function(array $job,array $events) use ($user,$id): array {
            $plan=json_decode((string)$job['PlanJson'],true,64,JSON_THROW_ON_ERROR);
            $receipt=json_decode((string)$job['ReceiptJson'],true,64,JSON_THROW_ON_ERROR);
            if (!is_array($plan)||!is_array($receipt)||($plan['user_id']??null)!==$user) throw new RuntimeException('Plan inválido.');
            $dest=$plan['destination'];
            if ($dest!==NativeDrivePolicy::route($this->app->userStoragePath(),$user,$dest)
                || $dest!==$this->app->uploadDestinationService()->resolve($user,$dest)) throw new RuntimeException('Destino no autorizado.');
            $this->folderAccess($user,$dest);
            if ($job['Operation']==='compress') {
                $r=ZipCompressionReceipt::validate($id,$plan,$receipt);
                $objects=[['directory'=>false,'key'=>$plan['key'],'parent'=>$dest,'name'=>$plan['name'],'basename'=>$plan['basename'],
                    'bytes'=>$r['bytes'],'sha256'=>$r['sha256'],'staging_key'=>$r['staging_key'],'etag'=>$r['etag'],'metadata'=>['zip_compression'=>['job_id'=>$id,'sha256'=>$r['sha256'],'entries'=>$r['count'],'source_bytes'=>$r['source_bytes']]]]];
            } elseif ($job['Operation']==='extract' && ($plan['job_id']??null)===$id) {
                $objects=$plan['objects'];
                foreach ($objects as &$o) if (!$o['directory']) $o['metadata']=['zip_extraction'=>['job_id'=>$id,'sha256'=>$o['sha256']]];
                unset($o);
            } else throw new RuntimeException('Operación inválida.');
            if (!is_array($objects)||count($objects)!==(int)$job['TotalItems']||count($objects)<1||count($objects)>1000)
                throw new RuntimeException('Plan incompleto.');
            $intent=[];$verified=[];$prepared=false;
            $planHash=hash('sha256',(string)$job['PlanJson']);
            $receiptHash=hash('sha256',(string)$job['ReceiptJson']);
            foreach ($events as $event) {
                $data=json_decode($event['PayloadJson'],true,64,JSON_THROW_ON_ERROR);
                if ($event['EventName']==='recovery_prepared') {
                    if (($data['plan_hash']??null)!==$planHash || ($data['receipt_hash']??null)!==$receiptHash) throw new RuntimeException('Plan de recuperación modificado.');
                    $prepared=true;
                    continue;
                }
                $key=$data['key']??null;
                if (!is_string($key)) throw new RuntimeException('Diario inválido.');
                if ($event['EventName']==='write_intent') $intent[$key]=true;
                elseif (isset($intent[$key]) && is_string($data['etag']??null)) $verified[$key]=$data['etag'];
                else throw new RuntimeException('Diario inconsistente.');
            }
            if (!$prepared) throw new RuntimeException('Falta intención persistente de recuperación.');
            $parents=[$dest=>true];$seen=[];$restore=[];
            foreach ($objects as $o) {
                $key=$o['key'];$parent=$o['parent'];$name=$o['name'];$base=$o['basename'];$dir=$o['directory'];
                if (!is_bool($dir)||!isset($parents[$parent])||isset($seen[$key])||$key!==$parent.$base.($dir?'/':'')
                    || !preg_match($dir?'/\Ad_[a-f0-9]{16}-(.+)\z/u':'/\Af_[a-f0-9]{16}-(.+)\z/u',$base,$m)||$m[1]!==$name
                    || str_contains($name,'/')||str_contains($name,'\\')||preg_match('/[\x00-\x1f\x7f]/',$name)) throw new RuntimeException('Identidad física inválida.');
                StorageObjectNameCodec::assertS3KeyLength($key);
                $seen[$key]=true;
                if ($dir) $parents[$key]=true;
                $catalog=$this->catalog($user,$o);
                if ($catalog==='conflict') throw new RuntimeException('Conflicto de catálogo.');
                $marker=hash('sha256',$id."\0".$planHash."\0".$receiptHash."\0".$key);
                $head=$this->head($key);
                if ($head===null) {
                    if ($catalog!=='missing'||isset($intent[$key])||isset($verified[$key])) throw new RuntimeException('Ausencia ambigua; requiere revisión manual.');
                    $this->resumeCopy($id,$o,$marker);
                    $head=$this->head($key);
                    if ($head===null) throw new RuntimeException('Copia no confirmada.');
                    if (($head['Metadata']['zip-recovery-proof']??null)!==$marker) throw new RuntimeException('Marca de recuperación incorrecta.');
                }
                if (!isset($intent[$key],$verified[$key])) {
                    if (($head['Metadata']['zip-recovery-proof']??null)!==$marker) throw new RuntimeException('Objeto sin evidencia de publicación verificada.');
                    $intent[$key]=true;
                    $verified[$key]=(string)$head['ETag'];
                }
                if ((int)$head['ContentLength']!==($dir?0:$o['bytes'])||!hash_equals($verified[$key],(string)$head['ETag']))
                    throw new RuntimeException('Objeto definitivo modificado.');
                if (!$dir && (!preg_match('/\A[a-f0-9]{64}\z/',$o['sha256'])||!hash_equals(base64_encode(hex2bin($o['sha256'])),(string)($head['ChecksumSHA256']??''))))
                    throw new RuntimeException('Checksum definitivo incorrecto.');
                if ($dir && (string)$head['ContentType']!=='application/x-directory') throw new RuntimeException('Marcador de carpeta inválido.');
                $catalog=$this->catalog($user,$o);
                $decision=ZipRecoveryPolicy::decide('matching',$catalog,true,true);
                if ($decision==='restore_catalog') $restore[]=$o;
                elseif ($decision!=='confirmed') throw new RuntimeException('Conflicto de catálogo.');
            }
            if (count($verified)!==count($seen)||count($intent)!==count($seen)) throw new RuntimeException('Diario no coincide con plan.');
            foreach ($restore as $o) {
                if ($this->catalog($user,$o)!=='missing') throw new RuntimeException('Catálogo cambió durante recuperación.');
                if ($o['directory']) {
                    $this->execute("INSERT INTO S3Folders (user_id_,Prefix,Nombre,ParentPrefix,Found,AccessType) VALUES (?,?,?,?,1,'normal')",[$user,$o['key'],$o['name'],$o['parent']]);
                } else {
                    $this->execute("INSERT INTO FileS3 (Nombre,Encriptado,Tamano,Metadatos,Ruta,Found,AccessType,user_id_) VALUES (?,?,?,?,?,1,'normal',?)",[$o['name'],$o['basename'],$o['bytes'],json_encode($o['metadata'],JSON_THROW_ON_ERROR),$o['parent'],$user]);
                }
            }
            foreach ($objects as $o) if ($this->catalog($user,$o)!=='matching') throw new RuntimeException('Verificación de catálogo fallida.');
            return ['confirmed'=>count($objects),'restored'=>count($restore)];
        });
    }

    private function head(string $key): ?array
    {
        try {
            return $this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$key,'ChecksumMode'=>'ENABLED'])->toArray();
        } catch (\Aws\Exception\AwsException $e) {
            if ($e->getStatusCode()===404 && in_array($e->getAwsErrorCode(),['NotFound','NoSuchKey','404'],true)) return null;
            throw $e;
        }
    }

    private function resumeCopy(string $id,array $o,string $marker): void
    {
        if (getenv('ARCADECLOUD_ZIP_RESUME_ENABLED')!=='1') throw new RuntimeException('Reanudación deshabilitada.');
        $s3=$this->app->s3();$bucket=$this->app->bucket();
        if ($o['directory']) {
            $s3->putObject(['Bucket'=>$bucket,'Key'=>$o['key'],'Body'=>'','ContentType'=>'application/x-directory','IfNoneMatch'=>'*','Metadata'=>['zip-recovery-proof'=>$marker]]);
            return;
        }
        $prefix='arcadecloud-lambda-results/zip-jobs/'.$id.'/';
        $source=$o['staging_key']??'';
        if (!is_string($source)||!str_starts_with($source,$prefix)||!preg_match('/\A(?:archive\.(?:zip|tar(?:\.gz|\.bz2|\.xz)?|7z)|[0-9]{1,3})\z/',substr($source,strlen($prefix))))
            throw new RuntimeException('Temporal no autorizado.');
        $head=$this->head($source);
        if ($head===null||$head['ETag']!==$o['etag']||(int)$head['ContentLength']!==$o['bytes'])
            throw new RuntimeException('Temporal modificado.');
        // CopyObject must support destination IfNoneMatch in the installed SDK.
        $command=$s3->getCommand('CopyObject',['Bucket'=>$bucket,'Key'=>$o['key'],'CopySource'=>rawurlencode($bucket.'/'.$source),
            'CopySourceIfMatch'=>$o['etag'],'IfNoneMatch'=>'*','ChecksumAlgorithm'=>'SHA256','MetadataDirective'=>'REPLACE','Metadata'=>['zip-recovery-proof'=>$marker],'ContentType'=>(string)($head['ContentType']??'application/octet-stream')]);
        if (!$s3->getApi()->getOperation('CopyObject')->getInput()->hasMember('IfNoneMatch'))
            throw new RuntimeException('SDK no admite copia condicional.');
        $s3->execute($command);
    }

    private function catalog(int $user,array $o): string
    {
        // Include inactive rows: never resurrect a user-deleted catalog entry.
        $folders=$this->rows('SELECT Prefix,Nombre,ParentPrefix,Found,AccessType FROM S3Folders WHERE user_id_=? AND (Prefix=? OR (ParentPrefix=? AND Nombre=?)) FOR UPDATE',[$user,$o['key'],$o['parent'],$o['name']]);
        $files=$this->rows('SELECT Encriptado,Nombre,Ruta,Tamano,Metadatos,Found,AccessType FROM FileS3 WHERE user_id_=? AND Ruta=? AND (Encriptado=? OR Nombre=?) FOR UPDATE',[$user,$o['parent'],$o['basename'],$o['name']]);
        if (!$folders&&!$files) return 'missing';
        if (count($folders)+count($files)!==1) return 'conflict';
        if ($o['directory']) {
            $r=$folders[0]??null;
            return $r && $r['Prefix']===$o['key'] && $r['Nombre']===$o['name'] && $r['ParentPrefix']===$o['parent'] && (int)$r['Found']===1 && $r['AccessType']==='normal'?'matching':'conflict';
        }
        $r=$files[0]??null;
        return $r && $r['Encriptado']===$o['basename'] && $r['Nombre']===$o['name'] && $r['Ruta']===$o['parent']
            && (int)$r['Tamano']===$o['bytes'] && (int)$r['Found']===1 && $r['AccessType']==='normal'
            && json_decode((string)$r['Metadatos'],true)===$o['metadata']?'matching':'conflict';
    }

    private function folderAccess(int $user,string $route): void
    {
        $root=$this->app->userStoragePath()->rootForUser($user);
        for ($depth=0;$route!==$root;$depth++) {
            if ($depth>=64||!str_starts_with($route,$root)) throw new RuntimeException('Jerarquía inválida.');
            $rows=$this->rows('SELECT ParentPrefix,AccessType FROM S3Folders WHERE user_id_=? AND Prefix=? AND Found=1 FOR UPDATE',[$user,$route]);
            if (count($rows)!==1||!in_array($rows[0]['AccessType'],['normal','unlocked'],true)) throw new RuntimeException('Destino no accesible.');
            $parent=(string)$rows[0]['ParentPrefix'];
            if ($parent===''||strlen($parent)>=strlen($route)||!str_starts_with($route,$parent)) throw new RuntimeException('Jerarquía inválida.');
            $route=$parent;
        }
    }

    private function rows(string $sql,array $args): array
    {
        $stmt=$this->app->db()->prepare($sql);
        if (!$stmt) throw new RuntimeException('Consulta de recuperación fallida.');
        try {if (!$stmt->execute($args)) throw new RuntimeException('Consulta fallida.');return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);}
        finally {$stmt->close();}
    }

    private function execute(string $sql,array $args): void
    {
        $stmt=$this->app->db()->prepare($sql);
        if (!$stmt) throw new RuntimeException('Registro de recuperación fallido.');
        try {if (!$stmt->execute($args)||$stmt->affected_rows!==1) throw new RuntimeException('Registro no confirmado.');}
        finally {$stmt->close();}
    }
}
