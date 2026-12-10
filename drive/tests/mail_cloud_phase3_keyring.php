<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Accounts/MailCredentialCipher.php';
require_once __DIR__.'/../src/Mail/Accounts/MailCredentialKeyring.php';
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring;
function check(bool $ok):void {if (!$ok) throw new RuntimeException('Keyring contract failed');}
function denied(callable $fn):void {$rejected=false;try{$fn();}catch(RuntimeException $e){$rejected=true;}check($rejected);}
$old=random_bytes(32);$new=random_bytes(32);
$initial=new MailCredentialKeyring('old',['old'=>$old]);
$before=$initial->encrypt(1,10,'imap_password','synthetic-secret');
$rotated=new MailCredentialKeyring('new',['old'=>$old,'new'=>$new]);
check($rotated->decrypt(1,10,'imap_password',$before)==='synthetic-secret');
$after=$rotated->reencrypt(1,10,'imap_password',$before);
check(str_starts_with($after,'v1.new.') && $after!==$before);
$final=new MailCredentialKeyring('new',['new'=>$new]);
check($final->decrypt(1,10,'imap_password',$after)==='synthetic-secret');
denied(fn()=>$final->decrypt(1,10,'imap_password',$before));
denied(fn()=>$rotated->reencrypt(2,10,'imap_password',$before));
denied(fn()=>$rotated->reencrypt(1,11,'imap_password',$before));
denied(fn()=>$rotated->reencrypt(1,10,'smtp_password',$before));
denied(fn()=>new MailCredentialKeyring('missing',['old'=>$old]));
denied(fn()=>serialize($rotated));
echo "Mail credential keyring contract passed\n";
