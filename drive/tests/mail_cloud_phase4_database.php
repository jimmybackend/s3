<?php
declare(strict_types=1);
if (getenv('MAIL_CLOUD_DB_CI')!=='YES') exit(2);
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
foreach (['MailCredentialCipher','MailCredentialRepository','MailAccountRepository'] as $name) require_once __DIR__.'/../src/Mail/Accounts/'.$name.'.php';
require_once __DIR__.'/../src/Mail/Setup/MailOAuthTokenRepository.php';
require_once __DIR__.'/../src/Mail/Setup/MailCloudSchemaMigrationService.php';
use ArcadeCloud\Drive\Mail\Setup\MailCloudSchemaMigrationService;
require_once __DIR__.'/../src/Mail/Accounts/MailEndpointRepository.php';
require_once __DIR__.'/../src/Mail/Accounts/MailAccountResetRepository.php';
require_once __DIR__.'/../src/Mail/Transport/MailEndpoint.php';
require_once __DIR__.'/../src/Mail/Setup/MailSetupAvailability.php';
require_once __DIR__.'/../src/Mail/Setup/MailCustomAccountSetup.php';
require_once __DIR__.'/../src/Mail/Setup/MailInstitutionalAccountSetup.php';
require_once __DIR__.'/../src/Mail/Setup/MailPasswordSetupVerification.php';
use ArcadeCloud\Drive\Mail\Setup\MailPasswordSetupVerification;
foreach (['MailOAuthRequest','MailOAuthState','MailOAuthSetupAuthorization'] as $class) require_once __DIR__.'/../src/Mail/Setup/'.$class.'.php';
use ArcadeCloud\Drive\Mail\Setup\{MailOAuthRequest,MailOAuthSetupAuthorization};
use ArcadeCloud\Drive\Mail\Setup\MailInstitutionalAccountSetup;
use ArcadeCloud\Drive\Mail\Setup\{MailCustomAccountSetup,MailSetupAvailability};
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use ArcadeCloud\Drive\Mail\Accounts\MailEndpointRepository;
require_once __DIR__.'/../src/Mail/Setup/MailOAuthAccountLock.php';
require_once __DIR__.'/../src/Mail/Setup/MailOAuthExchangeCoordinator.php';
use ArcadeCloud\Drive\Mail\Setup\MailOAuthExchangeCoordinator;
require_once __DIR__.'/../src/Mail/Setup/MailOAuthRefreshCoordinator.php';
use ArcadeCloud\Drive\Mail\Setup\MailOAuthRefreshCoordinator;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialCipher,MailCredentialRepository,MailAccountRepository};
use ArcadeCloud\Drive\Mail\Setup\MailOAuthTokenRepository;
function check(bool $ok):void {if (!$ok) throw new RuntimeException('OAuth database contract failed');}
function denied(callable $fn):void {$ok=false;try{$fn();}catch(RuntimeException $e){$ok=true;}check($ok);}
$db=new mysqli('127.0.0.1','mailci',getenv('MAIL_CLOUD_DB_PASSWORD'),'mailci',3306);
$db->query("CREATE TABLE Users(id INT NOT NULL PRIMARY KEY,userstatus ENUM('Activo','Inactivo') NOT NULL) ENGINE=InnoDB");
$db->query("INSERT INTO Users VALUES (1,'Activo'),(2,'Activo')");
$migration = new MailCloudSchemaMigrationService($db);
check(!$migration->isReady());
$migration->reconcile();
check($migration->isReady());
$a=new MailAccountRepository($db,1);$id=$a->createPending('ci@example.org','gmail');
$migration->reconcile();
check((int) $a->listAccounts()[0]['id'] === $id);
// Simulate a partial rollout in the disposable CI database.
$db->query('DROP TABLE MailCloudContacts');
check(!$migration->isReady());
$migration->reconcile();
check($migration->isReady());
check(count($a->listAccounts()) === 1);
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
$availability=new MailSetupAvailability(['schema_version'=>1,'enabled'=>true,'providers'=>['custom'=>true]]);
$setup=new MailCustomAccountSetup($db,1,$cipher,$availability);
$off=new MailCustomAccountSetup($db,1,$cipher,new MailSetupAvailability([]));
$imap=new MailEndpoint('imap.example.org',993,'imap','implicit_tls');
$smtp=new MailEndpoint('smtp.example.org',587,'smtp','starttls');
denied(fn()=>$off->create('disabled@example.org',$imap,'incoming','password-a',$smtp,'outgoing','password-b'));
denied(fn()=>$setup->create('wrong@example.org',$smtp,'incoming','password-a',$imap,'outgoing','password-b'));
$custom=$setup->create('custom@example.org',$imap,'incoming','password-a',$smtp,'outgoing','password-b');
check($c->readForSetup($custom,'imap_password')==='password-a' && $c->readForSetup($custom,'smtp_password')==='password-b');
$ep=new MailEndpointRepository($db,1);
check(count($ep->listEndpoints($custom))===2);
denied(fn()=>$setup->create('custom@example.org',$imap,'incoming','password-c',$smtp,'outgoing','password-d'));
check($c->readForSetup($custom,'smtp_password')==='password-b');
// Inject a disposable database failure after the first credential has been inserted.
$db->query("CREATE TRIGGER mail_ci_fail_smtp BEFORE INSERT ON MailCloudCredentials FOR EACH ROW BEGIN IF NEW.purpose='smtp_password' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'; END IF; END");
denied(fn()=>$setup->create('rollback@example.org',$imap,'incoming','password-a',$smtp,'outgoing','password-b'));
$db->query('DROP TRIGGER mail_ci_fail_smtp');
check((int)$db->query("SELECT COUNT(*) FROM MailCloudAccounts WHERE email='rollback@example.org'")->fetch_row()[0]===0);
check(count($a->listAccounts())===2);
$institutional=new MailInstitutionalAccountSetup($db,1,$cipher,$availability,['existing@example.org']);
$unentitled=new MailInstitutionalAccountSetup($db,2,$cipher,$availability,[]);
$disabledInstitutional=new MailInstitutionalAccountSetup($db,1,$cipher,new MailSetupAvailability([]),['existing@example.org']);
denied(fn()=>$disabledInstitutional->adopt('existing@example.org','password'));
denied(fn()=>$unentitled->adopt('existing@example.org','password'));
denied(fn()=>$institutional->adopt('another@example.org','password'));
denied(fn()=>$institutional->adopt('Existing@example.org','password'));
$institutionalId=$institutional->adopt('existing@EXAMPLE.ORG','synthetic-mail-password');
check($c->readForSetup($institutionalId,'imap_password')==='synthetic-mail-password');
denied(fn()=>$c->readForSetup($institutionalId,'smtp_password'));
check($ep->listEndpoints($institutionalId)===[]);
denied(fn()=>$institutional->adopt('existing@example.org','duplicate'));
$accounts=$a->listAccounts();
check(count($accounts)===3 && $accounts[2]['status']==='pending' && $accounts[2]['provider']==='institutional');
check((int)$db->query("SELECT COUNT(*) FROM MailCloudCredentials WHERE account_id=".$institutionalId)->fetch_row()[0]===1);
$oauthAvailability=new MailSetupAvailability(['schema_version'=>1,'enabled'=>true,'providers'=>['google_oauth'=>true,'microsoft_oauth'=>true]]);
$gate=new MailOAuthSetupAuthorization($db,1,$oauthAvailability);
$foreignGate=new MailOAuthSetupAuthorization($db,2,$oauthAvailability);
$disabledGate=new MailOAuthSetupAuthorization($db,1,new MailSetupAvailability([]));
$request=new MailOAuthRequest('gmail','synthetic-client','https://drive.example.org/oauth/gmail');
$oauthId=$a->createPending('oauth@example.org','gmail');
$session=[];
denied(function()use($foreignGate,&$session,$request,$oauthId){$foreignGate->begin($session,$request,$oauthId,1,1000);});
denied(function()use($disabledGate,&$session,$request,$oauthId){$disabledGate->begin($session,$request,$oauthId,1,1000);});
denied(function()use($gate,&$session,$request,$oauthId){$gate->begin($session,$request,$oauthId,2,1000);});
denied(function()use($gate,&$session,$request,$custom){$gate->begin($session,$request,$custom,1,1000);});
$url=$gate->begin($session,$request,$oauthId,1,1000);
parse_str(parse_url($url,PHP_URL_QUERY),$params);
$context=$gate->consume($session,$request,$params['state'],1001);
check($context['email']==='oauth@example.org' && $context['generation']===0 && $context['account_id']===$oauthId);
denied(function()use($gate,&$session,$request,$params){$gate->consume($session,$request,$params['state'],1001);});
$url=$gate->begin($session,$request,$oauthId,1,1000);
parse_str(parse_url($url,PHP_URL_QUERY),$params);
check($o->store($oauthId,'gmail',1,0,$t,1000)===1);
denied(function()use($gate,&$session,$request,$params){$gate->consume($session,$request,$params['state'],1001);});
$url=$gate->begin($session,$request,$oauthId,1,1000);
parse_str(parse_url($url,PHP_URL_QUERY),$params);
check($a->disable($oauthId));
denied(function()use($gate,&$session,$request,$params){$gate->consume($session,$request,$params['state'],1001);});
$exchangeId=$a->createPending('exchange@example.org','gmail');
$url=$gate->begin($session,$request,$exchangeId,1,1000);
parse_str(parse_url($url,PHP_URL_QUERY),$params);
$ctx=$gate->consume($session,$request,$params['state'],1001);
$coordinator=new MailOAuthExchangeCoordinator($db,1,$cipher,$oauthAvailability);
$fake=static fn(string $v,int $now):array=>['access_token'=>'exchange-access','refresh_token'=>'exchange-refresh','expires_at'=>$now+3600,'scope'=>'https://mail.google.com/'];
$probe=static function(string $provider,string $email,string $token):void {check($provider==='gmail' && $email==='exchange@example.org' && $token==='exchange-access');};
denied(fn()=>$coordinator->coordinate($request,$ctx,1001,$fake,static function():void {throw new RuntimeException('Probe denied');}));
check($o->metadata($exchangeId)===null);
denied(fn()=>$coordinator->coordinate($request,$ctx,1001,static fn()=>['access_token'=>'x','refresh_token'=>'y','expires_at'=>4600,'scope'=>'openid'],$probe));
check($o->metadata($exchangeId)===null);
check($coordinator->coordinate($request,$ctx,1001,$fake,$probe)===['status'=>'verified_pending','generation'=>1]);
check($c->readForSetup($exchangeId,'oauth_access')==='exchange-access');
denied(fn()=>$coordinator->coordinate($request,$ctx,1001,$fake,$probe));
$verify=new MailPasswordSetupVerification($db,1,$cipher,$availability);
$foreignVerify=new MailPasswordSetupVerification($db,2,$cipher,$availability);
$neverProbe=static function():void {throw new LogicException('Unexpected probe');};
denied(fn()=>$foreignVerify->coordinate($custom,1,[],$neverProbe));
denied(fn()=>$verify->coordinate($custom,2,[],$neverProbe));
denied(fn()=>$verify->coordinate($institutionalId,1,[],$neverProbe));
$seen=[];
$result=$verify->coordinate($custom,1,[],function(string $provider,string $email,string $protocol,?MailEndpoint $endpoint,string $identity,string $secret)use(&$seen):void {
 check($provider==='custom' && $email==='custom@example.org');
 check($endpoint->host===($protocol==='imap'?'imap.example.org':'smtp.example.org'));
 check($identity===($protocol==='imap'?'incoming':'outgoing'));
 check($secret===($protocol==='imap'?'password-a':'password-b'));
 $seen[]=$protocol;
});
check($seen===['imap','smtp'] && $result===['status'=>'verified_pending','imap'=>true,'smtp_auth'=>true]);
$result=$verify->coordinate($institutionalId,1,['existing@example.org'],static function(string $provider,string $email,string $protocol,?MailEndpoint $endpoint,string $identity,string $secret):void {
 check($provider==='institutional' && $protocol==='imap' && $endpoint===null && $identity===$email && $secret==='synthetic-mail-password');
});
check($result===['status'=>'verified_pending','imap'=>true,'smtp_auth'=>false]);
denied(fn()=>$verify->coordinate($custom,1,[],function()use($c,$custom):void {$c->store($custom,'imap_password','changed',1);}));
// Editing keeps the account ID, rejects stale/foreign revisions and rolls back on failure.
$otherSetup=new MailCustomAccountSetup($db,2,$cipher,$availability);
$newImap=new MailEndpoint('imap.titan.email',993,'imap','implicit_tls');
$newSmtp=new MailEndpoint('smtp.titan.email',465,'smtp','implicit_tls');
denied(fn()=>$otherSetup->edit($custom,1,$newImap,'incoming','new-a',$newSmtp,'outgoing','new-b'));
$db->query("CREATE TRIGGER mail_ci_fail_edit BEFORE INSERT ON MailCloudCredentials FOR EACH ROW BEGIN IF NEW.purpose='smtp_password' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic failure'; END IF; END");
denied(fn()=>$setup->edit($custom,1,$newImap,'incoming','new-a',$newSmtp,'outgoing','new-b'));
$db->query('DROP TRIGGER mail_ci_fail_edit');
check($ep->listEndpoints($custom)[0]['host']==='imap.example.org');
$setup->edit($custom,1,$newImap,'incoming','new-a',$newSmtp,'outgoing','new-b');
check($ep->listEndpoints($custom)[0]['host']==='imap.titan.email');
check($c->readForSetup($custom,'smtp_password')==='new-b');
denied(fn()=>$setup->edit($custom,1,$imap,'incoming','old-a',$smtp,'outgoing','old-b'));
check($a->disable($custom));
denied(fn()=>$verify->coordinate($custom,1,[],$neverProbe));
// Desktop OAuth registration and retry: disposable database, no provider traffic.
require_once __DIR__.'/../src/Mail/Setup/MailOAuthDesktopAccount.php';
$desktop=new \ArcadeCloud\Drive\Mail\Setup\MailOAuthDesktopAccount($db,1);
$otherDesktop=new \ArcadeCloud\Drive\Mail\Setup\MailOAuthDesktopAccount($db,2);
$desktopAccount=$desktop->resolve('desktop@EXAMPLE.ORG','gmail');
check($desktopAccount['revision']===1);
check($desktop->resolve('desktop@example.org','gmail')===$desktopAccount);
denied(fn()=>$desktop->resolve('desktop@example.org','microsoft'));
denied(fn()=>$desktop->resolve('existing@example.org','gmail'));
$otherAccount=$otherDesktop->resolve('desktop@example.org','gmail');
check($otherAccount['id']!==$desktopAccount['id']);
denied(function()use($foreignGate,&$session,$request,$desktopAccount){$foreignGate->begin($session,$request,$desktopAccount['id'],1,1000);});
foreach (['gmail','microsoft'] as $provider) {
    $target=$desktop->resolve($provider.'-desktop@example.org',$provider);
    $req=new MailOAuthRequest($provider,'synthetic-client','https://drive.example.org/mail/oauth-callback.php');
    $url=$gate->begin($session,$req,$target['id'],$target['revision'],1000);
    parse_str(parse_url($url,PHP_URL_QUERY),$params);
    $ctx=$gate->consume($session,$req,$params['state'],1001);
    check(!isset($session['mail_oauth_pending_v1']) && $ctx['provider']===$provider);
    denied(function()use($gate,&$session,$req,$params){$gate->consume($session,$req,$params['state'],1001);});
    $scope=$provider==='gmail'?'https://mail.google.com/':'https://outlook.office.com/IMAP.AccessAsUser.All https://outlook.office.com/SMTP.Send';
    $exchange=static fn(string $verifier,int $now):array=>['access_token'=>'desktop-access','refresh_token'=>'desktop-refresh','expires_at'=>$now+3600,'scope'=>$scope];
    $checkProbe=static function(string $p,string $email,string $token)use($provider):void {check($p===$provider && $email===$provider.'-desktop@example.org' && $token==='desktop-access');};
    check($coordinator->coordinate($req,$ctx,1001,$exchange,$checkProbe)===['status'=>'verified_pending','generation'=>1]);
    check($desktop->resolve($provider.'-desktop@example.org',$provider)===$target);
    check($o->metadata($target['id'])['generation']===1);
    denied(fn()=>$coordinator->coordinate($req,$ctx,1001,$exchange,$checkProbe));
}
check($a->disable($desktopAccount['id']));
denied(fn()=>$desktop->resolve('desktop@example.org','gmail'));
$db->query("UPDATE Users SET userstatus='Inactivo' WHERE id=2");
denied(fn()=>$otherDesktop->resolve('desktop@example.org','gmail'));
$db->query('DELETE FROM Users WHERE id=2');
$db->query('DELETE FROM Users WHERE id=1');
check((int)$db->query('SELECT COUNT(*) FROM MailCloudOAuthMetadata')->fetch_row()[0]===0);
echo "Atomic OAuth token pair and metadata contracts passed\n";


