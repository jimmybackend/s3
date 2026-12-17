<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Application\BackgroundWorkerLauncher;
use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\RecycleBin\RecycleBinException;
use ArcadeCloud\Drive\RecycleBin\RecycleBinService;

final class RecycleBinController extends AbstractJsonController
{
    public function handle(): never
    {
        $owner = $this->guardAuthenticated();
        if (!RecycleBinService::enabled()) JsonResponse::error('Papelera desactivada.', 404);

        try {
            if ($this->request->method() === 'GET') {
                $this->app->session()->closeWrite();
                $service = $this->app->recycleBin();
                $id = $this->request->queryString('id');
                if ($this->request->hasQuery('destinations')) {
                    JsonResponse::ok(['data' => $service->destinations($owner, $this->request->queryString('parent'),
                        (int)$this->request->queryString('page', '1'))]);
                }
                if ($this->request->hasQuery('selection')) {
                    JsonResponse::ok(['data' => $service->selectionItems($owner, $this->id($id),
                        (int)$this->request->queryString('page', '1'))]);
                }
                $result = $id !== '' ? $service->status($owner, $this->id($id)) : $service->listing(
                    $owner, $this->request->queryString('q'), $this->request->queryString('kind'),
                    $this->request->queryString('period'), $this->request->queryString('sort'),
                    (int)$this->request->queryString('page', '1')
                );
                JsonResponse::ok(['data' => $result]);
            }

            $this->requirePost();
            $this->requireDriveCsrf();
            $this->app->storageUsageService()->invalidate($owner);
            $this->app->session()->closeWrite();
            $service = $this->app->recycleBin();
            $action = $this->request->postString('action');
            if ($action === 'restore_many') {
                $this->restoreMany($service, $owner);
            }
            $id = $this->id($this->request->postString('id'));
            $result = match ($action) {
                'restore' => $service->beginRestore($owner, $id, $this->request->postString('name'),
                    $this->request->postString('keep_both') === '1', $this->request->postString('destination'),
                    $this->request->postString('rebuild') === '1', $this->request->postInt('item')),
                'resume' => $service->status($owner, $id),
                default => throw new RecycleBinException('Acción inválida.'),
            };
            if (in_array($result['state'], ['deleting','restoring'], true)) {
                (new BackgroundWorkerLauncher(dirname(__DIR__, 3)))->launchRecycleBin($owner, $id);
            }
            JsonResponse::ok(['data' => $result], 202);
        } catch (RecycleBinException $error) {
            $this->fail($error, 409);
        } catch (\Throwable $error) {
            $this->fail($error);
        }
    }

    private function restoreMany(RecycleBinService $service, int $owner): never
    {
        $ids = array_values($this->request->postJsonArray('ids'));
        if ($ids === [] || count($ids) > 25) throw new RecycleBinException('Selecciona entre 1 y 25 operaciones.');
        $ids = array_unique(array_map(function ($id): string {
            if (!is_string($id)) throw new RecycleBinException('Identificador inválido.');
            return $this->id($id);
        }, $ids));

        $results = [];
        foreach ($ids as $id) {
            try {
                $results[$id] = $service->beginRestore($owner, $id);
            } catch (RecycleBinException $error) {
                $results[$id] = ['error' => $error->getMessage()];
            }
        }

        $worker = new BackgroundWorkerLauncher(dirname(__DIR__, 3));
        foreach ($results as $id => &$result) {
            if (($result['state'] ?? '') !== 'restoring') continue;
            try {
                $worker->launchRecycleBin($owner, $id);
            } catch (\Throwable $error) {
                error_log('[RecycleBin] ' . $error->getMessage());
                $result['error'] = 'La restauración se guardó. Usa Reanudar para iniciar el trabajo.';
            }
        }
        unset($result);
        JsonResponse::ok(['data' => $results], 202);
    }

    private function id(string $id): string
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $id)) throw new RecycleBinException('Identificador inválido.');
        return $id;
    }
}
