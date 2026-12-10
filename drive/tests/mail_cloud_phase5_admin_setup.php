<?php
declare(strict_types=1);

require_once __DIR__.'/../bin/arcadecloud-drive-admin-helper.php';
require_once __DIR__.'/../src/Mail/Setup/MailDesktopConfig.php';
require_once __DIR__.'/../src/Mail/Setup/MailInstitutionalEntitlements.php';

use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig, MailInstitutionalEntitlements};

function check(bool $result): void
{
    if (!$result) throw new RuntimeException('Falló el contrato de alta administrada.');
}

function rejects(callable $action): void
{
    try {
        $action();
    } catch (RuntimeException) {
        return;
    }
    throw new LogicException('Se aceptó una operación inválida.');
}

$directory = realpath(getenv('HOME')).'/mail-setup-test-'.bin2hex(random_bytes(8));
check(mkdir($directory, 0700));
$uid = posix_geteuid();
$group = posix_getgrgid(posix_getegid())['name'];
$config = $directory.'/mail-cloud.json';
$keys = $directory.'/mail-keys.json';
$mail = new ArcadeCloudMailSetupFiles($directory, $group, $uid);
$request = [
    'revision'=>'missing', 'owner_id'=>7, 'mailboxes'=>['inf@EXAMPLE.ORG'],
    'initialize_keys'=>false, 'enabled'=>true, 'desktop_setup_enabled'=>true, 'runtime_enabled'=>true,
    'institutional'=>true, 'custom'=>false,
];

try {
    check(!$mail->settings()['exists']);
    rejects(fn() => $mail->save($request));
    check(!file_exists($config) && !file_exists($keys));
    $request['initialize_keys'] = true;
    $mail->save($request);
    $createdKeys = file_get_contents($keys);
    $keyData = json_decode($createdKeys, true, 8, JSON_THROW_ON_ERROR);
    check(strlen(base64_decode($keyData['keys'][$keyData['active']], true)) === 32);
    check((fileperms($config) & 0777) === 0640 && (fileperms($keys) & 0777) === 0640);
    $loaded = MailDesktopConfig::read($config, $uid);
    check(MailInstitutionalEntitlements::forOwner($loaded, 7) === ['inf@example.org']);

    $existing = json_decode(file_get_contents($config), false, 8, JSON_THROW_ON_ERROR);
    $existing->submission_enabled = true;
    $existing->archive = (object)['enabled'=>false,'quota_bytes'=>104857600];
    $existing->providers->google_oauth = true;
    $existing->oauth_clients = (object)['gmail'=>(object)['client_id'=>'fixture']];
    file_put_contents($config, json_encode($existing, JSON_THROW_ON_ERROR));

    rejects(fn() => $mail->save($request)); // stale revision
    $request['revision'] = $mail->settings()['revision'];
    rejects(fn() => $mail->save($request + ['submission_enabled'=>'yes']));
    rejects(fn() => $mail->save(array_replace($request, ['owner_id'=>8])));
    rejects(fn() => $mail->save($request + ['archive_enabled'=>'yes']));
    $saved = $mail->save(array_replace($request, ['owner_id'=>8, 'mailboxes'=>['office@example.org'], 'archive_enabled'=>true, 'automatic_archive_enabled'=>true]));
    $updated = json_decode(file_get_contents($config), true, 8, JSON_THROW_ON_ERROR);
    check($saved['assignments']->{'7'} === ['inf@example.org']);
    check($saved['assignments']->{'8'} === ['office@example.org']);
    check($saved['archive_enabled'] === true && $saved['automatic_archive_enabled'] === true);
    check($updated['archive']['quota_bytes'] === 104857600);
    check(MailDesktopConfig::read($config, $uid)['archive']['automatic_enabled'] === true);
    check($updated['submission_enabled'] === true && $updated['providers']['google_oauth'] === true);
    check($updated['oauth_clients']['gmail']['client_id'] === 'fixture');
    check(file_get_contents($keys) === $createdKeys);
    check(!array_key_exists('keys', $saved) && !array_key_exists('oauth_clients', $saved));

    $saved = $mail->save(array_replace($request, ['revision'=>$saved['revision'], 'submission_enabled'=>false]));
    check($saved['submission_enabled'] === false);
    $saved = $mail->save(array_replace($request, ['revision'=>$saved['revision'], 'submission_enabled'=>true]));
    check($saved['submission_enabled'] === true);
    check(MailDesktopConfig::read($config, $uid)['submission_enabled'] === true);
    unlink($config);
    check(symlink($keys, $config));
    rejects(fn() => $mail->settings());
} finally {
    foreach ([$config, $keys, $directory.'/mail-cloud-admin.lock'] as $path) {
        if (is_file($path) || is_link($path)) unlink($path);
    }
    rmdir($directory);
}

echo "Mail setup helper contracts passed\n";