// Phase 6 admission policy: trusted metadata fixture, no network access.
require_once __DIR__.'/../src/Mail/Setup/MailInstitutionalEntitlements.php';
require_once __DIR__.'/../src/Mail/Accounts/MailRuntimeAdmission.php';
$runtimeConfig=['schema_version'=>1,'enabled'=>true,'runtime_enabled'=>true,'desktop_setup_enabled'=>true,
    'providers'=>['custom'=>true,'institutional'=>true,'google_oauth'=>true,'microsoft_oauth'=>true],
    'institutional_entitlements'=>[1=>['existing@example.org']]];
$admission=new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeAdmission($runtimeConfig,1);
$runtimeAccount=['id'=>1,'owner_id'=>1,'config_revision'=>1,'status'=>'ready','provider'=>'custom','email'=>'custom@example.org'];
$admission->requireImap($runtimeAccount,null,1000);
foreach (['owner_id'=>2,'status'=>'pending','config_revision'=>0,'provider'=>'unknown'] as $field=>$value)
    denied(fn()=>$admission->requireImap(array_replace($runtimeAccount,[$field=>$value]),null,1000));
foreach (['pending','disabled','reauth_required'] as $status)
    denied(fn()=>$admission->requireImap(array_replace($runtimeAccount,['status'=>$status]),null,1000));
