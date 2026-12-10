<?php
declare(strict_types=1);
if (getenv('MAIL_CLOUD_DB_CI')!=='YES') exit(2);
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
foreach (['MailCredentialCipher','MailCredentialRepository','MailAccountRepository'] as $name) require_once __DIR__.'/../src/Mail/Accounts/'.$name.'.php';
require_once __DIR__.'/../src/Mail/Setup/MailOAuthTokenRepository.php';
require_once __DIR__.'/../src/Mail/Setup/MailOAuthRefreshCoordinator.php';
use ArcadeCloud\Drive\Mail\Setup\MailOAuthRefreshCoordinator;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialCipher,MailCredentialRepository,MailAccountRepository};
use ArcadeCloud\Drive\Mail\Setup\MailOAuthTokenRepository;
function check(bool $ok):void {if (!$ok) throw new RuntimeException('OAuth database contract failed');}
function denied(callable $fn):void {$ok=false;try{$fn();}catch(RuntimeException $e){$ok=true;}check($ok);}
$db=new mysqli('127.0.0.1','mailci',getenv('MAIL_CLOUD_DB_PASSWORD'),'mailci',3306);
$db->query("CREATE TABLE Users(id INT NOT NULL PRIMARY KEY,userstatus ENUM('Activo','Inactivo') NOT NULL) ENGINE=InnoDB");
$db->query("INSERT INTO Users VALUES (1,'Activo'),(2,'Activo')");
foreach (['20261209_mail_cloud_accounts.sql','20261210_mail_cloud_oauth.sql'] as $file) {
 $db->multi_query(file_get_contents(__DIR__.'/../migrations/'.$file));
 do {if ($res=$db->store_result()) $res->free();} while ($db->more_results() && $db->next_result());
}
$a=new MailAccountRepository($db,1);$id=$a->createPending('ci@example.org','gmail');
$cipher=new MailCredentialCipher('ci',random_bytes(32));
$o=new MailOAuthTokenRepository($db,1,$cipher);$foreign=new MailOAuthTokenRepository($db,2,$cipher);
$c=new MailCredentialRepository($db,1,$cipher);
$t=['access_token'=>'access-one','refresh_token'=>'refresh-one','expires_at'=>4600,'scope'=>'https://mail.google.com/'];
denied(fn()=>$foreign->store($id,'gmail',1,0,$t,1000));
denied(fn()=>$o->store($id,'microsoft',1,0,$t,1000));
denied(fn()=>$o->store($id,'gmail',2,0,$t,1000));
check($o->metadata($id)===null);
check($o->store($id,'gmail',1,0,$t,1000)===1);
check($o->metadata($id)['expires_at']===4600 && $foreign->metadata($id)===null);
check($c->readForSetup($id,'oauth_access')==='access-one' && $c->readForSetup($id,'oauth_refresh')==='refresh-one');
denied(fn()=>$c->store($id,'oauth_access','bypass',1));
$t['access_token']='access-two';$t['refresh_token']='refresh-two';
denied(fn()=>$o->store($id,'gmail',1,0,$t,1000));
check($c->readForSetup($id,'oauth_access')==='access-one');
check($o->store($id,'gmail',1,1,$t,1000)===2);
check($c->readForSetup($id,'oauth_refresh')==='refresh-two' && $o->metadata($id)['generation']===2);
check($a->listAccounts()[0]['status']==='pending');
$refresh=new MailOAuthRefreshCoordinator($db,1,$cipher);
$db2=new mysqli('127.0.0.1','mailci',getenv('MAIL_CLOUD_DB_PASSWORD'),'mailci',3306);
$second=new MailOAuthRefreshCoordinator($db2,1,$cipher);
$never=static function():array {throw new RuntimeException('Unexpected provider call');};
check($refresh->coordinate($id,'gmail',1,1000,$never)['status']==='not_due');
$wrongOwner=new MailOAuthRefreshCoordinator($db,2,$cipher);
denied(fn()=>$wrongOwner->coordinate($id,'gmail',1,4500,$never));
denied(fn()=>$refresh->coordinate($id,'microsoft',1,4500,$never));
denied(fn()=>$refresh->coordinate($id,'gmail',2,4500,$never));
$calls=0;
$result=$refresh->coordinate($id,'gmail',1,4500,function(string $secret,int $now) use($second,$id,$never,&$calls):array {
    $calls++;
    check($secret==='refresh-two');
    check($second->coordinate($id,'gmail',1,$now,$never)['status']==='busy');
    return ['access_token'=>'access-three','refresh_token'=>'refresh-three','expires_at'=>$now+3600,'scope'=>null];
});
check($result===['status'=>'refreshed','generation'=>3] && $calls===1);
check($o->metadata($id)['granted_scope']==='https://mail.google.com/' && $c->readForSetup($id,'oauth_refresh')==='refresh-three');
check($second->coordinate($id,'gmail',1,4500,$never)['status']==='not_due');
denied(fn()=>$refresh->coordinate($id,'gmail',1,8100,static function():array {throw new RuntimeException('Simulated provider failure');}));
check($second->coordinate($id,'gmail',1,4500,$never)['status']==='not_due');
$db2->close();
check($a->disable($id));denied(fn()=>$o->store($id,'gmail',1,3,$t,1000));
check($o->metadata($id)===null);
$db->query('DELETE FROM Users WHERE id=1');
check((int)$db->query('SELECT COUNT(*) FROM MailCloudOAuthMetadata')->fetch_row()[0]===0);
echo "Atomic OAuth token pair and metadata contracts passed\n";
