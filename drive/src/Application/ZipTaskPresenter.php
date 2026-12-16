<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

/** Public DTO for the existing task center. Never exposes internal plans or keys. */
final class ZipTaskPresenter
{
    public static function workerEnabled(): bool
    {
        return getenv('ARCADECLOUD_ZIP_WORKER_ENABLED')==='1'
            && getenv('ARCADECLOUD_ZIP_PUBLISH_ENABLED')==='1'
            && getenv('ARCADECLOUD_ZIP_SAME_BUCKET_VERIFIED')==='1';
    }

    public static function present(array $job,bool $enabled): array
    {
        $raw=(string)$job['Status'];
        $status=match($raw) {
            'planning','staging','publishing','verifying'=>'running',
            'cancel_requested'=>'stopping',
            'queued','completed','failed','cancelled','recovery_required'=>$raw,
            default=>'recovery_required'
        };
        $detail=match($raw) {
            'queued'=>'Trabajo registrado, pendiente de worker.',
            'planning'=>'Validando permisos y selección.',
            'staging'=>'Procesamiento Lambda; avance interno no disponible.',
            'publishing'=>'Publicando y verificando objetos S3.',
            'verifying'=>'Catálogo confirmado; finalizando tarea.',
            'cancel_requested'=>'Detención solicitada. Lambda puede continuar hasta terminar.',
            'completed'=>'Objetos y catálogo confirmados.',
            'cancelled'=>'Cancelada antes de publicar.',
            'failed'=>'Trabajo interrumpido antes de iniciar procesamiento externo.',
            default=>'Requiere reconciliación S3/MariaDB. No reintentar automáticamente.'
        };
        if (in_array($raw,['failed','recovery_required'],true)) {
            $failure=json_decode((string)($job['FailureJson']??''),true);
            if (is_array($failure)) {
                $parts=[];
                foreach (['phase','type','file','line','aws_code','http_status','aws_request_id'] as $field) {
                    $value=$failure[$field]??null;
                    if (is_scalar($value)) $parts[]=$field.': '.substr((string)$value,0,180);
                }
                if ($parts) $detail.=' | '.implode(' · ',$parts);
            }
        }
        $total=max(0,(int)($job['TotalItems']??0));
        $verified=max(0,min($total,(int)($job['VerifiedItems']??0)));
        $progress=$status==='completed'?100:($total>0?min(99,(int)floor($verified*100/$total)):null);
        $actions=[];
        if (in_array($raw,['queued','planning','staging'],true) && (int)($job['WriteStarted']??0)===0)
            $actions[]=self::action('cancel','Cancelar','danger',true);
        if ($enabled && $raw==='queued') $actions[]=self::action('start','Iniciar ahora','primary',false);
        if ($enabled && (int)($job['CanRetry']??0)===1 && $raw==='failed') $actions[]=self::action('retry','Reintentar','primary',false);
        if (in_array($raw,['completed','failed','cancelled'],true)) $actions[]=self::action('dismiss','Eliminar de Tareas','muted',true);
        $title=$job['Operation']==='compress'?'Comprimir archivo':'Descomprimir archivo';
        $id='zip:'.$job['JobId'];
        return ['id'=>$id,'control_id'=>$id,'kind'=>'zip','category'=>'Archive Manager','title'=>$title,
            'service'=>'AWS Lambda / S3','provider'=>'ArcadeCloud','status'=>$status,'progress'=>$progress,
            'progress_mode'=>$progress===null?'indeterminate':'determinate','detail'=>$detail,
            'created_at'=>(string)$job['CreatedAt'],'updated_at'=>(string)$job['UpdatedAt'],'completed_at'=>(string)($job['CompletedAt']??''),
            'estimated_cost'=>null,'currency'=>'USD','pricing_state'=>'unpriced','actions'=>$actions,
            'metadata'=>['items'=>$total,'processed_items'=>$verified,'phase'=>$raw,'recovery_required'=>$status==='recovery_required']];
    }

    private static function action(string $id,string $label,string $tone,bool $confirm): array
    {
        return compact('id','label','tone','confirm');
    }
}