$offRuntime=new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeAdmission(array_replace($runtimeConfig,['runtime_enabled'=>false]),1);
denied(fn()=>$offRuntime->requireImap($runtimeAccount,null,1000));
$institutionalRuntime=array_replace($runtimeAccount,['provider'=>'institutional','email'=>'existing@example.org']);
$admission->requireImap($institutionalRuntime,null,1000);
(new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeAdmission(
    array_replace($runtimeConfig, ['desktop_setup_enabled'=>false]), 1
))->requireImap($institutionalRuntime, null, 1000);
denied(fn()=>$admission->requireImap(array_replace($institutionalRuntime,['email'=>'unassigned@example.org']),null,1000));
$revoked=new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeAdmission(array_replace($runtimeConfig,['institutional_entitlements'=>[]]),1);
denied(fn()=>$revoked->requireImap($institutionalRuntime,null,1000));
$oauthRuntime=array_replace($runtimeAccount,['provider'=>'gmail']);
$runtimeToken=['generation'=>1,'expires_at'=>4600,'granted_scope'=>'https://mail.google.com/'];
$admission->requireImap($oauthRuntime,$runtimeToken,1000);
denied(fn()=>$admission->requireImap($oauthRuntime,null,1000));
foreach (['generation'=>0,'expires_at'=>1120,'granted_scope'=>'openid'] as $field=>$value)
    denied(fn()=>$admission->requireImap($oauthRuntime,array_replace($runtimeToken,[$field=>$value]),1000));
denied(fn()=>$admission->requireImap($runtimeAccount,$runtimeToken,1000));
echo "Mail runtime admission policy contracts passed\n";


// Runtime database snapshot integration. Explicit ready fixture only in disposable CI.
require_once __DIR__.'/../src/Mail/Accounts/MailRuntimeSnapshotRepository.php';
$db->query("INSERT INTO Users VALUES (1,'Activo'),(2,'Activo')");
$fixture=$setup->create('runtime@example.org',$imap,'incoming','runtime-password',$smtp,'outgoing','runtime-smtp');
$snapshot=new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeSnapshotRepository($db,1);
$otherSnapshot=new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeSnapshotRepository($db,2);
denied(fn()=>$snapshot->imap($fixture,1));
// Test fixture is not an application activation path.
$db->query("UPDATE MailCloudAccounts SET status='ready' WHERE owner_id=1 AND id=".(int)$fixture);
$row=$snapshot->imap($fixture,1);
check($row['id']===$fixture && $row['owner_id']===1 && $row['config_revision']===1);
check($row['purpose']==='imap_password' && $row['host']==='imap.example.org' && $row['port']===993);
check($row['login_identity']==='incoming' && $row['generation']===null);
check($row['envelope']!=='runtime-password' && $cipher->decrypt(1,$fixture,'imap_password',$row['envelope'])==='runtime-password');
$admission->requireImap($row,null,1000);
denied(fn()=>$otherSnapshot->imap($fixture,1));
denied(fn()=>$snapshot->imap($fixture,2));
$db->query("UPDATE Users SET userstatus='Inactivo' WHERE id=1");
denied(fn()=>$snapshot->imap($fixture,1));
$db->query("UPDATE Users SET userstatus='Activo' WHERE id=1");
check($a->disable($fixture));
denied(fn()=>$snapshot->imap($fixture,1));
$oauthFixture=$a->createPending('runtime-oauth@example.org','gmail');
check($o->store($oauthFixture,'gmail',1,0,['access_token'=>'runtime-access','refresh_token'=>'runtime-refresh','expires_at'=>4600,'scope'=>'https://mail.google.com/'],1000)===1);
denied(fn()=>$snapshot->imap($oauthFixture,1));
$db->query("UPDATE MailCloudAccounts SET status='ready' WHERE owner_id=1 AND id=".(int)$oauthFixture);
$row=$snapshot->imap($oauthFixture,1);
check($row['purpose']==='oauth_access' && $row['generation']===1 && $row['expires_at']===4600 && $row['host']===null);
check($cipher->decrypt(1,$oauthFixture,'oauth_access',$row['envelope'])==='runtime-access');
$admission->requireImap($row,$row,1000);
denied(fn()=>$admission->requireImap($row,$row,4500));
$db->query("DELETE FROM MailCloudCredentials WHERE owner_id=1 AND account_id=".(int)$oauthFixture." AND purpose='oauth_access'");
denied(fn()=>$snapshot->imap($oauthFixture,1));
$db->query('DELETE FROM Users WHERE id IN (1,2)');
echo "Mail runtime snapshot database contracts passed\n";


