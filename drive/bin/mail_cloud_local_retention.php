#!/usr/bin/env php
<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Mail\Archive\MailLocalRetention;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$options = getopt('', ['help', 'owner:', 'account:', 'days:', 'apply']);
if (isset($options['help'])) {
    echo "Usage: php mail_cloud_local_retention.php --owner ID --account ID --days N [--apply]\n";
    exit(0);
}
$positive = ['options'=>['min_range'=>1]];
$owner = filter_var($options['owner'] ?? null, FILTER_VALIDATE_INT, $positive);
$account = filter_var($options['account'] ?? null, FILTER_VALIDATE_INT, $positive);
$days = filter_var($options['days'] ?? null, FILTER_VALIDATE_INT, $positive);
if ($owner === false || $owner > 2147483647 || $account === false || $days === false) {
    fwrite(STDERR, "Indica propietario, cuenta institucional y días de conservación local.\n");
    exit(2);
}

try {
    require_once dirname(__DIR__) . '/app_bootstrap.php';
    $result = (new MailLocalRetention(ApplicationKernel::app()))->run($owner, $account, $days, isset($options['apply']));
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "No se confirmó la retención local. Revisa la copia, la versión protegida de S3 y el estado de IMAP.\n");
    exit(1);
}
