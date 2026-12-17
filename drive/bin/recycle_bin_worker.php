<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\RecycleBin\RecycleBinService;
use ArcadeCloud\Drive\RecycleBin\RecycleBinException;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/app_bootstrap.php';
if (!RecycleBinService::enabled()) exit(1);

$owner = filter_var($argv[1] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$operation = $argv[2] ?? '';
if ($owner === false || !preg_match('/\A[a-f0-9]{32}\z/', $operation)) exit(2);

try {
    $service = ApplicationKernel::app()->recycleBin();
    $deadline = microtime(true) + 90;
    do {
        try {
            $status = $service->advance($owner, $operation);
            if (!in_array($status['state'], ['deleting', 'restoring'], true)) break;
        } catch (RecycleBinException $error) {
            if ($error->getCode() !== 423) throw $error;
            usleep(250_000);
        }
    } while (microtime(true) < $deadline);
} catch (Throwable $error) {
    error_log('[RecycleBin worker] ' . $error::class . ': ' . $error->getMessage());
    exit(1);
}