// IMAP activation: synthetic probes and disposable database only.
require_once __DIR__.'/../src/Mail/Setup/MailImapActivation.php';
$db->query("INSERT INTO Users VALUES (1,'Activo'),(2,'Activo')");
$activation=new \ArcadeCloud\Drive\Mail\Setup\MailImapActivation($db,1,$cipher);
$foreignActivation=new \ArcadeCloud\Drive\Mail\Setup\MailImapActivation($db,2,$cipher);
$load=static fn():array=>$runtimeConfig;
$fixture=$setup->create('activate@example.org',$imap,'incoming','activate-password',$smtp,'outgoing','activate-smtp');
$neverActivate=static function():void {throw new LogicException('Unexpected network probe');};
denied(fn()=>$foreignActivation->coordinate($fixture,1,$load,$neverActivate));
denied(fn()=>$activation->coordinate($fixture,2,$load,$neverActivate));
denied(fn()=>$activation->coordinate($fixture,1,static fn()=>array_replace($runtimeConfig,['runtime_enabled'=>false]),$neverActivate));
denied(fn()=>$activation->coordinate($fixture,1,$load,static function():void {throw new RuntimeException('Synthetic authentication failure');}));
check($snapshot->pendingImap($fixture,1)['status']==='pending');
denied(fn()=>$activation->coordinate($fixture,1,$load,function()use($c,$fixture):void {$c->store($fixture,'imap_password','changed',1);}));
check($snapshot->pendingImap($fixture,1)['status']==='pending');
$reads=0;
$changingConfig=function()use(&$reads,$runtimeConfig):array {return array_replace($runtimeConfig,['runtime_enabled'=>++$reads===1]);};
denied(fn()=>$activation->coordinate($fixture,1,$changingConfig,static function():void {}));
check($snapshot->pendingImap($fixture,1)['status']==='pending');
$activation->coordinate($fixture,1,$load,static function(string $provider,?MailEndpoint $endpoint,string $identity,string $secret):void {
    check($provider==='custom' && $endpoint->host==='imap.example.org' && $identity==='incoming' && $secret==='changed');
});
check($snapshot->imap($fixture,1)['status']==='ready');
denied(fn()=>$activation->coordinate($fixture,1,$load,$neverActivate));
$race=$setup->create('activation-race@example.org',$imap,'incoming','password',$smtp,'outgoing','password');
denied(fn()=>$activation->coordinate($race,1,$load,function()use($a,$race):void {check($a->disable($race));}));
denied(fn()=>$snapshot->imap($race,1));
$inst=$institutional->adopt('existing@example.org','institutional-password');
denied(fn()=>$activation->coordinate($inst,1,static fn()=>array_replace($runtimeConfig,['institutional_entitlements'=>[]]),$neverActivate));
$activation->coordinate($inst,1,$load,static function(string $provider,?MailEndpoint $endpoint,string $identity,string $secret):void {
    check($provider==='institutional' && $endpoint===null && $identity==='existing@example.org' && $secret==='institutional-password');
});
check($snapshot->imap($inst,1)['status']==='ready');
$db->query('DELETE FROM Users WHERE id IN (1,2)');
echo "IMAP activation contracts passed\n";


// OAuth activation: real database, synthetic provider probes.
require_once __DIR__.'/../src/Mail/Setup/MailProviderCatalog.php';
$db->query("INSERT INTO Users VALUES (1,'Activo'),(2,'Activo')");
foreach (['gmail','microsoft'] as $provider) {
    $id=$a->createPending('activation-'.$provider.'@example.org',$provider);
    $now=time();
    $scope=$provider==='gmail'?'https://mail.google.com/':'https://outlook.office.com/IMAP.AccessAsUser.All https://outlook.office.com/SMTP.Send';
    $token=['access_token'=>'activation-access','refresh_token'=>'activation-refresh','expires_at'=>$now+3600,'scope'=>$scope];
    check($o->store($id,$provider,1,0,$token,$now)===1);
    $expectedHost=$provider==='gmail'?'imap.gmail.com':'outlook.office365.com';
    denied(fn()=>$foreignActivation->coordinate($id,1,$load,$neverActivate));
    denied(fn()=>$activation->coordinate($id,1,$load,static function():void {throw new RuntimeException('Synthetic OAuth rejection');}));
    check($snapshot->pendingImap($id,1)['status']==='pending');
    $activation->coordinate($id,1,$load,static function(string $actual,?MailEndpoint $endpoint,string $identity,string $secret)use($provider,$expectedHost):void {
        check($actual===$provider && $endpoint->host===$expectedHost && $endpoint->port===993);
        check($identity==='activation-'.$provider.'@example.org' && $secret==='activation-access');
    });
    check($snapshot->imap($id,1)['status']==='ready');
    denied(fn()=>$activation->coordinate($id,1,$load,$neverActivate));

    require_once __DIR__.'/../src/Mail/Setup/MailOAuthDesktopProfile.php';
    $runtimeOAuthConfig = array_replace($runtimeConfig, [
        'desktop_setup_enabled'=>false,
        'oauth_clients'=>[$provider=>['client_id'=>'synthetic','redirect_uri'=>'https://example.org/mail/oauth-callback.php']],
    ]);
    $loadOAuth = static fn(): array => $runtimeOAuthConfig;
    $future = $now + 3500;
    $neverRefresh = static function (): never { throw new LogicException('Unexpected provider call'); };
    check($refresh->coordinateRuntime($id, 1, $now, $loadOAuth, $neverRefresh) === ['status'=>'not_due']);
    denied(fn()=>$refresh->coordinateRuntime($id, 2, $future, $loadOAuth, $neverRefresh));
    denied(fn()=>(new MailOAuthRefreshCoordinator($db,2,$cipher))->coordinateRuntime($id,1,$future,$loadOAuth,$neverRefresh));
    denied(fn()=>$refresh->coordinateRuntime($id, 1, $future,
        static fn()=>array_replace($runtimeOAuthConfig,['runtime_enabled'=>false]), $neverRefresh));
    denied(fn()=>$refresh->coordinateRuntime($id, 1, $future, $loadOAuth, static fn()=>[
        'access_token'=>'bad-scope-access','refresh_token'=>'bad-scope-refresh','expires_at'=>$future+3600,'scope'=>'openid'
    ]));
    check($snapshot->imap($id,1)['generation']===1);

    $result = $refresh->coordinateRuntime($id, 1, $future, $loadOAuth,
        static function (MailOAuthRequest $profile, string $secret, int $clock) use ($provider): array {
            check($profile->provider()===$provider && $secret==='activation-refresh');
            return ['access_token'=>'renewed-access','refresh_token'=>'rotated-refresh','expires_at'=>$clock+3600,'scope'=>null];
        });
    check($result===['status'=>'refreshed','generation'=>2]);
    $renewed = $snapshot->imap($id,1);
    check($renewed['status']==='ready' && $renewed['granted_scope']===$scope);
    check($cipher->decrypt(1,$id,'oauth_access',$renewed['envelope'])==='renewed-access');
    check($refresh->coordinateRuntime($id,1,$future,$loadOAuth,$neverRefresh)===['status'=>'not_due']);

    denied(fn()=>$refresh->coordinateRuntime($id, 1, $future+3500, $loadOAuth, static function () use ($a, $id, $future, $scope): array {
        check($a->disable($id));
        return ['access_token'=>'revoked-access','refresh_token'=>'revoked-refresh','expires_at'=>$future+7200,'scope'=>$scope];
    }));
    denied(fn()=>$snapshot->imap($id,1));
}
$id=$a->createPending('activation-expired@example.org','gmail');
$now=time();
check($o->store($id,'gmail',1,0,['access_token'=>'expired-soon','refresh_token'=>'refresh','expires_at'=>$now+60,'scope'=>'https://mail.google.com/'],$now)===1);
denied(fn()=>$activation->coordinate($id,1,$load,$neverActivate));
$id=$a->createPending('activation-scope@example.org','gmail');
check($o->store($id,'gmail',1,0,['access_token'=>'wrong-scope','refresh_token'=>'refresh','expires_at'=>$now+3600,'scope'=>'openid'],$now)===1);
denied(fn()=>$activation->coordinate($id,1,$load,$neverActivate));
$db->query('DELETE FROM Users WHERE id IN (1,2)');
echo "OAuth IMAP activation contracts passed\n";


