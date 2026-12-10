<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Setup/MailOAuthRequest.php';
require_once __DIR__.'/../src/Mail/Setup/MailOAuthTokenClient.php';
require_once __DIR__.'/../src/Mail/Setup/MailOAuthClientSecretFile.php';
use ArcadeCloud\Drive\Mail\Setup\{MailOAuthRequest,MailOAuthClientSecretFile};
function denied(callable $f):void {try{$f();}catch(RuntimeException){return;}throw new RuntimeException('Unsafe OAuth secret accepted');}
$req=new MailOAuthRequest('gmail','synthetic-client','https://example.org/mail/oauth-callback.php');
$dir=getenv('HOME').'/mail-oauth-fixture-'.bin2hex(random_bytes(8));mkdir($dir,0700);$path=$dir.'/secret.json';
try {
    file_put_contents($path,json_encode(['gmail'=>['client_id'=>'synthetic-client','client_secret'=>'synthetic-secret']]));chmod($path,0600);
    $uid=fileowner($path);
    if (!MailOAuthClientSecretFile::read($path,$uid,$req)->matches($req)) throw new RuntimeException('OAuth client mismatch');
    denied(fn()=>MailOAuthClientSecretFile::read($path,$uid,new MailOAuthRequest('gmail','wrong','https://example.org/mail/oauth-callback.php')));
    chmod($path,0644);denied(fn()=>MailOAuthClientSecretFile::read($path,$uid,$req));chmod($path,0600);
    symlink($path,$dir.'/link');denied(fn()=>MailOAuthClientSecretFile::read($dir.'/link',$uid,$req));
} finally {if(is_link($dir.'/link'))unlink($dir.'/link');unlink($path);rmdir($dir);}
echo "OAuth secret file contract passed\n";
