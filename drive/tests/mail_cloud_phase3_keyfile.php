<?php
declare(strict_types=1);
foreach (['MailCredentialCipher','MailCredentialKeyring','MailCredentialKeyFile'] as $name) require_once __DIR__.'/../src/Mail/Accounts/'.$name.'.php';
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyFile;
function check(bool $ok):void {if (!$ok) throw new RuntimeException('Key file contract failed');}
function denied(callable $fn):void {$rejected=false;try{$fn();}catch(RuntimeException $e){$rejected=true;}check($rejected);}
// The CI home is trusted by the current runner; never use shared /tmp.
$dir=getenv('HOME').'/.mail-key-ci-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
$path=$dir.'/keys.json';
try {
    $key=base64_encode(random_bytes(32));
    file_put_contents($path,json_encode(['active'=>'ci','keys'=>['ci'=>$key]],JSON_THROW_ON_ERROR));
    chmod($path,0600);
    $uid=fileowner($path);
    $keys=MailCredentialKeyFile::read($path,$uid);
    $value=$keys->encrypt(1,2,'imap_password','synthetic-secret');
    check($keys->decrypt(1,2,'imap_password',$value)==='synthetic-secret');
    chmod($path,0644);denied(fn()=>MailCredentialKeyFile::read($path,$uid));
    chmod($path,0600);
    symlink($path,$dir.'/link.json');denied(fn()=>MailCredentialKeyFile::read($dir.'/link.json',$uid));unlink($dir.'/link.json');
    chmod($dir,0777);denied(fn()=>MailCredentialKeyFile::read($path,$uid));chmod($dir,0700);
    file_put_contents($path,'{}');denied(fn()=>MailCredentialKeyFile::read($path,$uid));
} finally {unlink($path);rmdir($dir);}
echo "Protected key file contract passed\n";