// Runtime reads: real database, synthetic authenticated transport; no network.
require_once __DIR__.'/../src/Mail/Transport/ImapTransport.php';
require_once __DIR__.'/../src/Mail/Accounts/MailRuntimeImap.php';
$db->query("INSERT INTO Users VALUES (1,'Activo'),(2,'Activo')");
$fixture=$setup->create('read-runtime@example.org',$imap,'incoming','runtime-password',$smtp,'outgoing','runtime-smtp');
$runtime=new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeImap($db,1,$cipher);
$foreignRuntime=new \ArcadeCloud\Drive\Mail\Accounts\MailRuntimeImap($db,2,$cipher);
$transport=new class implements \ArcadeCloud\Drive\Mail\Transport\ImapTransport {
    public int $closed=0;
    public int $reads=0;
    public function folders():array {$this->reads++;return [['name'=>'INBOX','flags'=>[],'delimiter'=>'/']];}
    public function summaries(string $mailbox,?int $beforeUid,int $limit):array {$this->reads++;return [['uid'=>12,'uid_validity'=>1,'flags'=>[],'size'=>100]];}
    public function summaryPage(string $mailbox, ?int $beforeUid, ?int $uidValidity, int $limit, string $search = '', string $filter = 'all'): array
    {
        return ['uid_validity'=>1,'messages'=>$this->summaries($mailbox,$beforeUid,$limit),'next_before_uid'=>null];
    }
    public function fetchRaw(string $mailbox,int $uidValidity,int $uid,mixed $destination,int $maxBytes):void {throw new LogicException('Unexpected body fetch');}
    public function close():void {$this->closed++;}
};
$operation=static fn($session):array=>$session->folders();
$neverConnect=static function():never {throw new LogicException('Unexpected connection');};
denied(fn()=>$runtime->coordinate($fixture,1,$load,$neverConnect,$operation));
$activation->coordinate($fixture,1,$load,static function():void {});
$connect=static function(string $provider,MailEndpoint $endpoint,string $mode,string $identity,string $secret)use($transport) {
    check($provider==='custom' && $endpoint->host==='imap.example.org' && $mode==='password' && $identity==='incoming' && $secret==='runtime-password');
    return $transport;
};
denied(fn()=>$foreignRuntime->coordinate($fixture,1,$load,$neverConnect,$operation));
denied(fn()=>$runtime->coordinate($fixture,2,$load,$neverConnect,$operation));
denied(fn()=>$runtime->coordinate($fixture,1,static fn()=>array_replace($runtimeConfig,['runtime_enabled'=>false]),$neverConnect,$operation));
check($runtime->coordinate($fixture,1,$load,$connect,$operation)[0]['name']==='INBOX');
check($transport->closed===1 && $transport->reads===1);
denied(fn()=>$runtime->coordinate($fixture,1,$load,$connect,static function():array {throw new RuntimeException('Synthetic read failure');}));
check($transport->closed===2);
denied(fn()=>$runtime->coordinate($fixture,1,$load,$connect,function($session)use($a,$fixture):array {
    check($a->disable($fixture));return $session->folders();
}));
check($transport->closed===3 && $transport->reads===2);
denied(fn()=>$runtime->coordinate($fixture,1,$load,$neverConnect,$operation));
$db->query('DELETE FROM Users WHERE id IN (1,2)');
echo "Authorized IMAP runtime contracts passed\n";


// Per-owner exclusion across sessions and two slots shared by the Drive database.
require_once __DIR__.'/../src/Mail/MailRuntimeCapacity.php';
$capacity = new \ArcadeCloud\Drive\Mail\MailRuntimeCapacity($db);
$db2 = new mysqli('127.0.0.1','mailci',getenv('MAIL_CLOUD_DB_PASSWORD'),'mailci',3306);
$db3 = new mysqli('127.0.0.1','mailci',getenv('MAIL_CLOUD_DB_PASSWORD'),'mailci',3306);
$otherCapacity = new \ArcadeCloud\Drive\Mail\MailRuntimeCapacity($db2);
$thirdCapacity = new \ArcadeCloud\Drive\Mail\MailRuntimeCapacity($db3);
$neverWork = static function (): never { throw new LogicException('Mailbox work bypassed its limit'); };
try {
    check($capacity->run(1, function () use ($otherCapacity,$thirdCapacity,$neverWork): array {
        denied(fn()=>$otherCapacity->run(1,$neverWork));
        return $otherCapacity->run(2,function () use ($thirdCapacity,$neverWork): array {
            denied(fn()=>$thirdCapacity->run(3,$neverWork));
            throw new RuntimeException('Simulated request failure');
        });
    }) === []);
} catch (RuntimeException $error) {
    check($error->getMessage() === 'Simulated request failure');
}
check($thirdCapacity->run(1,static fn():array=>['available'=>true]) === ['available'=>true]);
$db2->close();
$db3->close();
echo "Mail runtime capacity contracts passed\n";

