#!/usr/bin/env php
<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyFile;
use ArcadeCloud\Drive\Mail\Archive\MailBackupDirectoryRestore;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

umask(0077);
$options = getopt('', ['help', 'input:', 'output:', 'verify', 'owner:', 'account:']);
if (isset($options['help'])) {
    echo "Usage: php mail_cloud_backup_restore_directory.php --input DIR --owner ID --account ID (--verify | --output NEW_DIR)\n";
    exit(0);
}
$verify = isset($options['verify']);
$input = $options['input'] ?? null;
$output = $options['output'] ?? null;
$owner = filter_var($options['owner'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$account = filter_var($options['account'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if (!is_string($input) || $input === '' || $owner === false || $account === false
    || (!$verify && (!is_string($output) || $output === '')) || ($verify && $output !== null)) {
    fwrite(STDERR, "Indica la carpeta, el propietario, la cuenta y el modo de restauración. Usa --help.\n");
    exit(2);
}

$root = dirname(__DIR__) . '/src/Mail/';
foreach (['Accounts/MailCredentialCipher','Accounts/MailCredentialKeyring','Accounts/MailCredentialKeyFile',
    'Archive/MailBackupCipher','Archive/MailBackupDirectoryRestore'] as $class) require_once $root.$class.'.php';

try {
    $result = (new MailBackupDirectoryRestore())->run($input, $output, $owner, $account, MailCredentialKeyFile::load());
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable) {
    fwrite(STDERR, "No se pudo autenticar o recuperar todo el lote. Verifica el propietario, la cuenta y las claves.\n");
    exit(1);
}
