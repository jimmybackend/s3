<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\RecycleBin\RecycleBinService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app_bootstrap.php';
if (!RecycleBinService::enabled()) exit(1);

$expired = ApplicationKernel::app()->recycleBin()->reconcileExpired((int)($argv[1] ?? 30));
echo json_encode(['confirmed_expired' => $expired], JSON_THROW_ON_ERROR) . PHP_EOL;