// SMTP authorization and exactly one durable submission claim across DB connections.
foreach (['MailMimeComposer','MailSmtpAdmission','MailSubmissionRepository','MailSendCoordinator','MailDraftRepository','MailComposePreferencesRepository'] as $class) {
    require_once __DIR__.'/../src/Mail/Submission/'.$class.'.php';
}
$db->query("INSERT INTO Users VALUES (1,'Activo'),(2,'Activo')");
$outboundId = $setup->create('sender@example.org',$imap,'incoming','imap-password',$smtp,'sender@example.org','smtp-password');
$activation->coordinate($outboundId,1,$load,static function (): void {});
$outbound = $snapshot->smtp($outboundId,1);
check($outbound['purpose']==='smtp_password' && $outbound['host']===$smtp->host);
$submitConfig = ['schema_version'=>1,'enabled'=>true,'submission_enabled'=>true,'providers'=>['custom'=>true]];
$admit = new \ArcadeCloud\Drive\Mail\Submission\MailSmtpAdmission($submitConfig,1);
check($admit->authorize($outbound,time())->host===$smtp->host);
denied(fn()=>$admit->authorize(array_replace($outbound,['email'=>'other@example.org']),time()));
denied(fn()=>(new \ArcadeCloud\Drive\Mail\Submission\MailSmtpAdmission($runtimeConfig,1))->authorize($outbound,time()));
$db2 = new mysqli('127.0.0.1','mailci',getenv('MAIL_CLOUD_DB_PASSWORD'),'mailci',3306);
$journal = new \ArcadeCloud\Drive\Mail\Submission\MailSubmissionRepository($db,1);
$secondJournal = new \ArcadeCloud\Drive\Mail\Submission\MailSubmissionRepository($db2,1);
$foreignJournal = new \ArcadeCloud\Drive\Mail\Submission\MailSubmissionRepository($db2,2);
$sender = new \ArcadeCloud\Drive\Mail\Submission\MailSendCoordinator($journal);
$secondSender = new \ArcadeCloud\Drive\Mail\Submission\MailSendCoordinator($secondJournal);
$id = str_repeat('a',32);
$hash = hash('sha256','synthetic message');
$neverSubmit = static function (): never { throw new LogicException('Duplicate SMTP submission'); };
$receipt = $sender->send($id,$outboundId,1,$hash,static function () use ($secondSender,$id,$outboundId,$hash,$neverSubmit): array {
    check($secondSender->send($id,$outboundId,1,$hash,$neverSubmit)===['outcome'=>'submitting']);
    return ['outcome'=>'accepted','accepted_recipients'=>['one@example.org'],
        'rejected_recipients'=>[['recipient'=>'two@example.org','code'=>550]]];
});
check($receipt['outcome']==='accepted' && count($receipt['rejected_recipients'])===1);
check($secondSender->send($id,$outboundId,1,$hash,$neverSubmit)===$receipt);
check($foreignJournal->status($id)===null);
denied(fn()=>$foreignJournal->claim($id,$outboundId,1,$hash));
denied(fn()=>$sender->send($id,$outboundId,1,hash('sha256','changed message'),$neverSubmit));
$ambiguous = str_repeat('b',32);
check($sender->send($ambiguous,$outboundId,1,$hash,static function (): never { throw new RuntimeException('No SMTP completion'); })['outcome']==='unknown');
check($secondSender->send($ambiguous,$outboundId,1,$hash,$neverSubmit)['outcome']==='unknown');
$withCopy = str_repeat('e',32);
$copyResult = $sender->send($withCopy,$outboundId,1,$hash,static fn():array=>[
    'outcome'=>'accepted','accepted_recipients'=>['one@example.org'],'rejected_recipients'=>[],
],static function () use ($journal,$withCopy): string {
    check($journal->status($withCopy)['sent_copy']==='pending');
    return 'stored';
}, static function () use ($journal,$withCopy): array {
    check($journal->status($withCopy)['drive_copy'] === ['status'=>'pending']);
    return ['id'=>'42'];
});
check($copyResult['sent_copy']==='stored');
check($copyResult['drive_copy']===['status'=>'stored','catalog_id'=>'42']);
check($journal->status($withCopy)===$copyResult);
check($secondSender->send($withCopy,$outboundId,1,$hash,$neverSubmit,null,$neverSubmit)===$copyResult);
$withoutDrive = str_repeat('f',32);
$delivery = $sender->send($withoutDrive,$outboundId,1,$hash,static fn():array=>[
    'outcome'=>'accepted','accepted_recipients'=>['one@example.org'],'rejected_recipients'=>[],
], static fn(): string => 'stored', static function (): never {
    throw new RuntimeException('Simulated S3 failure');
});
check($delivery['outcome']==='accepted' && $delivery['sent_copy']==='stored');
check($delivery['drive_copy']===['status'=>'unavailable']);
$drafts = new \ArcadeCloud\Drive\Mail\Submission\MailDraftRepository($db,1);
$otherDrafts = new \ArcadeCloud\Drive\Mail\Submission\MailDraftRepository($db2,2);
$draftId = str_repeat('d',32);
check($drafts->save($draftId,$outboundId,1,0,['subject'=>'Borrador inicial'])===['id'=>$draftId,'version'=>1]);
check($drafts->load($draftId)['fields']['subject']==='Borrador inicial');
denied(fn()=>$otherDrafts->load($draftId));
denied(fn()=>$otherDrafts->save($draftId,$outboundId,1,1,['subject'=>'Cambio de otro usuario']));
check($drafts->save($draftId,$outboundId,1,1,['subject'=>'Otro título'])['version']===2);
denied(fn()=>$drafts->save($draftId,$outboundId,1,1,['subject'=>'Edición antigua']));
check($drafts->listing()[0]['subject']==='Otro título');
check($journal->claim($draftId,$outboundId,1,$hash)['outcome']==='submitting');
denied(fn()=>$drafts->load($draftId));
denied(fn()=>$drafts->save($draftId,$outboundId,1,2,['subject'=>'Después del envío']));

$retryId = str_repeat('9',32);
$drafts->save($retryId, $outboundId, 1, 0, ['subject'=>'Mensaje rechazado']);
$retry = $sender->send($retryId, $outboundId, 1, $hash, static fn(): array => [
    'outcome'=>'rejected','accepted_recipients'=>[],'rejected_recipients'=>[],
]);
check($retry['outcome'] === 'rejected' && $retry['draft_id'] !== $retryId);
check($drafts->load($retry['draft_id'])['fields']['subject'] === 'Mensaje rechazado');
check($secondSender->send($retryId, $outboundId, 1, $hash, $neverSubmit) === $retry);
denied(fn()=>$otherDrafts->load($retry['draft_id']));

