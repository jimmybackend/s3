<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Upload/UploadTaskStore.php';

use ArcadeCloud\Drive\Upload\UploadTaskStore;

function taskCenterUploadCheck(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    fwrite(STDOUT, "OK: {$message}\n");
}

$tmp = sys_get_temp_dir() . '/arcadecloud-upload-task-test-' . bin2hex(random_bytes(6));
$store = new UploadTaskStore($tmp);

$store->put(11, 'upload:test-a', [
    'status' => 'running',
    'title' => 'prueba.bin',
    'progress' => 37,
    'bytes_total' => 1000,
    'bytes_uploaded' => 370,
]);
$store->put(12, 'upload:test-b', [
    'status' => 'failed',
    'title' => 'otro.bin',
    'detail' => 'fixture',
]);

$user11 = $store->recentForUser(11);
taskCenterUploadCheck(count($user11) === 1, 'store separa tareas por usuario');
taskCenterUploadCheck(($user11[0]['id'] ?? '') === 'upload:test-a', 'store conserva id estable para deduplicar navegador/servidor');
taskCenterUploadCheck((int)($user11[0]['progress'] ?? -1) === 37, 'store conserva progreso persistente');

$activeRejected = false;
try {
    $store->deleteForUser(11, 'upload:test-a');
} catch (RuntimeException) {
    $activeRejected = true;
}
taskCenterUploadCheck($activeRejected, 'una subida activa no puede borrarse del centro');

$store->put(11, 'upload:test-a', ['status' => 'completed', 'progress' => 100]);
$store->deleteForUser(11, 'upload:test-a');
taskCenterUploadCheck($store->recentForUser(11) === [], 'una subida terminal sí puede limpiarse');

// Retention uses terminal status, both timestamps and a nonblocking task lease.
$old = gmdate('c', time() - 8 * 86400);
foreach (['completed','running','failed','cancelled'] as $state) {
    $id = 'retention:' . $state;
    $store->put(11, $id, ['status' => $state]);
}
foreach (['completed','running','failed','cancelled'] as $state) {
    $id = 'retention:' . $state;
    $path = $tmp . '/' . hash('sha256', $id) . '.json';
    $job = json_decode((string)file_get_contents($path), true);
    $job['updated_at'] = $old;
    $job['completed_at'] = $old;
    file_put_contents($path, json_encode($job, JSON_THROW_ON_ERROR));
    touch($path, time() - 8 * 86400);
}
// Completed is the only automatically disposable status in this policy.
$completedPath = $tmp . '/' . hash('sha256', 'retention:completed') . '.json';
$lock = fopen($tmp . '/lease-' . substr(hash('sha256', 'retention:completed'), 0, 2) . '.lock', 'c+');
flock($lock, LOCK_EX);
$trigger = 'retention:trigger';
while (substr(hash('sha256', $trigger), 0, 2) === substr(hash('sha256', 'retention:completed'), 0, 2)) $trigger .= 'x';
$store->put(11, $trigger, ['status' => 'running']);
taskCenterUploadCheck(is_file($completedPath), 'retention skips a locked task');
fclose($lock);
$store->put(11, $trigger, ['progress' => 1]);
taskCenterUploadCheck(!is_file($completedPath) && is_file($completedPath . '.removed'), 'retention physically removes completed JSON and prevents resurrection');
foreach (['running','failed','cancelled'] as $state) {
    taskCenterUploadCheck($store->findForUser(11, 'retention:' . $state) !== null, 'retention preserves ' . $state);
}
$blocked = false;
try { $store->put(11, 'retention:completed', ['status' => 'running']); } catch (RuntimeException) { $blocked = true; }
taskCenterUploadCheck($blocked, 'late heartbeat cannot recreate purged JSON');
// Ordinary public multipart failures must be cancelled before deletion.
$publicId = 'upload-public:' . str_repeat('a', 32);
$store->put(11, $publicId, ['status' => 'failed', 'source' => 'UP.php', 'upload_mode' => 'public_multipart']);
$rejected = false;
try { $store->deleteForUser(11, $publicId); } catch (RuntimeException) { $rejected = true; }
taskCenterUploadCheck($rejected && $store->findForUser(11, $publicId) !== null, 'failed multipart record survives until cancellation');
$store->put(11, $publicId, ['status' => 'cancelled'], true);
$store->deleteForUser(11, $publicId);
taskCenterUploadCheck(!is_file($tmp . '/' . hash('sha256', $publicId) . '.json'), 'cancelled multipart JSON physically removed');
taskCenterUploadCheck(UploadTaskStore::isPossiblyAbandoned(['status' => 'running', 'updated_at' => gmdate('c', time() - 1000)]), 'inactivity warning for old active task');
taskCenterUploadCheck(!UploadTaskStore::isPossiblyAbandoned(['status' => 'running', 'updated_at' => gmdate('c')]), 'fresh task is not flagged');
taskCenterUploadCheck(!UploadTaskStore::isPossiblyAbandoned(['status' => 'completed', 'updated_at' => $old]), 'completed task is not flagged');
taskCenterUploadCheck(!UploadTaskStore::isOrdinaryPublicUpload(['id' => 'upload-public:' . str_repeat('a', 16) . ':' . str_repeat('b', 32), 'source' => 'UP.php', 'upload_mode' => 'public_multipart']), 'expediente scope excluded');
// A direct upload can leave a tracking JSON after issuing its presigned PUT.
$stuckId = 'upload:interrupted-direct';
$store->put(11, $stuckId, [
    'status' => 'running',
    'upload_mode' => 'local_put',
    'progress' => 4,
    'object_key' => 'Data/fixture.jpg',
]);
$stuckPath = $store->recordPath($stuckId);
$stuck = $store->findForUser(11, $stuckId);
taskCenterUploadCheck(is_file($stuckPath), 'record path resolves to the real upload JSON');
taskCenterUploadCheck(!UploadTaskStore::canRemoveBlocked($stuck), 'direct upload with recent activity cannot be removed');
$stuck['updated_at'] = gmdate('c', time() - 110 * 60);
file_put_contents($stuckPath, json_encode($stuck, JSON_THROW_ON_ERROR));
taskCenterUploadCheck(UploadTaskStore::canRemoveBlocked($stuck), 'direct upload stuck at 4% can be cleared before its token expires');
taskCenterUploadCheck(!UploadTaskStore::canRemoveBlocked(array_replace($stuck, ['upload_mode' => 'chunked'])), 'multipart workers are not eligible for direct upload cleanup');
$foreignRejected = false;
try { $store->removeBlockedForUser(12, $stuckId); } catch (RuntimeException) { $foreignRejected = true; }
taskCenterUploadCheck($foreignRejected && is_file($stuckPath), 'another user cannot delete the JSON');
$store->put(11, $stuckId, ['progress' => 5, 'bytes_uploaded' => 50]);
$activeRejected = false;
try { $store->removeBlockedForUser(11, $stuckId); } catch (RuntimeException) { $activeRejected = true; }
taskCenterUploadCheck($activeRejected && is_file($stuckPath), 'an upload that resumed after listing is protected');
taskCenterUploadCheck(!$store->removeBlockedForUser(11, $stuckId, $stuck) && is_file($stuckPath),
    'a missing-object check cannot remove a task updated during verification');
