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
    (new MailCloudSchemaMigrationService(ApplicationKernel::app()->db()))->reconcile();
    fwrite(STDOUT, "OK: esquema Mail Cloud preparado.\n");
} catch (Throwable $error) {
    fwrite(STDERR, "ERROR: MariaDB no pudo preparar Mail Cloud (código " . (int)$error->getCode() . ").\n");
    exit(1);
}