$preferences = new \ArcadeCloud\Drive\Mail\Submission\MailComposePreferencesRepository($db,1);
$otherPreferences = new \ArcadeCloud\Drive\Mail\Submission\MailComposePreferencesRepository($db2,2);
check($preferences->signature($outboundId,1)==='');
check($preferences->saveSignature($outboundId,1,'Campus Vida Plena')==='Campus Vida Plena');
denied(fn()=>$otherPreferences->signature($outboundId,1));
denied(fn()=>$preferences->saveSignature($outboundId,2,'Cambio obsoleto'));
$preferences->saveContact('Profesor@example.org','Profesor');
check($preferences->contacts()===[['email'=>'Profesor@example.org','display_name'=>'Profesor']]);
check($otherPreferences->contacts()===[]);
$preferences->saveContact('Temporal@example.org','Temporal');
check(!$otherPreferences->deleteContact('Temporal@example.org'));
$otherPreferences->editContact('Temporal@example.org','Intruso@example.org','Intruso');
check($otherPreferences->contacts()===[]);
$preferences->editContact('Temporal@example.org','Nuevo@example.org','Nuevo');
check(in_array(['email'=>'Nuevo@example.org','display_name'=>'Nuevo'], $preferences->contacts(), true));
check($preferences->deleteContact('Nuevo@example.org'));
check(!$preferences->deleteContact('Nuevo@example.org'));
check($preferences->contacts()===[['email'=>'Profesor@example.org','display_name'=>'Profesor']]);
require_once __DIR__.'/../src/Mail/Archive/MailArchiveObjectRepository.php';
$archive = new \ArcadeCloud\Drive\Mail\Archive\MailArchiveObjectRepository($db,1);
$concurrentArchive = new \ArcadeCloud\Drive\Mail\Archive\MailArchiveObjectRepository($db2,1);
$foreignArchive = new \ArcadeCloud\Drive\Mail\Archive\MailArchiveObjectRepository($db2,2);
$archiveId = hash('sha256','synthetic mailbox identity',true);
$archiveHash = hash('sha256','message bytes',true);
$route = 'Data/Email/';
$firstName = 'f_0000000000000001-Correo.eml';
$secondName = 'f_0000000000000002-Correo.eml';
check($archive->reserve($outboundId,1,$archiveId,$archiveHash,$route,$firstName,8,12)['new']===true);
check($concurrentArchive->reserve($outboundId,1,$archiveId,$archiveHash,$route,$secondName,8,12)['object_name']===$firstName);
check($concurrentArchive->reserve($outboundId,1,$archiveId,$archiveHash,$route,$secondName,8,12)['new']===false);
denied(fn()=>$foreignArchive->reserve($outboundId,1,$archiveId,$archiveHash,$route,$firstName,8,12));
denied(fn()=>$archive->reserve($outboundId,1,hash('sha256','other identity',true),$archiveHash,$route,$secondName,5,12));
denied(fn()=>$archive->reserve($outboundId,1,$archiveId,hash('sha256','different bytes',true),$route,$firstName,8,12));
$archive->complete($outboundId,$archiveId,31);
$archive->complete($outboundId,$archiveId,31);
check((int)$concurrentArchive->reserve($outboundId,1,$archiveId,$archiveHash,$route,$secondName,8,12)['catalog_id']===31);
if (is_file(__DIR__.'/../../vendor/autoload.php')) {
    require_once __DIR__.'/../../vendor/autoload.php';
    require_once __DIR__.'/../src/Storage/StorageObjectNameCodec.php';
    require_once __DIR__.'/../src/Upload/UploadCatalogRepository.php';
    require_once __DIR__.'/../src/Upload/SingleUploadService.php';
    $schema = file_get_contents(__DIR__.'/../../adbbmis1_Cloud.sql');
    foreach (['FileS3','FederationModerationBlocks'] as $table) {
        check(preg_match('/CREATE TABLE IF NOT EXISTS \x60?'.$table.'\x60? \(.+?\) ENGINE=InnoDB[^;]*;/s',$schema,$ddl)===1);
        $db->query(str_replace('utf8mb4_0900_ai_ci','utf8mb4_unicode_ci',$ddl[0]));
    }
    $mock = new \Aws\MockHandler();
    $s3 = new \Aws\S3\S3Client(['region'=>'us-east-1','version'=>'latest','credentials'=>['key'=>'fixture','secret'=>'fixture'],'handler'=>$mock]);
    $catalog = new \ArcadeCloud\Drive\Upload\UploadCatalogRepository($db);
    $codec = new \ArcadeCloud\Drive\Storage\StorageObjectNameCodec();
    $uploader = new \ArcadeCloud\Drive\Upload\SingleUploadService($s3,'isolated-mail-fixture',$catalog,$codec);
    $eml = tmpfile();
    try {
        fwrite($eml,'message bytes');
        fflush($eml);
        $filename = stream_get_meta_data($eml)['uri'];
        $copy = 'Correo-77-42.eml';
        $reserved = $codec->createFileObjectName($copy);
        $mock->append(new \Aws\Result());
        $first = $uploader->upload($filename,$copy,$route,1,'application/octet-stream',13,'fixture','mail',$reserved);
        check($mock->getLastCommand()['IfNoneMatch']==='*');
        check($mock->getLastCommand()['Key']===$route.$reserved);
        $mock->append(
            new \Aws\S3\Exception\S3Exception('Object already exists',new \Aws\Command('PutObject'),['response'=>new \GuzzleHttp\Psr7\Response(412)]),
            new \Aws\Result(['ContentLength'=>13,'Metadata'=>['arcadecloud-sha256'=>hash('sha256','message bytes')]])
        );
        $again = $uploader->upload($filename,$copy,$route,1,'application/octet-stream',13,'fixture','mail',$reserved);
        check($again['id']===$first['id']);
        check((int)$db->query('SELECT COUNT(*) FROM FileS3')->fetch_row()[0]===1);
        check($catalog->findActiveObject(2,$route,$reserved)===null);
        require_once __DIR__.'/../src/Mail/Archive/MailHistoryIndex.php';
        $history = new \ArcadeCloud\Drive\Mail\Archive\MailHistoryIndex($db, 1);
        $foreignHistory = new \ArcadeCloud\Drive\Mail\Archive\MailHistoryIndex($db2, 2);
        $historyIdentity = hash('sha256', 'eml history fixture', true);
        $archive->reserve($outboundId, 1, $historyIdentity, hash('sha256', 'message bytes', true), $route, $reserved, 13, 1024);
        $archive->complete($outboundId, $historyIdentity, $first['id']);
        $history->record($outboundId, $historyIdentity, $first['id'], 'received', ['INBOX',77,42],
            ['subject'=>'Copia original','from'=>'sender@example.org']);
        $history->record($outboundId, $historyIdentity, $first['id'], 'received', ['INBOX',77,42], []);
        $entries = $history->page(null)['messages'];
        check(count($entries) === 1 && $entries[0]['subject'] === 'Copia original');
        check($history->page($first['id'])['messages'] === []);
        check($foreignHistory->page(null)['messages'] === [] && $foreignHistory->reference($first['id']) === null);
        check($history->reference($first['id'])['object_name'] === $reserved);
        check($history->containsMessage($outboundId, 'INBOX', 77, 42));
        check(!$history->containsMessage($outboundId, 'INBOX', 78, 42));
        check(!$foreignHistory->containsMessage($outboundId, 'INBOX', 77, 42));
        $db->query("UPDATE FileS3 SET AccessType='secure' WHERE id_=".(int)$first['id']);
        check($history->page(null)['messages'] === []);
        check(!$history->containsMessage($outboundId, 'INBOX', 77, 42));
        require_once __DIR__.'/../src/Mail/Archive/MailLocalRetentionRepository.php';
        $retention = new \ArcadeCloud\Drive\Mail\Archive\MailLocalRetentionRepository($db);
        check($retention->candidate(1, $outboundId, 30) === null);
        $db->query("UPDATE FileS3 SET AccessType='normal' WHERE id_=".(int)$first['id']);
        $db->query("UPDATE MailCloudAccounts SET provider='institutional' WHERE id=".(int)$outboundId);
        $db->query("UPDATE MailCloudHistory SET archived_at=DATE_SUB(NOW(), INTERVAL 31 DAY) WHERE catalog_id=".(int)$first['id']);
        check($retention->candidate(2, $outboundId, 30) === null);
        check((int)$history->latestReceipt($outboundId, 0)['catalog_id'] === $first['id']);
        check($history->latestReceipt($outboundId, $first['id']) === null);
        check($foreignHistory->latestReceipt($outboundId, 0) === null);
        $candidate = $retention->candidate(1, $outboundId, 30);
        check((int)$candidate['uid'] === 42 && (int)$candidate['uid_validity'] === 77);
        $retention->journal(1, $outboundId, $candidate, 'fixture-version', 'prepared');
        check($history->reference($first['id'])['version_id'] === 'fixture-version');
        check($retention->candidate(1, $outboundId, 30) !== null);
        $retention->journal(1, $outboundId, $candidate, 'fixture-version', 'removed');
        check($retention->candidate(1, $outboundId, 30) === null);
        $db->query("UPDATE MailCloudAccounts SET provider='custom' WHERE id=".(int)$outboundId);

        $sentName = 'Enviado.eml';
        $sentObject = $codec->createFileObjectName($sentName);
        $mock->append(new \Aws\Result());
        $sent = $uploader->upload($filename, $sentName, $route, 1, 'message/rfc822', 13, 'fixture', 'mail', $sentObject);
        $sentSource = hash('sha256', 'sent history fixture', true);
        $archive->reserve($outboundId, 1, $sentSource, hash('sha256', 'message bytes', true), $route, $sentObject, 13, 1024);
        $archive->complete($outboundId, $sentSource, $sent['id']);
        $history->record($outboundId, $sentSource, $sent['id'], 'sent', ['Submission',0,0], ['subject'=>'Enviado']);
        check(array_column($history->page(null, $outboundId)['messages'], 'catalog_id') === [(string)$sent['id']]);
        check($history->page($sent['id'], $outboundId)['messages'] === []);
        check($foreignHistory->page(null, $outboundId)['messages'] === []);



    } finally {
        fclose($eml);
    }
    require_once __DIR__.'/../src/Mail/Archive/MailBackupObjectReader.php';
    $pending = new \ArcadeCloud\Drive\Mail\Archive\MailBackupObjectReader($s3, 'isolated-mail-fixture');
    $copyStream = tmpfile();
    try {
        $mock->append(
            new \Aws\S3\Exception\S3Exception('Missing', new \Aws\Command('GetObject'), [
                'response'=>new \GuzzleHttp\Psr7\Response(404),
            ]),
            new \Aws\Result(['ContentLength'=>3, 'Body'=>\GuzzleHttp\Psr7\Utils::streamFor('abc')]),
            new \Aws\Result(['ContentLength'=>4, 'Body'=>\GuzzleHttp\Psr7\Utils::streamFor('abcd')])
        );
        check(!$pending->read('fixture', $copyStream, 3));
        check($pending->read('fixture', $copyStream, 3));
        check($mock->getLastCommand()['Range'] === 'bytes=0-3');
        rewind($copyStream);
        check(stream_get_contents($copyStream) === 'abc');
        denied(fn()=>$pending->read('fixture', $copyStream, 3));
    } finally {
        fclose($copyStream);
    }
    echo "Archive upload and reconciliation passed with MariaDB and a simulated S3 service\n";
}
require_once __DIR__.'/../src/Mail/Archive/MailScheduledArchivePreferences.php';
require_once __DIR__.'/../src/Mail/Archive/MailArchiveJobRepository.php';
$automatic = new \ArcadeCloud\Drive\Mail\Archive\MailScheduledArchivePreferences($db, 1);
$foreignAutomatic = new \ArcadeCloud\Drive\Mail\Archive\MailScheduledArchivePreferences($db2, 2);
$jobs = new \ArcadeCloud\Drive\Mail\Archive\MailArchiveJobRepository($db);
check($automatic->read($outboundId, 1) === ['received'=>false, 'sent'=>false, 'attachments'=>false, 'periodic_backup'=>false, 'backup_interval_hours'=>168]);
$jobs->seed();
check($jobs->next() === null);
denied(fn()=>$foreignAutomatic->save($outboundId, 1, true, true));
denied(fn()=>$automatic->save($outboundId, 2, true, true));
check($automatic->save($outboundId, 1, true, true) === ['received'=>true, 'sent'=>true, 'attachments'=>false, 'periodic_backup'=>false, 'backup_interval_hours'=>168]);
$jobs->seed();
check($jobs->next()['direction'] === 'received');
check((int)$jobs->due(1, $outboundId, 'received')['last_uid'] === 0);
check($jobs->due(2, $outboundId, 'received') === null);
$jobs->record(1, $outboundId, 'received', 'INBOX', 77, 42, 0);
check($jobs->coversUpcomingMessage(1, $outboundId, 'INBOX', 77, 43));
check(!$jobs->coversUpcomingMessage(2, $outboundId, 'INBOX', 77, 43));
check(!$jobs->coversUpcomingMessage(1, $outboundId, 'INBOX', 77, 42));
check(!$jobs->coversUpcomingMessage(1, $outboundId, 'INBOX', 78, 43));
$jobs->seed();
check((int)$jobs->due(1, $outboundId, 'received')['last_uid'] === 42);
$jobs->record(1, $outboundId, 'received', null, null, null, 15);
check($jobs->due(1, $outboundId, 'received') === null);
check(!$jobs->wakeReceipt(1, $outboundId)); // Custom IMAP can only use the periodic worker.
check(!$jobs->wakeReceipt(2, $outboundId));
$db->query("UPDATE MailCloudAccounts SET provider='institutional' WHERE id=".(int)$outboundId);
check($jobs->wakeReceipt(1, $outboundId));
check((int)$jobs->due(1, $outboundId, 'received')['last_uid'] === 42);
$jobs->record(1, $outboundId, 'received', null, null, null, 15);
$db->query("UPDATE MailCloudAccounts SET provider='custom' WHERE id=".(int)$outboundId);

