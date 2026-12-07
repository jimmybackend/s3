<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Upload/UploadTaskStore.php';

use ArcadeCloud\Drive\Upload\UploadTaskStore;

$dir = sys_get_temp_dir() . '/upload-reconcile-contract-' . bin2hex(random_bytes(6));
try {
    $store = new UploadTaskStore($dir);
    $store->put(17, 'with-key', [
        'status' => 'running', 'upload_mode' => 'local_put',
        'object_key' => 'Data/owner17/file.bin', 'bytes_total' => 9,
    ]);
    $store->put(17, 'without-key', ['status' => 'running', 'upload_mode' => 'local_put']);
    $store->put(18, 'multipart', [
        'status' => 'running', 'upload_mode' => 'chunked',
        'object_key' => 'Data/owner18/file.bin',
    ]);
    $store->put(17, 'finished', [
        'status' => 'completed', 'upload_mode' => 'local_put',
        'object_key' => 'Data/owner17/done.bin',
    ]);
    foreach (glob($dir . '/*.json') ?: [] as $path) {
        $job = json_decode((string)file_get_contents($path), true);
        if ($job['id'] !== 'with-key') continue;
        $job['updated_at'] = gmdate('c', time() - 600);
        file_put_contents($path, json_encode($job, JSON_THROW_ON_ERROR));
    }
    $stale = $store->staleLocalUploads();
    if (count($stale) !== 1 || $stale[0]['id'] !== 'with-key'
        || $stale[0]['user_id'] !== 17) {
        throw new RuntimeException('El reconciliador incluyó tareas no elegibles.');
    }
    echo "OK: sólo se concilian subidas locales antiguas con key servidor.\n";

    $store->put(17, 'blocked', [
        'status' => 'running', 'upload_mode' => 'local_put',
        'progress' => 1, 'bytes_uploaded' => 0,
    ]);
    $store->put(17, 'fresh', [
        'status' => 'running', 'upload_mode' => 'local_put', 'progress' => 1,
    ]);
    $blockedPath = $dir . '/' . hash('sha256', 'blocked') . '.json';
    $job = json_decode((string)file_get_contents($blockedPath), true);
    $job['updated_at'] = gmdate('c', time() - 1800);
    file_put_contents($blockedPath, json_encode($job, JSON_THROW_ON_ERROR));
    $reject = static function (callable $operation): void {
        try { $operation(); } catch (RuntimeException) { return; }
        throw new RuntimeException('Se permitió una operación no autorizada.');
    };
    $reject(fn() => $store->removeBlockedPreparation(18, 'blocked'));
    $reject(fn() => $store->removeBlockedPreparation(17, 'fresh'));
    $reject(fn() => $store->removeBlockedPreparation(17, 'with-key'));
    $reject(fn() => $store->removeBlockedPreparation(17, 'finished'));
    $store->removeBlockedPreparation(17, 'blocked');
    if (is_file($blockedPath) || $store->findForUser(17, 'blocked') !== null) {
        throw new RuntimeException('El JSON bloqueado no se eliminó físicamente.');
    }
    $reject(fn() => $store->put(17, 'blocked', ['status' => 'running']));
    $reject(fn() => $store->put(17, 'blocked', ['status' => 'failed']));
    if (!$store->findForUser(18, 'multipart') || !$store->findForUser(17, 'fresh')) {
        throw new RuntimeException('La limpieza afectó otra tarea.');
    }
    $store->deleteForUser(17, 'finished');
    $reject(fn() => $store->put(17, 'finished', ['status' => 'running']));
    echo "OK: limpieza física por propietario y protección contra señales tardías.\n";
} finally {
    foreach (glob($dir . '/*') ?: [] as $file) @unlink($file);
    @rmdir($dir);
}
