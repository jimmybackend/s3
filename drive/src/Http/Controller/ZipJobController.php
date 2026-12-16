<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Application\BackgroundWorkerLauncher;
use ArcadeCloud\Drive\Application\NativeDrivePolicy;
use ArcadeCloud\Drive\Application\ZipJobRequest;
use ArcadeCloud\Drive\Application\ArchiveFormat;
use ArcadeCloud\Drive\Application\ZipJobStore;
use ArcadeCloud\Drive\Application\ZipTaskPresenter;
use ArcadeCloud\Drive\Http\JsonResponse;
use RuntimeException;

final class ZipJobController extends AbstractJsonController
{
    public function dispatch(): never
    {
        $userId=$this->guardAuthenticated();
        $enabled=getenv('ARCADECLOUD_ZIP_TASKS_ENABLED')==='1';
        $ready=$enabled && ZipTaskPresenter::workerEnabled();
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        if ($this->request->method()==='GET') {
            if (!$enabled) JsonResponse::send(['ok'=>true,'enabled'=>false,'ready'=>false,'tasks'=>[]]);
            try {
                $store=new ZipJobStore($this->app->db());
                $tasks=array_map(static fn(array $row): array=>ZipTaskPresenter::present($row,$ready),$store->recentForUser($userId));
                JsonResponse::send(['ok'=>true,'enabled'=>true,'ready'=>$ready,'tasks'=>$tasks]);
            } catch (\Throwable) {
                JsonResponse::error('Historial ZIP no disponible.',503);
            }
        }
        $this->requirePost();
        $this->requireDriveCsrf();
        if (!$ready) JsonResponse::error('Procesamiento ZIP deshabilitado.',503);
        try {
            $operation=$this->request->postString('operation');
            $requestId=$this->request->postString('request_id');
            $raw=$this->request->postRawString('payload');
            if (strlen($raw)>262144) throw new RuntimeException('Solicitud demasiado grande.');
            $input=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            if (!is_array($input)) throw new RuntimeException('Solicitud inválida.');
            $payload=ZipJobRequest::normalize($operation,$input);
            // Validate ownership here and repeat in the worker before cloud actions.
            $paths=$this->app->userStoragePath();
            $payload['destination']=$this->app->uploadDestinationService()->resolve($userId,NativeDrivePolicy::route($paths,$userId,$payload['destination']));
            if ($operation==='extract') {
                $row=$this->app->fileRecordLocator()->requireReadableByKey($userId,$payload['source_key']);
                if (!ArchiveFormat::recognized((string)$row['Nombre'])) throw new RuntimeException('Origen no ZIP.');
            } else {
                foreach ($payload['selection'] as $item) {
                    if ($item['kind']==='file') $this->app->fileRecordLocator()->requireReadableByKey($userId,$item['key']);
                    else $this->app->uploadDestinationService()->resolve($userId,NativeDrivePolicy::route($paths,$userId,$item['route']));
                }
            }
            $store=new ZipJobStore($this->app->db());
            $job=$store->create($userId,$requestId,$operation,$payload);
            $launch=false;
            // Atomic claim in worker prevents duplicate processing if concurrent starts occur.
            if ($job['Status']==='queued') {
                try {
                    (new BackgroundWorkerLauncher(dirname(__DIR__,3)))->launchZip($job['JobId']);
                    $launch=true;
                } catch (\Throwable) {}
            }
            JsonResponse::send(['ok'=>true,'task'=>ZipTaskPresenter::present($job,$ready),'launch_requested'=>$launch]);
        } catch (\Throwable) {
            JsonResponse::error('No se confirmó la solicitud ZIP. Reintenta con el mismo identificador.',400);
        }
    }
}
