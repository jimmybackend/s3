#!/usr/bin/env php
<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Mail\Archive\MailArchiveStore;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$options = getopt('', ['help','owner:','account:','after:']);
if (isset($options['help'])) {
    echo "Usage: php mail_cloud_verify_receipt.php --owner ID --account ID [--after ARCHIVE_ID]\n";
    exit(0);
}
$positive = ['options'=>['min_range'=>1]];
$owner = filter_var($options['owner'] ?? null, FILTER_VALIDATE_INT, $positive);
$account = filter_var($options['account'] ?? null, FILTER_VALIDATE_INT, $positive);
$after = filter_var($options['after'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
if ($owner === false || $owner > 2147483647 || $account === false || $after === false) {
    fwrite(STDERR, "Indica propietario, cuenta institucional y, opcionalmente, el ID del último archivo confirmado.\n");
    exit(2);
}

try {
    require_once dirname(__DIR__) . '/app_bootstrap.php';
    $result = (new MailArchiveStore(ApplicationKernel::app()))->verifyReceipt($owner, $account, $after);
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "No se pudo verificar la copia del recibido. Revisa el esquema, el catálogo y el acceso a S3.\n");
    exit(1);
}
