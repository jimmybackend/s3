<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring;
use ArcadeCloud\Drive\Mail\Archive\{MailBackupCipher, MailBackupDirectoryRestore};

$root = dirname(__DIR__) . '/src/Mail/';
foreach (['Accounts/MailCredentialCipher','Accounts/MailCredentialKeyring',
    'Archive/MailBackupCipher','Archive/MailBackupDirectoryRestore'] as $class) require_once $root.$class.'.php';

function check(bool $condition): void
{
    if (!$condition) throw new RuntimeException('Directory restore contract failed.');
}

function rejects(callable $test): void
{
    try {
        $test();
    } catch (RuntimeException) {
        return;
    }
    throw new LogicException('Invalid backup unexpectedly restored.');
}

$keys = new MailCredentialKeyring('active', ['active'=>random_bytes(32), 'older'=>random_bytes(32)]);
$cipher = new MailBackupCipher();
$restore = new MailBackupDirectoryRestore();
$folder = sys_get_temp_dir() . '/arcade-mail-restore-' . bin2hex(random_bytes(8));
$target = $folder . '/restored';
$failedTarget = $folder . '/failed';
check(mkdir($folder, 0700));
$fixtures = [];
try {
    foreach (['active', 'older'] as $keyId) {
        $id = hash('sha256', $keyId);
        $path = $folder . '/Respaldo-' . $id . '-' . $keyId . '.acmail';
        $body = "From: fixture@example.org\r\nSubject: " . $keyId . "\r\n\r\nContenido\r\n";
        $fixtures[$id] = [$path, $body];
        $raw = tmpfile();
        $sealed = fopen($path, 'xb');
        fwrite($raw, $body);
        rewind($raw);
        $key = $keys->backupKey(7, 13, $keyId);
        $cipher->encrypt($raw, $sealed, hex2bin($id), $key);
        sodium_memzero($key);
        fclose($sealed);
        fclose($raw);
    }

    check($restore->run($folder, null, 7, 13, $keys)['verified_only']);
    check($restore->run($folder, $target, 7, 13, $keys)['files'] === 2);
    foreach ($fixtures as $id => [, $body]) {
        check(file_get_contents($target . '/' . $id . '.eml') === $body);
    }
    rejects(fn() => $restore->run($folder, $target, 7, 13, $keys));
    rejects(fn() => $restore->run($folder, null, 8, 13, $keys));

    ksort($fixtures, SORT_STRING);
    $last = end($fixtures)[0];
    file_put_contents($last, 'corrupted backup');
    rejects(fn() => $restore->run($folder, $failedTarget, 7, 13, $keys));
    check(!is_dir($failedTarget));
} finally {
    foreach ($fixtures as $id => [$path]) {
        @unlink($target . '/' . $id . '.eml');
        @unlink($failedTarget . '/' . $id . '.eml');
        @unlink($path);
    }
    @rmdir($target);
    @rmdir($failedTarget);
    rmdir($folder);
}

echo "Mail directory verification, key rotation and failed batch rollback passed\n";
