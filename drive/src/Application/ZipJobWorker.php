<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use RuntimeException;

/** CLI orchestration. No automatic replay after stage_intent. */
final class ZipJobWorker
{
    public function __construct(private DriveApplication $app,private ZipJobStore $store) {}

    public function run(string $id): void
    {
        if (getenv('ARCADECLOUD_ZIP_WORKER_ENABLED')!=='1' || getenv('ARCADECLOUD_ZIP_PUBLISH_ENABLED')!=='1'
            || getenv('ARCADECLOUD_ZIP_SAME_BUCKET_VERIFIED')!=='1') throw new RuntimeException('Worker ZIP deshabilitado.');
        $token=bin2hex(random_bytes(16));
        if (!$this->store->claim($id,$token)) return;
        $phase='load_job';
        try {
            $job=$this->store->ownedWorker($id,$token);
            $user=(int)$job['user_id_'];
            $payload=json_decode($job['PayloadJson'],true,64,JSON_THROW_ON_ERROR);
            if (!is_array($payload)) throw new RuntimeException('Solicitud inválida.');
            $phase='lambda_capabilities';
            $lambda=new ZipWorkerLambda();
            $cap=$lambda->call('capabilities');
            $operation=$job['Operation'];
            if (($cap['protocol']??null)!==2 || ($cap['permanent_writes']??null)!==false
                || ($cap[$operation==='compress'?'compression_staging_enabled':'staging_enabled']??null)!==true
                || !in_array($operation==='compress'?'stage_compress':'stage_extract',$cap['actions']??[],true))
                throw new RuntimeException('Contrato Lambda incompatible.');
            $phase='authorize_destination';
            $destination=$payload['destination']??'';
            if (!is_string($destination) || $destination==='') throw new RuntimeException('Destino requerido.');
            $destination=$this->app->uploadDestinationService()->resolve($user,NativeDrivePolicy::route($this->app->userStoragePath(),$user,$destination));
            $this->folderAccess($user,$destination);
            if ($operation==='compress') {
                $format=ArchiveFormat::output($payload['name']);
                ArchiveFormat::requireCapability($cap,'compress',$format);
                $phase='plan_compress';
                $plan=(new ZipCompressionPlan($this->app))->build($user,$payload['selection'],$destination,$payload['name']);
                $this->store->stageIntent($id,$token,$plan);
                $phase='stage_compress';
                $receipt=$lambda->call('stage_compress',['job_id'=>$id,'entries'=>$plan['entries']]+($format==='zip'?[]:['format'=>$format]));
                $phase='validate_compression_receipt';
                ZipCompressionReceipt::validate($id,$plan,$receipt);
                $objects=[['parent'=>$plan['destination'],'name'=>$plan['name']]];
            } elseif ($operation==='extract') {
                $phase='authorize_source';
                $row=$this->app->fileRecordLocator()->requireReadableByKey($user,$payload['source_key']);
                $format=ArchiveFormat::detect((string)$row['Nombre']);
                ArchiveFormat::requireCapability($cap,'extract',$format);
                $this->folderAccess($user,(string)$row['Ruta']);
                $key=(string)$row['_key'];
                $selection=$payload['entries']??null;
                if ($selection!==null && (!is_array($selection)||!array_is_list($selection)||count($selection)>200)) throw new RuntimeException('Selección inválida.');
                $phase='plan_extract';
                $pre=$lambda->call('plan_extract',['key'=>$key,'selection'=>$selection]+($format==='zip'?[]:['format'=>$format]));
                $etag=$pre['source_etag']??null;
                if (!is_string($etag)||$etag==='') throw new RuntimeException('Falta ETag.');
                $this->store->stageIntent($id,$token,['source_key'=>$key,'destination'=>$destination,'source_etag'=>$etag,'selection'=>$selection,'format'=>$format]);
                $phase='stage_extract';
                $receipt=$lambda->call('stage_extract',['job_id'=>$id,'key'=>$key,'source_etag'=>$etag,'selection'=>$selection]+($format==='zip'?[]:['format'=>$format]));
                $phase='validate_extraction_receipt';
                if (($pre['format']??'zip')!==$format || ($receipt['format']??'zip')!==$format) throw new RuntimeException('Formato de extracción incompatible.');
                $plan=(new ZipExtractionPublisher($this->app))->prepare($user,$key,$destination,$id,$etag,$receipt)+['format'=>$format];
                $objects=$plan['objects'];
            } else throw new RuntimeException('Operación inválida.');
            $this->folderAccess($user,$destination);
            $scopes=[hash('sha256',$user."\0".$destination)];
            $phase='reserve_destination';
            $this->store->beginPublication($id,$token,$plan,$receipt,$scopes,count($objects));
            $phase='publish';
            $journal=function(string $event,array $data) use ($id,$token,&$phase): void {
                $phase='publish_'.$event;
                $this->store->journal($id,$token,$event,$data);
            };
            if ($operation==='compress') {
                (new ZipCompressionPublisher($this->app))->publish($user,$id,$plan,$receipt,$journal);
            } else {
                $this->folderAccess($user,(string)$row['Ruta']);
                (new ZipExtractionPublisher($this->app))->publish($user,$plan,$journal);
            }
            $phase='finalize';
            $this->store->finish($id,$token);
        } catch (\Throwable $e) {
            $diagnostic=['phase'=>$phase,'type'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()];
            if ($e instanceof \Aws\Exception\AwsException) {
                $diagnostic['aws_code']=preg_replace('/[^a-zA-Z0-9_.-]/','',(string)$e->getAwsErrorCode());
                $diagnostic['http_status']=$e->getStatusCode();
                $diagnostic['aws_request_id']=preg_replace('/[^a-zA-Z0-9_+=\\/-]/','',(string)$e->getAwsRequestId());
            }
            error_log('[ZIP '.$id.'] '.json_encode($diagnostic,JSON_INVALID_UTF8_SUBSTITUTE));
            try {$this->store->recordFailure($id,$token,$diagnostic);} catch (\Throwable) {}
            try {$this->store->stop($id,$token);} catch (\Throwable) {}
            // Never emit keys, payloads or remote exception text.
            throw new RuntimeException('Trabajo ZIP interrumpido; consultar estado persistente.');
        }
    }

    private function folderAccess(int $user,string $route): void
    {
        $root=$this->app->userStoragePath()->rootForUser($user);
        for ($depth=0;$route!==$root;$depth++) {
            if ($depth>=64||!str_starts_with($route,$root)) throw new RuntimeException('Ruta inválida.');
            $stmt=$this->app->db()->prepare('SELECT ParentPrefix,AccessType FROM S3Folders WHERE user_id_=? AND Prefix=? AND Found=1');
            if (!$stmt) throw new RuntimeException('Consulta fallida.');
            try {
                $stmt->bind_param('is',$user,$route);
                if (!$stmt->execute()) throw new RuntimeException('Consulta fallida.');
                $result=$stmt->get_result();$row=$result->fetch_assoc();
                if (!$row||$result->num_rows!==1||!in_array($row['AccessType'],['normal','unlocked'],true)) throw new RuntimeException('Carpeta no accesible.');
            } finally {$stmt->close();}
            $parent=(string)$row['ParentPrefix'];
            if ($parent===''||strlen($parent)>=strlen($route)||!str_starts_with($route,$parent)) throw new RuntimeException('Jerarquía inválida.');
            $route=$parent;
        }
    }
}