check($jobs->next()['direction'] === 'sent');
$automatic->save($outboundId, 1, false, false);
check($jobs->next() === null);
$mandatory = new \ArcadeCloud\Drive\Mail\Archive\MailArchiveJobRepository($db, false, false, true);
$mandatory->seed();
check($mandatory->next() !== null);
$attachmentJobs = new \ArcadeCloud\Drive\Mail\Archive\MailArchiveJobRepository($db, true);
$attachmentJobs->seed();
check($attachmentJobs->next() === null);
check($automatic->save($outboundId, 1, false, false, true) === ['received'=>false, 'sent'=>false, 'attachments'=>true, 'periodic_backup'=>false, 'backup_interval_hours'=>168]);
check($automatic->save($outboundId, 1, false, false)['attachments'] === true);
$attachmentJobs->seed();
check($jobs->next() === null);
check($attachmentJobs->next()['direction'] === 'received');
$attachmentJobs->record(1, $outboundId, 'received', 'INBOX', 77, 41, 0, 3);
check((int)$attachmentJobs->due(1, $outboundId, 'received')['part_offset'] === 3);
check((int)$attachmentJobs->due(1, $outboundId, 'received')['last_uid'] === 41);
$automatic->save($outboundId, 1, false, false, false);
check($attachmentJobs->next() === null);
$backupJobs = new \ArcadeCloud\Drive\Mail\Archive\MailArchiveJobRepository($db, false, true);
$backupJobs->seed();
check($backupJobs->next() === null);
denied(fn()=>$automatic->save($outboundId, 1, false, false, false, true, 25));
check($automatic->save($outboundId, 1, false, false, false, true, 24)['periodic_backup']);
$backupJobs->seed();
check((int)$backupJobs->due(1, $outboundId, 'received')['backup_interval_hours'] === 24);
$backupJobs->record(1, $outboundId, 'received', 'INBOX', 77, 91, 1440);
check($backupJobs->due(1, $outboundId, 'received') === null);
check($automatic->save($outboundId, 1, false, false, null, null, 168)['periodic_backup']);
check((int)$backupJobs->due(1, $outboundId, 'received')['last_uid'] === 91);
check((int)$backupJobs->due(1, $outboundId, 'received')['backup_interval_hours'] === 168);
$automatic->save($outboundId, 1, false, false, null, false, null);
check($backupJobs->next() === null);



check($a->disable($outboundId));
denied(fn()=>$sender->send(str_repeat('c',32),$outboundId,1,$hash,$neverSubmit));
$foreignAccounts = new MailAccountRepository($db2, 2);
check(!$foreignAccounts->remove($outboundId));
check($a->remove($outboundId) && !$a->remove($outboundId));
if (isset($sent, $history)) {
    check($history->reference($sent['id']) !== null);
    check(array_column($history->page(null, $outboundId)['messages'], 'catalog_id') === [(string)$sent['id']]);
    check($catalog->findActiveObject(1, $route, $sentObject) !== null);
}
check((int)$db->query('SELECT COUNT(*) FROM MailCloudArchiveObjects WHERE account_id=' . $outboundId)->fetch_row()[0] >= 1);
foreach (['MailCloudCredentials', 'MailCloudEndpoints', 'MailCloudDrafts', 'MailCloudSignatures', 'MailCloudSubmissions', 'MailCloudArchiveJobs', 'MailCloudAttachmentJobs', 'MailCloudBackupJobs'] as $table) {
    check((int)$db->query("SELECT COUNT(*) FROM $table WHERE account_id=" . $outboundId)->fetch_row()[0] === 0);
}
check($preferences->contacts() === [['email'=>'Profesor@example.org','display_name'=>'Profesor']]);
$reconnected = $setup->create('sender@example.org',$imap,'incoming','imap-password',$smtp,'sender@example.org','smtp-password');
check($reconnected !== $outboundId);

$db->query('DELETE FROM Users WHERE id IN (1,2)');
$db2->close();
echo "Mail SMTP admission and durable deduplication contracts passed\n";
