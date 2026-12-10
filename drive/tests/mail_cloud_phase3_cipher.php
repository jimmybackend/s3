<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Accounts/MailCredentialCipher.php';
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialCipher;
function check(bool $ok):void { if (!$ok) throw new RuntimeException('Credential contract failed'); }
function rejected(callable $fn):void { $ok=false;try{$fn();}catch(RuntimeException $e){$ok=true;}check($ok); }
$key=random_bytes(32);
$c=new MailCredentialCipher('ci-v1',$key);
$secret='synthetic-password';
$a=$c->encrypt(1,10,'imap_password',$secret);
$b=$c->encrypt(1,10,'imap_password',$secret);
check($a!==$b && !str_contains($a,$secret));
check($c->decrypt(1,10,'imap_password',$a)===$secret);
rejected(fn()=>$c->decrypt(2,10,'imap_password',$a));
rejected(fn()=>$c->decrypt(1,11,'imap_password',$a));
rejected(fn()=>$c->decrypt(1,10,'smtp_password',$a));
rejected(fn()=>(new MailCredentialCipher('ci-v1',random_bytes(32)))->decrypt(1,10,'imap_password',$a));
$p=explode('.',$a);$raw=base64_decode($p[2],true);$raw[30]=chr(ord($raw[30])^1);$p[2]=base64_encode($raw);
rejected(fn()=>$c->decrypt(1,10,'imap_password',implode('.',$p)));
rejected(fn()=>$c->encrypt(0,10,'imap_password',$secret));
rejected(fn()=>$c->encrypt(1,10,'unknown',$secret));
rejected(fn()=>serialize($c));
echo "Mail credential isolation contract passed\n";