file_put_contents($stuckPath, json_encode($stuck, JSON_THROW_ON_ERROR));
taskCenterUploadCheck($store->removeBlockedForUser(11, $stuckId, $stuck), 'unchanged verified blocked record can be removed');
taskCenterUploadCheck(!is_file($stuckPath) && is_file($stuckPath . '.removed'), 'blocked direct upload removes its JSON and retains the late-write marker');
taskCenterUploadCheck(!$store->confirmIfUnchanged($stuck, 100), 'late reconciliation cannot recreate the removed JSON');
taskCenterUploadCheck($store->put(11, $stuckId, ['status' => 'completed'], ignoreRemoved: true) === []
    && !is_file($stuckPath), 'late direct-upload completion can succeed without recreating tracking');

$freshId = 'upload:verify';
$snapshot = $store->put(11, $freshId, ['status' => 'running', 'object_key' => 'Data/finished.jpg']);
$store->put(11, $freshId, ['progress' => 55]);
taskCenterUploadCheck(!$store->confirmIfUnchanged($snapshot, 500), 'verification cannot overwrite a newer snapshot');
taskCenterUploadCheck($store->confirmIfUnchanged($store->findForUser(11, $freshId), 500), 'an unchanged snapshot can be confirmed');
taskCenterUploadCheck(($store->findForUser(11, $freshId)['status'] ?? '') === 'completed', 'verified upload becomes removable');

foreach (glob($tmp . '/*') ?: [] as $file) @unlink($file);
@rmdir($tmp);

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root . '/src/Http/Controller/BackgroundTaskController.php');
$uploadController = (string)file_get_contents($root . '/src/Http/Controller/UploadController.php');
$adminUpload = (string)file_get_contents($root . '/src/Upload/AdminMultipartUploadService.php');
$uploadJs = (string)file_get_contents($root . '/js/upload-center.js');
$tasksJs = (string)file_get_contents($root . '/js/background-tasks.js');
$publicUp = (string)file_get_contents($root . '/up.php');

taskCenterUploadCheck(str_contains($controller, '$this->uploadTasks($userId)'), 'Centro de Tareas agrega la fuente persistente de subidas');
taskCenterUploadCheck(str_contains($controller, "'upload-task:'"), 'Centro de Tareas controla limpieza de subidas persistentes');
taskCenterUploadCheck(str_contains($uploadController, "\$mode === 'task'") && str_contains($uploadController, 'handleTaskSignal'), 'API autenticada acepta heartbeats de progreso');
taskCenterUploadCheck(str_contains($uploadJs, 'syncServerTask(task)') && str_contains($uploadJs, 'task_id: task.id'), 'subidas del navegador sincronizan su tarea al servidor');
taskCenterUploadCheck(str_contains($tasksJs, 'const merged = new Map()') && str_contains($tasksJs, 'control_id: server.control_id'), 'cliente deduplica snapshot local y persistente sin perder controles');
taskCenterUploadCheck(str_contains($adminUpload, "'progress'") && str_contains($adminUpload, 'taskStore->put'), 'UP.php persiste progreso para el usuario destino');
taskCenterUploadCheck(str_contains($publicUp, "postForm('progress'") && str_contains($publicUp, 'state.taskId'), 'subida pública publica avance y conserva task_id');

fwrite(STDOUT, "Upload task center contract OK\n");
