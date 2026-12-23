<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Activity\ActivityCostRecorder;
use ArcadeCloud\Drive\Application\BackgroundWorkerLauncher;
use ArcadeCloud\Drive\Application\ZipJobStore;
use ArcadeCloud\Drive\Application\ZipTaskPresenter;
use ArcadeCloud\Drive\Aws\FolderTextractJobStore;
use ArcadeCloud\Drive\Admin\ServerMaintenanceJobStore;
use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Media\MediaProcessingJobRepository;
use ArcadeCloud\Drive\Sync\SyncJobStore;
use ArcadeCloud\Drive\Upload\AdminMultipartUploadService;
use ArcadeCloud\Drive\Upload\UploadTaskStore;
use ArcadeCloud\Drive\Upload\UploadTaskReconciler;
use RuntimeException;

/**
 * Centro unificado de trabajos de larga duración del Drive.
 *
 * La interfaz es neutral respecto del proveedor y las acciones se ejecutan
 * contra las fuentes persistentes reales: SyncJobStore, MoveJobStore y
 * DriveActivityEvents. Así el estado y los controles sobreviven a cambios de
 * página, cierres del navegador y nuevas sesiones.
 */
final class BackgroundTaskController extends AbstractJsonController
{
    private const TRANSCRIBE_SCAN_LIMIT = 2000;

    public function dispatch(): never
    {
        if ($this->request->method() === 'POST') {
            $this->action();
        }
        $this->index();
    }

    public function index(): never
    {
        try {
            $userId = $this->guardAuthenticated();
            $costs = $this->costsByCorrelation($userId);
            $tasks = [];
            $sourceErrors = [];

            try {
                $tasks = array_merge($tasks, $this->activityTasks($userId, $costs));
            } catch (\Throwable $e) {
                $sourceErrors['activity'] = $e->getMessage();
            }

            try {
                $tasks = array_merge($tasks, $this->uploadTasks($userId));
            } catch (\Throwable $e) {
                $sourceErrors['upload'] = $e->getMessage();
            }

            try {
                $tasks = array_merge($tasks, $this->syncTasks($userId));
            } catch (\Throwable $e) {
                $sourceErrors['sync'] = $e->getMessage();
            }

            try {
                $tasks = array_merge($tasks, $this->moveTasks($userId, $costs));
            } catch (\Throwable $e) {
                $sourceErrors['move'] = $e->getMessage();
            }

            try {
                $tasks = array_merge($tasks, $this->mediaTasks($userId));
            } catch (\Throwable $e) {
                $sourceErrors['media'] = $e->getMessage();
            }

            try {
                $tasks = array_merge($tasks, $this->folderTextractTasks($userId));
            } catch (\Throwable $e) {
                $sourceErrors['folder_textract'] = $e->getMessage();
            }

            try {
                $tasks = array_merge($tasks, $this->maintenanceTasks($userId));
            } catch (\Throwable $e) {
                $sourceErrors['maintenance'] = $e->getMessage();
            }

            if (getenv('ARCADECLOUD_ZIP_TASKS_ENABLED') === '1') {
                try {
                    $store = new ZipJobStore($this->app->db());
                    $tasks = array_merge($tasks, array_map(
                        static fn(array $job): array => ZipTaskPresenter::present($job, ZipTaskPresenter::workerEnabled()),
                        $store->recentForUser($userId)
                    ));
                } catch (\Throwable $e) {
                    $sourceErrors['zip'] = 'No se pudo consultar el historial ZIP.';
                }
            }

            $tasks = array_values(array_filter($tasks, fn(array $task): bool => $this->shouldExpose($task)));
            $tasks = array_map(static fn(array $task): array => $task + ['record' => ['type' => 'database']], $tasks);
            usort($tasks, function (array $a, array $b): int {
                $rankA = $this->statusRank((string)($a['status'] ?? 'pending'));
                $rankB = $this->statusRank((string)($b['status'] ?? 'pending'));
                if ($rankA !== $rankB) return $rankA <=> $rankB;
                return strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? ''));
            });

            $summary = [
                'active' => 0,
                'queued' => 0,
                'running' => 0,
                'stopping' => 0,
                'failed' => 0,
                'completed_recent' => 0,
                'cancelled_recent' => 0,
            ];

            foreach ($tasks as $task) {
                $status = (string)($task['status'] ?? 'pending');
                if (in_array($status, ['queued', 'running', 'pending', 'stopping'], true)) {
                    $summary['active']++;
                }
                if ($status === 'queued' || $status === 'pending') $summary['queued']++;
                if ($status === 'running') $summary['running']++;
                if ($status === 'stopping') $summary['stopping']++;
                if (in_array($status, ['failed','recovery_required'], true)) $summary['failed']++;
                if ($status === 'completed') $summary['completed_recent']++;
                if ($status === 'cancelled') $summary['cancelled_recent']++;
            }

