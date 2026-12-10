#!/usr/bin/env php
<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Mail\Setup\MailCloudSchemaMigrationService;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    require_once dirname(__DIR__) . '/app_bootstrap.php';
    $db = ApplicationKernel::app()->db();
} catch (Throwable) {
    fwrite(STDERR, "ERROR: PHP CLI no pudo iniciar la conexión administrada de ArcadeCloud.\n");
    exit(1);
}

try {
    (new MailCloudSchemaMigrationService($db))->reconcile();
    fwrite(STDOUT, "OK: esquema Mail Cloud preparado.\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'ERROR: ' . MailCloudSchemaMigrationService::failureMessage($error) . "\n");
    exit(1);
}
