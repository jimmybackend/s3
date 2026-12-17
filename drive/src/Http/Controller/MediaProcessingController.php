<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Media\MediaProcessingJobRepository;
use ArcadeCloud\Drive\Media\MediaProcessingService;
use ArcadeCloud\Drive\Media\MediaWorkerNodeService;

final class MediaProcessingController extends AbstractJsonController
{
    public function dispatch(): never
    {
        try {
            $userId = $this->guardAuthenticated();
            $jobs = new MediaProcessingJobRepository($this->app->db());
            $node = new MediaWorkerNodeService($this->app->db());
            $service = new MediaProcessingService($this->app->fileRecordLocator(), $jobs, $node);

            if ($this->request->method() === 'POST') {
                $this->requireCsrf();

                if ($this->request->postString('node_activity') === '1') {
                    JsonResponse::send([
                        'ok' => true,
                        'idle' => $node->touchInteractiveActivity($userId),
                    ]);
                }

                if ($this->request->postString('node_shutdown_now') === '1') {
                    JsonResponse::send([
                        'ok' => true,
                        'idle' => $node->requestIdleStop($jobs),
                    ]);
                }

                $result = $service->enqueue($userId, $this->request->allPost());
                JsonResponse::send($result, 202);
            }

            $studioJobId = $this->request->queryString('studio_job');
            if ($studioJobId !== '') {
                $job = $studioJobId === 'latest' ? $jobs->latestStudioForUser($userId) : $jobs->getForUser($userId, $studioJobId);
                if ($job === null) JsonResponse::send(['ok'=>true,'job'=>null]);
                if ($job['operation'] !== 'join_video') {
                    JsonResponse::send(['ok'=>false,'error'=>'Tarea no disponible.'],404);
                }
                JsonResponse::send(['ok'=>true,'job'=>[
                    'job_id'=>$job['job_id'],'status'=>$job['status'],'progress'=>$job['progress'],
                    'outputs'=>$job['status']==='completed'?$job['outputs']:[],
                    'error'=>$job['error'],
                ]]);
            }

            $downloadJobId = $this->request->queryString('download_segment');
            if ($downloadJobId !== '') {
                $job = $jobs->getForUser($userId, $downloadJobId);
                $output = $job['outputs'][0] ?? [];
                $key = MediaProcessingJobRepository::EXPORT_PREFIX . $job['job_id'] . '.mp4';
                $expires = strtotime($job['completed_at'] . ' UTC') + MediaProcessingJobRepository::EXPORT_TTL;
                if ($job['status'] !== 'completed' || $job['operation'] !== 'trim_video'
                    || ($job['parameters']['destination'] ?? '') !== 'download'
                    || ($output['key'] ?? '') !== $key || $expires <= time()) {
                    JsonResponse::send(['ok' => false, 'error' => 'La descarga ya no está disponible.'], 404);
                }
                $name = (string)$output['name'];
                $url = $this->app->shareObjectStorage()->presignedUrl($key, '+' . min(600, $expires - time()) . ' seconds', $name);
                header('Cache-Control: no-store, private');
                header('Referrer-Policy: no-referrer');
                header('Location: ' . $url, true, 303);
                exit;
            }

            if ($this->request->queryString('idle_status') === '1') {
                // La UI también participa en la observación de inactividad. Esto
                // permite iniciar/continuar el contador aunque el nodo esté
                // encendido para una app interactiva y no tenga un job multimedia.
                $node->handleIdle($jobs);
                JsonResponse::send([
                    'ok' => true,
                    'idle' => $node->idleStatus(),
                ]);
            }

            if ($this->request->queryString('node_status') === '1') {
                $sourceBytes = max(0, (int)$this->request->queryString('source_bytes'));
                JsonResponse::send([
                    'ok' => true,
                    'node' => $node->status($sourceBytes),
                    'warning' => $jobs->latestOperationalWarning(),
                ]);
            }

            $recent = $service->recent($userId);
            $recent['node'] = $node->status();
            JsonResponse::send($recent);
        } catch (\Throwable $e) {
            $this->fail($e, 400);
        }
    }

    private function requireCsrf(): void
    {
        $expected = (string)$this->app->session()->get('upload_csrf', '');
        $sent = $this->request->serverString('HTTP_X_DRIVE_CSRF');
        if ($expected === '' || $sent === '' || !hash_equals($expected, $sent)) {
            JsonResponse::send(['ok' => false, 'error' => 'Token CSRF inválido. Recarga el Drive.'], 403);
        }
    }
}