            JsonResponse::send([
                'ok' => true,
                'summary' => $summary,
                'tasks' => array_slice($tasks, 0, 250),
                'source_errors' => $sourceErrors,
                'generated_at' => gmdate('c'),
            ]);
        } catch (\Throwable $e) {
            JsonResponse::send(['ok' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function action(): never
    {
        try {
            $this->requirePost();
            $userId = $this->guardAuthenticated();
            $this->requireDriveCsrf();
            $controlId = $this->requireNonEmpty(
                $this->request->postString('task_id'),
                'Falta el identificador de la tarea.'
            );
            $action = strtolower($this->requireNonEmpty(
                $this->request->postString('task_action'),
                'Falta la acción de la tarea.'
            ));

            if (str_starts_with($controlId, 'sync:')) {
                $message = $this->handleSyncAction($userId, substr($controlId, 5), $action);
            } elseif (str_starts_with($controlId, 'move:')) {
                $message = $this->handleMoveAction($userId, substr($controlId, 5), $action);
            } elseif (str_starts_with($controlId, 'upload-task:')) {
                $message = $this->handleUploadAction($userId, substr($controlId, 12), $action);
            } elseif (str_starts_with($controlId, 'media:')) {
                $message = $this->handleMediaAction($userId, substr($controlId, 6), $action);
            } elseif (str_starts_with($controlId, 'activity:')) {
                $message = $this->handleActivityAction($userId, (int)substr($controlId, 9), $action);
            } elseif (str_starts_with($controlId, 'folder-textract:')) {
                $message = $this->handleFolderTextractAction($userId, substr($controlId, 16), $action);
            } elseif (str_starts_with($controlId, 'zip:')) {
                $message = $this->handleZipAction($userId, substr($controlId, 4), $action);
            } elseif (str_starts_with($controlId, 'maintenance:')) {
                $message = $this->handleMaintenanceAction($userId, substr($controlId, 12), $action);
            } else {
                throw new RuntimeException('Tipo de tarea no reconocido.');
            }

            JsonResponse::send([
                'ok' => true,
                'message' => $message,
            ]);
        } catch (\Throwable $e) {
            JsonResponse::send(['ok' => false, 'error' => $e->getMessage()], 400);
        }
    }

    private function handleZipAction(int $userId, string $id, string $action): string
    {
        if (getenv('ARCADECLOUD_ZIP_TASKS_ENABLED') !== '1') throw new RuntimeException('Tareas ZIP deshabilitadas.');
        $store = new ZipJobStore($this->app->db());
        $job = $store->getForUser($userId, $id);
        if ($action === 'cancel') {
            $store->cancel($userId, $id);
            return 'Cancelación ZIP registrada; no se interrumpe una publicación activa.';
        }
        if ($action === 'dismiss' || $action === 'delete') {
            $store->dismiss($userId, $id);
            return 'Tarea ocultada; se conserva el historial persistente y los archivos.';
        }
        if (!ZipTaskPresenter::workerEnabled()) throw new RuntimeException('Worker ZIP deshabilitado.');
        if ($action === 'retry') {
            $store->retry($userId, $id);
        } elseif ($action !== 'start' || $job['Status'] !== 'queued') {
            throw new RuntimeException('Acción ZIP no permitida.');
        }
        try {
            $this->workerLauncher()->launchZip($id);
        } catch (\Throwable $e) {
            return 'Solicitud en cola; no se confirmó el arranque del worker.';
        }
        return 'Arranque solicitado. Consulta el estado de la tarea.';
    }

    private function uploadTasks(int $userId): array
    {
        $tasks = [];
        $store = $this->app->uploadTaskStore();
        foreach ($store->recentForUser($userId, 80) as $job) {
            $id = trim((string)($job['id'] ?? ''));
            if ($id === '') continue;

            $status = strtolower((string)($job['status'] ?? 'pending'));
            if (!in_array($status, ['queued','pending','running','completed','failed','cancelled'], true)) {
                $status = 'pending';
            }

            $progress = array_key_exists('progress', $job) && $job['progress'] !== null
                ? max(0, min(100, (int)$job['progress']))
                : null;
            $actions = [];
            $publicUpload = AdminMultipartUploadService::isPublicUpload($job);
            $directUpload = ($job['upload_mode'] ?? '') === 'local_put';
            $suspectedAbandoned = ($directUpload || $publicUpload) && UploadTaskStore::isPossiblyAbandoned($job);
            if ($directUpload && ($suspectedAbandoned || in_array($status, ['completed', 'failed', 'cancelled'], true))) {
                $actions[] = $this->uiAction('verify_upload', 'Verificar archivo', 'muted', false);
            }
            if ($publicUpload && in_array($status, ['queued', 'pending', 'running', 'failed'], true)) {
                $actions[] = $this->uiAction('cancel', $status === 'failed' ? 'Cancelar transferencia pendiente' : 'Cancelar subida', 'danger', true);
            }
            $blocked = UploadTaskStore::canRemoveBlocked($job);
            if ($blocked) {
                $actions[] = $this->uiAction('remove_blocked', 'Eliminar registro bloqueado', 'danger', true);
            }
            if ($status === 'failed' && in_array((string)($job['upload_mode'] ?? ''), ['chunked', 'local_put'], true)) {
                // La recuperación de subidas locales depende del archivo disponible en el navegador.
                $actions[] = $this->uiAction('retry_upload', 'Volver a poner en cola', 'primary', false);
            }
            if (in_array($status, ['completed','failed','cancelled'], true)
                && !($publicUpload && $status === 'failed')) {
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            }

            $tasks[] = [
                'id' => $id,
                'control_id' => 'upload-task:' . $id,
                'kind' => 'upload',
                'record' => $this->jsonRecord($store->recordPath($id), $directUpload ? 'transfer_status' : 'upload_status'),
                'stale' => $suspectedAbandoned,
                'category' => 'Subida',
                'service' => (string)($job['service'] ?? 'Amazon S3'),
                'provider' => (string)($job['provider'] ?? 'ArcadeCloud'),
                'title' => (string)($job['title'] ?? 'Archivo'),
                'status' => $blocked ? 'recovery_required' : $status,
                'progress' => $progress,
                'progress_mode' => $progress === null && in_array($status, ['queued','pending','running'], true)
                    ? 'indeterminate'
                    : 'determinate',
                'detail' => ($suspectedAbandoned ? 'Sin actualización durante al menos 15 minutos. La transferencia podría haberse interrumpido. ' : '')
                    . (string)($job['detail'] ?? ''),
                'created_at' => (string)($job['created_at'] ?? ''),
                'updated_at' => (string)($job['updated_at'] ?? $job['created_at'] ?? ''),
                'completed_at' => (string)($job['completed_at'] ?? ''),
                'estimated_cost' => null,
                'currency' => 'USD',
                'pricing_state' => 'unpriced',
                'actions' => $actions,
                'metadata' => [
                    'source' => (string)($job['source'] ?? ''),
                    'upload_mode' => (string)($job['upload_mode'] ?? ''),
                    'destination' => (string)($job['destination'] ?? ''),
                    'bytes_total' => max(0, (int)($job['bytes_total'] ?? 0)),
                    'bytes_uploaded' => max(0, (int)($job['bytes_uploaded'] ?? 0)),
                    'speed_bps' => max(0, (int)($job['speed_bps'] ?? 0)),
                    'eta_seconds' => max(0, (int)($job['eta_seconds'] ?? 0)),
                    'parts_total' => max(0, (int)($job['parts_total'] ?? 0)),
                    'part_number' => max(0, (int)($job['part_number'] ?? 0)),
                ],
            ];
        }
        return $tasks;
    }

    private function handleUploadAction(int $userId, string $id, string $action): string
    {
        if ($action === 'verify_upload') {
            $this->app->session()->closeWrite();
            return (new UploadTaskReconciler(
                $this->app->uploadTaskStore(), $this->app->db(), $this->app->s3(), $this->app->bucket()
            ))->verifyForUser($userId, $id);
        }
        if ($action === 'cancel') {
            return $this->app->adminMultipartUploadService()->cancelForUser($userId, $id);
        }
        if ($action === 'remove_blocked') {
            $this->app->uploadTaskStore()->removeBlockedForUser($userId, $id);
            return 'Registro de subida bloqueada eliminado del servidor.';
        }
        if (!in_array($action, ['delete', 'dismiss'], true)) {
            throw new RuntimeException('Acción de subida no permitida.');
        }
        $this->app->uploadTaskStore()->deleteForUser($userId, $id);
        return 'Tarea de subida eliminada de Tareas.';
    }

    private function folderTextractTasks(int $userId): array
    {
        $tasks = [];
        $store = new FolderTextractJobStore();
        foreach ($store->recentForUser($userId, 40) as $job) {
            $raw = strtolower((string)($job['status'] ?? 'queued'));
            $status = match ($raw) {
                'running' => 'running',
                'completed' => 'completed',
                'failed' => 'failed',
                'cancelled' => 'cancelled',
                default => 'queued',
            };
            $id = (string)($job['id'] ?? '');
            $total = max(0, (int)($job['total'] ?? 0));
            $processed = max(0, (int)($job['processed'] ?? 0));
            $progress = $status === 'completed'
                ? 100
                : ($total > 0 ? max(0, min(99, (int)floor(($processed / $total) * 100))) : null);
            $actions = [];
            if ($status === 'queued') $actions[] = $this->uiAction('cancel', 'Cancelar', 'danger', true);
            if (in_array($status, ['completed','failed','cancelled'], true)) {
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            }
            $name = trim((string)($job['name'] ?? ''));
            if ($name === '') $name = 'Carpeta de documentos';

            $tasks[] = [
                'id' => 'folder-textract:' . $id,
                'control_id' => 'folder-textract:' . $id,
                'kind' => 'folder-textract',
                'record' => $this->jsonRecord($store->recordPath($id)),
                'category' => 'Extracción de texto',
                'service' => 'Amazon Textract',
                'provider' => 'Amazon',
                'title' => 'Extraer texto · ' . $name,
                'status' => $status,
                'progress' => $progress,
                'progress_mode' => $progress === null && in_array($status, ['queued','running'], true) ? 'indeterminate' : 'determinate',
                'detail' => (string)($job['message'] ?? ''),
                'created_at' => (string)($job['started_at'] ?: $job['created_at'] ?? ''),
                'updated_at' => (string)($job['updated_at'] ?? ''),
                'completed_at' => (string)($job['completed_at'] ?? ''),
                'estimated_cost' => $job['estimated_cost'] ?? null,
                'currency' => (string)($job['currency'] ?? 'USD'),
                'pricing_state' => $status === 'completed' ? 'complete' : 'pending',
                'actions' => $actions,
                'metadata' => [
                    'items' => $total,
                    'processed_items' => $processed,
                    'current_file' => (string)($job['current_file'] ?? ''),
                    'output_name' => (string)($job['output_name'] ?? ''),
                    'output_route' => (string)($job['output_route'] ?? ''),
                ],
            ];
        }
        return $tasks;
    }

    private function handleFolderTextractAction(int $userId, string $jobId, string $action): string
    {
        $store = new FolderTextractJobStore();
        if ($action === 'cancel') {
            $store->cancelForUser($userId, $jobId);
            return 'Extracción cancelada.';
        }
        if ($action === 'delete' || $action === 'dismiss') {
            $store->deleteForUser($userId, $jobId);
            return 'Tarea de extracción eliminada.';
        }
        throw new RuntimeException('Acción de extracción no permitida.');
    }

    private function maintenanceTasks(int $userId): array
    {
        $tasks = [];
        $store = new ServerMaintenanceJobStore();
        foreach ($store->recentForUser($userId, 20) as $job) {
            $raw = strtolower((string)($job['status'] ?? 'queued'));
            $status = match ($raw) {
                'waiting' => 'queued',
                'running' => 'running',
                'completed' => 'completed',
                'failed' => 'failed',
                'cancelled' => 'cancelled',
                default => 'queued',
            };
            $id = (string)($job['id'] ?? '');
            $actions = [];
            if (in_array($raw, ['queued','waiting'], true)) {
                $actions[] = $this->uiAction('cancel', 'Cancelar', 'danger', true);
            }
            if (in_array($raw, ['completed','failed','cancelled'], true)) {
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            }

            $tasks[] = [
                'id' => 'maintenance:' . $id,
                'control_id' => 'maintenance:' . $id,
                'kind' => 'maintenance',
                'record' => $this->jsonRecord($store->recordPath($id)),
                'category' => 'Mantenimiento del servidor',
                'service' => 'ArcadeCloud OS',
                'provider' => 'EC2 local',
                'title' => (string)($job['action'] ?? '') === 'disk-clean'
                    ? 'Liberar espacio de disco'
                    : 'Liberar cachés de memoria',
                'status' => $status,
                'progress' => $status === 'completed' ? 100 : null,
                'progress_mode' => in_array($status, ['queued','running'], true) ? 'indeterminate' : 'determinate',
                'detail' => (string)($job['message'] ?? ''),
                'created_at' => (string)($job['created_at'] ?? ''),
                'updated_at' => (string)($job['updated_at'] ?? ''),
                'estimated_cost' => null,
                'currency' => 'USD',
                'pricing_state' => 'unpriced',
                'actions' => $actions,
                'metadata' => [
                    'action' => (string)($job['action'] ?? ''),
                ],
            ];
        }
        return $tasks;
    }

    private function handleMaintenanceAction(int $userId, string $jobId, string $action): string
    {
        $store = new ServerMaintenanceJobStore();
        if ($action === 'cancel') {
            $store->cancelForUser($userId, $jobId);
            return 'Mantenimiento cancelado.';
        }
        if ($action === 'delete' || $action === 'dismiss') {
            $store->deleteForUser($userId, $jobId);
            return 'Tarea de mantenimiento eliminada.';
        }
        throw new RuntimeException('Acción de mantenimiento no permitida.');
    }

    private function activityTasks(int $userId, array $costs): array
    {
        $stmt = $this->app->db()->prepare(
            "SELECT e.id_, e.Action, e.Service, e.FileId, e.CorrelationId,
                    e.EstimatedCost, e.Currency, e.PricingState, e.Status,
                    e.MetadataJson, e.CreatedAt, f.Nombre AS file_name
             FROM DriveActivityEvents e
             LEFT JOIN FileS3 f
               ON f.id_ = e.FileId AND f.user_id_ = e.user_id_
             WHERE e.user_id_ = ?
               AND e.CreatedAt >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)
               AND (
                    (e.Action = 'polly' AND e.Service = 'Polly' AND e.CorrelationId LIKE 'polly:%')
                 OR (e.Action = 'transcribe' AND e.Service = 'Transcribe' AND e.CorrelationId LIKE 'transcribe:%')
               )
             ORDER BY e.CreatedAt DESC, e.id_ DESC
             LIMIT 100"
        );
        if (!$stmt || !$stmt->execute([$userId])) {
            $error = $stmt ? $stmt->error : $this->app->db()->error;
            if ($stmt) $stmt->close();
            throw new RuntimeException('No se pudieron consultar tareas de IA: ' . $error);
        }

        $rows = $stmt->get_result()?->fetch_all(MYSQLI_ASSOC) ?? [];
        $stmt->close();
        $tasks = [];

        foreach ($rows as $row) {
            $meta = $this->decodeMetadata((string)($row['MetadataJson'] ?? ''));
            if (!empty($meta['task_center_hidden_at'])) {
                continue;
            }

            $action = strtolower((string)($row['Action'] ?? ''));
            $kind = $action === 'polly' ? 'polly' : 'transcribe';
            $correlation = (string)($row['CorrelationId'] ?? '');
            $cost = is_array($costs[$correlation] ?? null) ? $costs[$correlation] : [];
            $status = $this->activityStatus($row, $meta);
            $title = trim((string)($meta['output_name'] ?? $row['file_name'] ?? ''));
            if ($title === '') {
                $title = $kind === 'polly' ? 'Audio desde texto' : 'Transcripción';
            }

            $taskId = trim((string)($meta['task_id'] ?? $meta['job_name'] ?? ''));
            if ($taskId === '') {
                $taskId = $correlation !== '' ? $correlation : $kind . ':' . (int)$row['id_'];
            }

            $terminal = in_array($status, ['completed', 'failed', 'cancelled'], true);
            $actions = [];
            if ($terminal) {
                $actions[] = $this->uiAction('dismiss', 'Eliminar de Tareas', 'muted', true);
            } else {
                $actions[] = $this->uiAction('reconcile', 'Revisar ahora', 'primary', false);
                $actions[] = $this->uiAction('cancel', 'Cancelar', 'danger', true);
            }

            $tasks[] = [
                'id' => $kind . ':' . $taskId,
                'control_id' => 'activity:' . (int)$row['id_'],
                'kind' => $kind,
                'category' => $kind === 'polly' ? 'Texto a audio' : 'Transcripción',
                'service' => $kind === 'polly' ? 'Polly' : 'Transcribe',
                'provider' => 'Amazon',
                'title' => $title,
                'status' => $status,
                'progress' => $status === 'completed' ? 100 : null,
                'progress_mode' => in_array($status, ['running', 'queued', 'pending', 'stopping'], true) ? 'indeterminate' : 'determinate',
                'detail' => $kind === 'polly'
                    ? $this->pollyDetail($status, $meta)
                    : $this->transcribeDetail($status, $meta),
                'created_at' => (string)($row['CreatedAt'] ?? ''),
                'updated_at' => (string)($meta['task_center_updated_at'] ?? $row['CreatedAt'] ?? ''),
                'estimated_cost' => array_key_exists('amount', $cost)
                    ? $cost['amount']
                    : ($row['EstimatedCost'] !== null ? (float)$row['EstimatedCost'] : null),
                'currency' => (string)($cost['currency'] ?? $row['Currency'] ?? 'USD'),
                'pricing_state' => (string)($cost['pricing_state'] ?? $row['PricingState'] ?? ''),
                'actions' => $actions,
                'metadata' => [
                    'engine' => (string)($meta['engine'] ?? ''),
                    'characters' => max(0, (int)($meta['characters'] ?? 0)),
                    'billable_seconds' => max(0, (int)($meta['billable_seconds_reference'] ?? 0)),
                    'output_route' => (string)($meta['output_route'] ?? ''),
                    'output_name' => (string)($meta['output_name'] ?? ''),
                ],
            ];
        }

        return $tasks;
    }

    private function syncTasks(int $userId): array
    {
        $tasks = [];
        $store = new SyncJobStore();
        foreach ($store->recentForUser($userId, 40) as $job) {
            $state = strtolower((string)($job['state'] ?? 'queued'));
            $status = match ($state) {
                'done' => 'completed',
                'error', 'failed' => 'failed',
                'running' => 'running',
                'cancel_requested' => 'stopping',
                'cancelled' => 'cancelled',
                'queued' => 'queued',
                default => 'pending',
            };
            $scope = (string)($job['scope_prefix'] ?? '');
            $detail = trim((string)($job['message'] ?? ''));
            if ($detail === '') {
                $detail = $status === 'completed' ? 'Sincronización terminada.' : 'Sincronizando datos.';
            }

            $actions = [];
            if (in_array($status, ['queued', 'pending', 'failed', 'cancelled'], true)) {
                $actions[] = $this->uiAction('run_now', 'Iniciar ahora', 'primary', false);
            }
            if (in_array($status, ['queued', 'pending'], true)) {
                $actions[] = $this->uiAction('cancel', 'Cancelar', 'danger', true);
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            } elseif ($status === 'running') {
                $actions[] = $this->uiAction('cancel', 'Detener', 'danger', true);
            }
            if (in_array($status, ['completed', 'failed', 'cancelled'], true)) {
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            }

            $jobId = (string)($job['job_id'] ?? '');
            $tasks[] = [
                'id' => 'sync:' . $jobId,
                'control_id' => 'sync:' . $jobId,
                'kind' => 'sync',
                'record' => $this->jsonRecord($store->recordPath($userId, $jobId)),
                'category' => 'Sincronización de datos',
                'service' => 'Drive Sync',
                'provider' => 'Drive',
                'title' => $scope !== '' ? 'Sincronizar ' . $this->shortPath($scope) : 'Sincronización de datos',
                'status' => $status,
                'progress' => $status === 'completed' ? 100 : null,
                'progress_mode' => in_array($status, ['running', 'queued', 'pending', 'stopping'], true) ? 'indeterminate' : 'determinate',
                'detail' => $detail,
                'created_at' => (string)($job['created_at'] ?? ''),
                'updated_at' => (string)($job['updated_at'] ?? $job['created_at'] ?? ''),
                'estimated_cost' => null,
                'currency' => 'USD',
                'pricing_state' => 'unpriced',
                'actions' => $actions,
                'metadata' => [
                    'batch' => max(0, (int)($job['batch'] ?? 0)),
                    'files' => max(0, (int)($job['files'] ?? 0)),
                    'folders' => max(0, (int)($job['folders'] ?? 0)),
                ],
            ];
        }
        return $tasks;
    }

    private function moveTasks(int $userId, array $costs): array
    {
        $tasks = [];
        $store = $this->app->moveJobStore();
        foreach ($store->recentForUser($userId, 40) as $job) {
            $rawStatus = strtolower((string)($job['status'] ?? 'queued'));
            $status = match ($rawStatus) {
                'completed' => 'completed',
                'failed', 'error' => 'failed',
                'running' => 'running',
                'cancel_requested' => 'stopping',
                'cancelled' => 'cancelled',
                'queued' => 'queued',
                default => 'pending',
            };
            $jobId = (string)($job['id'] ?? '');
            $type = (string)($job['type'] ?? 'files');
            $payload = is_array($job['payload'] ?? null) ? $job['payload'] : [];
            $result = is_array($job['result'] ?? null) ? $job['result'] : [];
            $correlation = ActivityCostRecorder::correlation('move-job', $jobId) ?? '';
            $cost = is_array($costs[$correlation] ?? null) ? $costs[$correlation] : [];
            $destination = trim((string)($payload['destination'] ?? ''));
            $count = match ($type) {
                'files' => is_array($payload['refs'] ?? null) ? count($payload['refs']) : 0,
                'folders' => is_array($payload['origins'] ?? null) ? count($payload['origins']) : 0,
                default => 1,
            };
            $processed = max(0, (int)($result['total'] ?? ($type === 'folder' && $status === 'completed' ? 1 : 0)));

            $actions = [];
            if ($status === 'queued' || ($status === 'cancelled' && $processed === 0)) {
                $actions[] = $this->uiAction('run_now', 'Iniciar ahora', 'primary', false);
            }
            if (in_array($status, ['queued', 'pending'], true)) {
                $actions[] = $this->uiAction('cancel', 'Cancelar', 'danger', true);
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            } elseif ($status === 'running' && in_array($type, ['files', 'folders'], true)) {
                $actions[] = $this->uiAction('cancel', 'Detener', 'danger', true);
            }
            if (in_array($status, ['completed', 'failed', 'cancelled'], true)) {
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            }

            $tasks[] = [
                'id' => 'move:' . $jobId,
                'control_id' => 'move:' . $jobId,
                'kind' => 'move',
                'record' => $this->jsonRecord($store->recordPath($jobId)),
                'category' => in_array($type, ['folder', 'folders'], true) ? 'Traslado de carpeta(s)' : 'Traslado de archivos',
                'service' => 'Drive Move',
                'provider' => 'Drive',
                'title' => $type === 'folder'
                    ? 'Mover ' . $this->shortPath((string)($payload['origin'] ?? 'carpeta'))
                    : ($type === 'folders'
                        ? ($count > 0 ? 'Mover ' . $count . ' carpeta(s)' : 'Mover carpetas')
                        : ($count > 0 ? 'Mover ' . $count . ' archivo(s)' : 'Mover archivos')),
                'status' => $status,
                'progress' => $status === 'completed' ? 100 : null,
                'progress_mode' => in_array($status, ['running', 'queued', 'pending', 'stopping'], true) ? 'indeterminate' : 'determinate',
                'detail' => (string)($job['message'] ?? ($destination !== '' ? 'Destino: ' . $this->shortPath($destination) : 'Movimiento en segundo plano.')),
                'created_at' => (string)($job['created_at'] ?? ''),
                'updated_at' => (string)($job['updated_at'] ?? $job['created_at'] ?? ''),
                'estimated_cost' => $cost['amount'] ?? null,
                'currency' => (string)($cost['currency'] ?? 'USD'),
                'pricing_state' => (string)($cost['pricing_state'] ?? ($status === 'completed' ? 'unpriced' : 'pending')),
                'actions' => $actions,
                'metadata' => [
                    'items' => $count,
                    'processed_items' => $processed,
                    'destination' => $this->shortPath($destination),
                    'type' => $type,
                ],
            ];
        }
        return $tasks;
    }

    private function mediaTasks(int $userId): array
    {
        $tasks = [];
        $repo = new MediaProcessingJobRepository($this->app->db());

        foreach ($repo->recentForUser($userId, 40) as $job) {
            $rawStatus = strtolower((string)($job['status'] ?? 'queued'));
            $status = match ($rawStatus) {
                'cancel_requested' => 'stopping',
                'queued','running','completed','failed','cancelled' => $rawStatus,
                default => 'pending',
            };

            $operation = (string)($job['operation'] ?? '');
            $category = match ($operation) {
                'trim_video' => 'Segmento de video',
                'split_video' => 'División de video',
                'split_audio' => 'División de audio',
                'extract_mp3' => 'Extracción de MP3',
                default => 'Procesamiento multimedia',
            };
            $download = $operation === 'trim_video' && ($job['parameters']['destination'] ?? '') === 'download';
            $downloadExpires = $download
                ? strtotime($job['completed_at'] . ' UTC') + MediaProcessingJobRepository::EXPORT_TTL
                : 0;
            $detail = match ($status) {
                'queued' => 'En espera de un nodo multimedia disponible.',
                'running' => 'Procesando en el nodo multimedia.',
                'stopping' => 'Detención solicitada; el worker se detendrá en el siguiente punto seguro.',
                'completed' => $download
                    ? ($downloadExpires > time() ? 'Segmento disponible para descargar durante 24 horas.' : 'La descarga del segmento venció.')
                    : 'Archivos generados y guardados en la misma carpeta.',
                'failed' => (string)($job['error'] ?? 'El procesamiento multimedia falló.'),
                'cancelled' => 'Tarea multimedia cancelada.',
                default => 'Procesamiento multimedia.',
            };

            $actions = [];
            if (in_array($status, ['queued','pending'], true)) {
                $actions[] = $this->uiAction('cancel', 'Cancelar', 'danger', true);
            } elseif ($status === 'running') {
                $actions[] = $this->uiAction('cancel', 'Detener', 'danger', true);
            } elseif (in_array($status, ['failed','cancelled'], true)) {
                $actions[] = $this->uiAction('retry', 'Reintentar', 'primary', false);
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            } elseif ($status === 'completed') {
                $actions[] = $this->uiAction('delete', 'Eliminar de Tareas', 'muted', true);
            }

            if ($status === 'completed' && $downloadExpires > time()) {
                array_unshift($actions, $this->uiAction('download_segment', 'Descargar segmento', 'primary', false));
            }

            $progress = max(0, min(100, (int)($job['progress'] ?? 0)));
            $tasks[] = [
                'id' => 'media:' . (string)($job['job_id'] ?? ''),
                'control_id' => 'media:' . (string)($job['job_id'] ?? ''),
                'kind' => 'media',
                'category' => $category,
                'service' => 'FFmpeg Worker',
                'provider' => 'ArcadeCloud',
                'title' => (string)($job['source_name'] ?? 'Archivo multimedia'),
                'status' => $status,
                'progress' => in_array($status, ['running','completed'], true) ? $progress : null,
                'progress_mode' => in_array($status, ['running','completed'], true) ? 'determinate' : 'indeterminate',
                'detail' => $detail,
                'created_at' => (string)($job['created_at'] ?? ''),
                'updated_at' => (string)($job['updated_at'] ?? $job['created_at'] ?? ''),
                'estimated_cost' => null,
                'currency' => 'USD',
                'pricing_state' => 'unpriced',
                'actions' => $actions,
                'metadata' => [
                    'parts' => (int)($job['parts'] ?? 0),
                    'overlap_before_seconds' => (int)($job['overlap_before'] ?? 0),
                    'overlap_after_seconds' => (int)($job['overlap_after'] ?? 0),
                    'outputs' => is_array($job['outputs'] ?? null) ? count($job['outputs']) : 0,
                    'output_route' => (string)($job['outputs'][0]['route'] ?? $job['source_route'] ?? ''),
                    'show_newest' => $operation === 'trim_video' && !$download,
                ],
            ];
        }

        return $tasks;
    }

    private function handleMediaAction(int $userId, string $jobId, string $action): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $jobId)) {
            throw new RuntimeException('Tarea multimedia inválida.');
        }

        $repo = new MediaProcessingJobRepository($this->app->db());
        $job = $repo->getForUser($userId, $jobId);
        $status = strtolower((string)($job['status'] ?? 'queued'));

        if ($action === 'cancel') {
            $result = $repo->cancelForUser($userId, $jobId);
            return $result === 'cancel_requested'
                ? 'Se solicitó detener la tarea multimedia en el siguiente punto seguro.'
                : 'Tarea multimedia cancelada.';
        }

        if ($action === 'retry') {
            if (!in_array($status, ['failed','cancelled'], true)) {
                throw new RuntimeException('Sólo una tarea fallida o cancelada puede reintentarse.');
            }
            $repo->retryForUser($userId, $jobId);
            return 'Tarea multimedia puesta de nuevo en cola.';
        }

        if ($action === 'delete') {
            $repo->deleteForUser($userId, $jobId);
            return 'Tarea multimedia eliminada de Tareas.';
        }

        throw new RuntimeException('Acción multimedia no permitida.');
    }

    private function handleSyncAction(int $userId, string $jobId, string $action): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $jobId)) {
            throw new RuntimeException('Tarea de sincronización inválida.');
        }

        $store = new SyncJobStore();
        $job = $store->read($userId, $jobId);
        if (!is_array($job)) {
            throw new RuntimeException('Sincronización no encontrada.');
        }
        $state = strtolower((string)($job['state'] ?? 'queued'));

        if ($action === 'run_now') {
            if (!in_array($state, ['queued', 'error', 'failed', 'cancelled'], true)) {
                throw new RuntimeException('Esta sincronización no puede ejecutarse de nuevo en su estado actual.');
            }
            $scope = trim((string)($job['scope_prefix'] ?? ''));
            $store->update($userId, $jobId, [
                'state' => 'queued',
                'message' => 'En cola para ejecución inmediata.',
                'finished_at' => null,
            ]);
            $this->workerLauncher()->launchSync($userId, $jobId, $scope);
            return 'Sincronización enviada al worker del servidor.';
        }

        if ($action === 'cancel') {
            if (in_array($state, ['queued', 'error', 'failed'], true)) {
                $store->update($userId, $jobId, [
                    'state' => 'cancelled',
                    'message' => 'Sincronización cancelada.',
                    'finished_at' => date('c'),
                ]);
                return 'Sincronización cancelada.';
            }
            if ($state === 'running') {
                $store->update($userId, $jobId, [
                    'state' => 'cancel_requested',
                    'message' => 'Detención solicitada; se aplicará al terminar el lote actual.',
                ]);
                return 'Se solicitó detener la sincronización de forma segura.';
            }
            throw new RuntimeException('La sincronización ya no se puede detener en ese estado.');
        }

        if ($action === 'delete') {
            $store->deleteForUser($userId, $jobId);
            return 'Sincronización eliminada de Tareas.';
        }

        throw new RuntimeException('Acción de sincronización no permitida.');
    }

    private function handleMoveAction(int $userId, string $jobId, string $action): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $jobId)) {
            throw new RuntimeException('Tarea de movimiento inválida.');
        }

        $store = $this->app->moveJobStore();
        $job = $store->getForUser($userId, $jobId);
        $status = strtolower((string)($job['status'] ?? 'queued'));
        $type = (string)($job['type'] ?? 'files');
        $result = is_array($job['result'] ?? null) ? $job['result'] : [];

        if ($action === 'run_now') {
            $processed = max(0, (int)($result['total'] ?? 0));
            if ($status !== 'queued' && !($status === 'cancelled' && $processed === 0)) {
                throw new RuntimeException('Este traslado no puede reiniciarse de forma segura.');
            }
            if ($status === 'cancelled') {
                $store->update($jobId, [
                    'status' => 'queued',
                    'message' => 'En cola para ejecución inmediata.',
                    'error' => null,
                    'result' => null,
                ]);
            }
            $this->workerLauncher()->launchMove($jobId);
            return 'Traslado enviado al worker del servidor.';
        }

        if ($action === 'cancel') {
            if (in_array($status, ['queued', 'pending'], true)) {
                $store->update($jobId, [
                    'status' => 'cancelled',
                    'message' => 'Traslado cancelado antes de iniciar.',
                    'error' => null,
                ]);
                return 'Traslado cancelado.';
            }
            if ($status === 'running' && $type === 'files') {
                $store->update($jobId, [
                    'status' => 'cancel_requested',
                    'message' => 'Detención solicitada; se aplicará después del archivo actual.',
                ]);
                return 'Se solicitó detener el traslado de forma segura.';
            }
            if ($status === 'running' && $type === 'folder') {
                throw new RuntimeException('Una carpeta ya en movimiento no se interrumpe a mitad para evitar dejar datos parcialmente trasladados.');
            }
            throw new RuntimeException('El traslado ya no se puede detener en ese estado.');
        }

        if ($action === 'delete') {
            $store->deleteForUser($userId, $jobId);
            return 'Traslado eliminado de Tareas.';
        }

        throw new RuntimeException('Acción de traslado no permitida.');
    }

    private function handleActivityAction(int $userId, int $eventId, string $action): string
    {
        if ($eventId <= 0) {
            throw new RuntimeException('Tarea de servicio inválida.');
        }

        $stmt = $this->app->db()->prepare(
            "SELECT id_, Action, Service, Status, CorrelationId, MetadataJson
             FROM DriveActivityEvents
             WHERE id_ = ? AND user_id_ = ?
             LIMIT 1"
        );
        if (!$stmt || !$stmt->execute([$eventId, $userId])) {
            $error = $stmt ? $stmt->error : $this->app->db()->error;
            if ($stmt) $stmt->close();
            throw new RuntimeException('No se pudo consultar la tarea: ' . $error);
        }
        $row = $stmt->get_result()?->fetch_assoc();
        $stmt->close();
        if (!is_array($row)) {
            throw new RuntimeException('Tarea no encontrada.');
        }

        $kind = strtolower((string)($row['Action'] ?? ''));
        if (!in_array($kind, ['polly', 'transcribe'], true)) {
            throw new RuntimeException('Esta tarea no admite controles desde el centro.');
        }

        $meta = $this->decodeMetadata((string)($row['MetadataJson'] ?? ''));
        $status = $this->activityStatus($row, $meta);

        if ($action === 'reconcile') {
            if (in_array($status, ['completed', 'failed', 'cancelled'], true)) {
                return 'La tarea ya está en estado terminal.';
            }
            $this->workerLauncher()->launchReconcile($kind);
            return 'El servidor revisará ahora el estado real del proveedor.';
        }

        if ($action === 'cancel') {
            if (in_array($status, ['completed', 'failed', 'cancelled'], true)) {
                return 'La tarea ya está en estado terminal.';
            }

            $now = gmdate('c');
            if ($kind === 'polly') {
                $taskId = trim((string)($meta['task_id'] ?? ''));
                if ($taskId === '') {
                    throw new RuntimeException('La tarea Polly no tiene task_id persistente y no puede cancelarse con seguridad.');
                }
                $meta = array_merge($meta, [
                    'phase' => 'cancelled',
                    'task_status' => 'cancelled',
                    'cancelled_at' => $now,
                    'cleanup_pending' => true,
                    'cleanup_done' => false,
                    'task_center_updated_at' => $now,
                ]);
                $this->saveActivityMetadata($eventId, $userId, $meta);
                $this->workerLauncher()->launchReconcile('polly');
                return 'Audio cancelado en Drive. El servidor limpiará la salida temporal de Polly cuando aparezca.';
            }

            $correlation = trim((string)($row['CorrelationId'] ?? ''));
            $jobName = trim((string)($meta['job_name'] ?? ''));
            if ($jobName === '' && $correlation !== '') {
                $jobName = $this->resolveTranscribeJobName($correlation);
            }
            if ($jobName === '') {
                throw new RuntimeException('No se pudo localizar el job de Amazon Transcribe para cancelarlo. Usa Revisar ahora y vuelve a intentar.');
            }

            \Config::getTranscribe()->deleteTranscriptionJob([
                'TranscriptionJobName' => $jobName,
            ]);
            $meta = array_merge($meta, [
                'phase' => 'cancelled',
                'status' => 'CANCELLED',
                'job_name' => $jobName,
                'cancelled_at' => $now,
                'task_center_updated_at' => $now,
            ]);
            $this->saveActivityMetadata($eventId, $userId, $meta);
            return 'Transcripción cancelada y eliminada del proveedor. Ya puedes eliminarla de Tareas.';
        }

        if ($action === 'dismiss') {
            if (!in_array($status, ['completed', 'failed', 'cancelled'], true)) {
                throw new RuntimeException('Una tarea activa no se puede eliminar de la lista; primero cancélala o detenla.');
            }
            $meta['task_center_hidden_at'] = gmdate('c');
            $meta['task_center_updated_at'] = gmdate('c');
            $this->saveActivityMetadata($eventId, $userId, $meta);
            return 'Tarea eliminada del centro. El historial de costos se conserva.';
        }

        throw new RuntimeException('Acción de servicio no permitida.');
    }

    private function saveActivityMetadata(int $eventId, int $userId, array $meta): void
    {
        $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('No se pudo guardar el estado de la tarea.');
        }
        $update = $this->app->db()->prepare(
            "UPDATE DriveActivityEvents SET MetadataJson = ? WHERE id_ = ? AND user_id_ = ?"
        );
        if (!$update || !$update->execute([$json, $eventId, $userId])) {
            $error = $update ? $update->error : $this->app->db()->error;
            if ($update) $update->close();
            throw new RuntimeException('No se pudo actualizar la tarea: ' . $error);
        }
        $update->close();
    }

    private function resolveTranscribeJobName(string $correlation): string
    {
        if ($correlation === '') return '';

        $client = \Config::getTranscribe();
        $scanned = 0;
        foreach (['QUEUED', 'IN_PROGRESS', 'COMPLETED', 'FAILED'] as $awsStatus) {
            $nextToken = null;
            do {
                $args = [
                    'Status' => $awsStatus,
                    'MaxResults' => 100,
                ];
                if (is_string($nextToken) && $nextToken !== '') {
                    $args['NextToken'] = $nextToken;
                }
                $page = $client->listTranscriptionJobs($args);
                foreach ((array)($page['TranscriptionJobSummaries'] ?? []) as $summary) {
                    if (!is_array($summary)) continue;
                    $jobName = trim((string)($summary['TranscriptionJobName'] ?? ''));
                    if ($jobName === '') continue;
                    $scanned++;
                    if (ActivityCostRecorder::correlation('transcribe', $jobName) === $correlation) {
                        return $jobName;
                    }
                    if ($scanned >= self::TRANSCRIBE_SCAN_LIMIT) {
                        return '';
                    }
                }
                $nextToken = isset($page['NextToken']) ? (string)$page['NextToken'] : null;
            } while ($nextToken !== null && $nextToken !== '');
        }

        return '';
    }

    private function costsByCorrelation(int $userId): array
    {
        $stmt = $this->app->db()->prepare(
            "SELECT CorrelationId,
                    SUM(COALESCE(EstimatedCost, 0)) AS amount,
                    MAX(Currency) AS currency,
                    SUM(CASE WHEN PricingState = 'unpriced' THEN 1 ELSE 0 END) AS unpriced_count,
                    SUM(CASE WHEN PricingState = 'partial' THEN 1 ELSE 0 END) AS partial_count
             FROM DriveActivityEvents
             WHERE user_id_ = ?
               AND CorrelationId IS NOT NULL
               AND CreatedAt >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY)
             GROUP BY CorrelationId"
        );
        if (!$stmt || !$stmt->execute([$userId])) {
            if ($stmt) $stmt->close();
            return [];
        }
        $rows = $stmt->get_result()?->fetch_all(MYSQLI_ASSOC) ?? [];
        $stmt->close();
        $map = [];
        foreach ($rows as $row) {
            $correlation = (string)($row['CorrelationId'] ?? '');
            if ($correlation === '') continue;
            $unpriced = (int)($row['unpriced_count'] ?? 0);
            $partial = (int)($row['partial_count'] ?? 0);
            $map[$correlation] = [
                'amount' => (float)($row['amount'] ?? 0),
                'currency' => (string)($row['currency'] ?? 'USD'),
                'pricing_state' => $unpriced > 0 ? ($partial > 0 ? 'partial' : 'unpriced') : ($partial > 0 ? 'partial' : 'complete'),
            ];
        }
        return $map;
    }

    private function activityStatus(array $row, array $meta): string
    {
        $rowStatus = strtolower((string)($row['Status'] ?? ''));
        $phase = strtolower((string)($meta['phase'] ?? ''));
        $raw = strtolower((string)($meta['task_status'] ?? $meta['status'] ?? ''));

        if ($phase === 'cancelled' || $raw === 'cancelled') return 'cancelled';
        if ($rowStatus === 'error' || $phase === 'failed' || in_array($raw, ['failed', 'error'], true)) return 'failed';
        if ($phase === 'completed' || in_array($raw, ['completed', 'complete'], true)) return 'completed';
        if (in_array($raw, ['in_progress', 'running', 'processing'], true) || $phase === 'running') return 'running';
        if (in_array($raw, ['queued', 'scheduled'], true) || $phase === 'started') return 'queued';
        return 'pending';
    }

    private function pollyDetail(string $status, array $meta): string
    {
        $engine = trim((string)($meta['engine'] ?? ''));
        return match ($status) {
            'completed' => 'Audio generado' . ($engine !== '' ? ' · motor ' . $engine : '') . '.',
            'failed' => trim((string)($meta['reason'] ?? 'La generación de audio falló.')),
            'cancelled' => !empty($meta['cleanup_pending'])
                ? 'Cancelada. El servidor limpiará el temporal de Polly cuando esté disponible.'
                : 'Cancelada; no se guardará el audio generado.',
            'running' => 'El proveedor está generando el audio.',
            default => 'Audio en cola para generación.',
        };
    }

    private function transcribeDetail(string $status, array $meta): string
    {
        $seconds = max(0, (int)($meta['billable_seconds_reference'] ?? 0));
        return match ($status) {
            'completed' => $seconds > 0 ? 'Transcripción terminada · ' . $seconds . ' s facturables.' : 'Transcripción terminada.',
            'failed' => 'La transcripción terminó con error.',
            'cancelled' => 'Transcripción cancelada.',
            'running' => 'El proveedor está procesando el archivo.',
            default => 'Transcripción en cola.',
        };
    }

    private function jsonRecord(string $path, string $role = 'job'): array
    {
        $record = ['type' => 'server_json', 'file' => basename($path), 'role' => $role];
        if ($this->app->session()->isSuperAdmin()) $record['directory'] = dirname($path);
        return $record;
    }

    private function shouldExpose(array $task): bool
    {
        // Cada fuente persistente ya aplica su propio límite de retención.
        // No ocultamos aquí estados terminales: Tareas debe mostrar también
        // completadas, fallidas y canceladas hasta que el usuario las quite
        // o la fuente expire su historial.
        return trim((string)($task['id'] ?? '')) !== '';
    }

    private function statusRank(string $status): int
    {
        return match ($status) {
            'running', 'stopping' => 0,
            'queued', 'pending' => 1,
            'recovery_required', 'failed' => 2,
            'completed' => 3,
            'cancelled' => 4,
            default => 5,
        };
    }

    private function uiAction(string $id, string $label, string $tone, bool $confirm): array
    {
        return [
            'id' => $id,
            'label' => $label,
            'tone' => $tone,
            'confirm' => $confirm,
        ];
    }

    private function workerLauncher(): BackgroundWorkerLauncher
    {
        return new BackgroundWorkerLauncher(dirname(__DIR__, 3));
    }

    private function decodeMetadata(string $json): array
    {
        if ($json === '') return [];
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function shortPath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '') return '';
        $parts = array_values(array_filter(explode('/', $path), static fn(string $part): bool => $part !== ''));
        return (string)($parts[count($parts) - 1] ?? $path);
    }
}
