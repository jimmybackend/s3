<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Archive/MailBackupCipher.php';
require_once __DIR__.'/../src/Mail/Accounts/MailCredentialCipher.php';
require_once __DIR__.'/../src/Mail/Accounts/MailCredentialKeyring.php';

use ArcadeCloud\Drive\Mail\Archive\MailBackupCipher;

function check(bool $condition): void
{
    if (!$condition) throw new RuntimeException('Mail backup contract failed.');
}

function stream(string $data = ''): mixed
{
    $output = fopen('php://temp','w+b');
    fwrite($output,$data);
    rewind($output);
    return $output;
}

$cipher = new MailBackupCipher();
$identity = hash('sha256','synthetic account and message identity',true);
$root = random_bytes(32);
$keys = new \ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring('new',['new'=>$root,'old'=>$root]);
$key = $keys->backupKey(1,14);
check($key === $keys->backupKey(1,14,'new'));
check($key !== $keys->backupKey(1,14,'old'));
check($key !== $keys->backupKey(2,14));
check($key !== $keys->backupKey(1,15));
$plain = "From: ci@example.org\r\nSubject: Backup validation\r\n\r\n".str_repeat('fixture', 30000);
$source = stream($plain);
$encrypted = stream();
check($cipher->encrypt($source,$encrypted,$identity,$key)===strlen($plain));
rewind($encrypted);
$bytes = stream_get_contents($encrypted);
check(strlen($bytes) === $cipher->encodedSize(strlen($plain)));
check(!str_contains($bytes,'Backup validation'));
$restored = stream();
rewind($encrypted);
check($cipher->restore($encrypted,$restored,$identity,$key)===strlen($plain));
rewind($restored);
check(stream_get_contents($restored)===$plain);
foreach ([
    [substr($bytes,0,-1),$identity,$key],
    [$bytes.'extra',$identity,$key],
    [$bytes,random_bytes(32),$key],
    [$bytes,$identity,random_bytes(32)],
] as [$damage,$scope,$candidate]) {
    $input = stream($damage);
    $output = stream();
    try {
        $cipher->restore($input,$output,$scope,$candidate);
        throw new LogicException('Unauthenticated mail backup restored.');
    } catch (RuntimeException) {
        check(ftell($output)===0);
    } finally {
        fclose($input);
        fclose($output);
    }
}
fclose($source);
fclose($encrypted);
fclose($restored);
echo "Encrypted mail backup round trip, truncation and scope rejection contracts passed\n";
