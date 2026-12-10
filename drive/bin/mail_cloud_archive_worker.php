#!/usr/bin/env php
<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Mail\Archive\MailScheduledArchiveWorker;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$receipt = null;
if ($argc === 2 && preg_match('/\A--received=([1-9][0-9]{0,9}):([1-9][0-9]{0,18})\z/D', $argv[1], $match)) {
    $owner = (int)$match[1];
    $account = (int)$match[2];
    if ($owner <= 2147483647 && (string)$account === $match[2]) $receipt = [$owner, $account];
}
if ($argc !== 2 || ($argv[1] !== '--run' && $receipt === null)) {
    fwrite(STDERR, "Usage: php mail_cloud_archive_worker.php (--run | --received=OWNER:ACCOUNT)\n");
    exit(2);
}

try {
    require_once dirname(__DIR__) . '/app_bootstrap.php';
    $result = (new MailScheduledArchiveWorker(ApplicationKernel::app()))->run($receipt);
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "No se pudo ejecutar el archivado de Mail Cloud. Verifica el entorno CLI y el esquema.\n");
    exit(1);
}
