<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/MailLaunchPolicy.php';
require_once __DIR__.'/../src/Mail/MailDesktopLaunch.php';
require_once __DIR__.'/../src/Mail/Setup/MailDesktopConfig.php';
use ArcadeCloud\Drive\Mail\MailDesktopLaunch;
use ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig;
function check(bool $ok):void {if (!$ok) throw new RuntimeException('Desktop launch contract failed');}
function denied(callable $fn):void {try{$fn();}catch(RuntimeException){return;}throw new RuntimeException('Unsafe config accepted');}
$l=new MailDesktopLaunch();
$enabled=static fn()=>['schema_version'=>1,'enabled'=>true];
$disabled=static fn()=>['schema_version'=>1,'enabled'=>false];
$never=static function(){throw new LogicException('Unexpected account read');};
$calls=0;
check($l->resolve(1,$disabled,function()use(&$calls){$calls++;return [];})['state']==='disabled' && $calls===0);
check($l->resolve(1,static fn()=>throw new RuntimeException('No config'),$never)['state']==='unavailable');
check($l->resolve(1,$enabled,$never)['state']==='unavailable');
check($l->resolve(1,$enabled,static fn()=>[])['view']==='setup');
$row=['owner_id'=>1,'id'=>2,'email'=>'ci@example.org','provider'=>'custom','status'=>'pending','envelope'=>'must-not-leak'];
$r=$l->resolve(1,$enabled,static fn()=>[$row]);
check($r['view']==='accounts' && $r['accounts']===[['id'=>'2','revision'=>'1','email'=>'ci@example.org','provider'=>'custom','status'=>'pending']]);
$row['status']='ready';check($l->resolve(1,$enabled,static fn()=>[$row])['view']==='inbox');
$row['owner_id']=2;check($l->resolve(1,$enabled,static fn()=>[$row])['state']==='unavailable');
$dir=getenv('HOME').'/mail-desktop-config-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
$file=$dir.'/config.json';
try {
 file_put_contents($file,'{"schema_version":1,"enabled":false,"private":"discard"}');chmod($file,0600);
 $uid=fileowner($file);
 check(MailDesktopConfig::read($file,$uid)===['schema_version'=>1,'enabled'=>false]);
 file_put_contents($file,json_encode([
    'schema_version'=>1,'enabled'=>true,'runtime_enabled'=>true,'desktop_setup_enabled'=>false,
    'providers'=>['institutional'=>true],'institutional_entitlements'=>[1=>['one@example.org']]
 ],JSON_THROW_ON_ERROR));
 $runtime=MailDesktopConfig::read($file,$uid);
 check($runtime['runtime_enabled']===true && !isset($runtime['desktop_setup_enabled']));
 check($runtime['institutional_entitlements']===[1=>['one@example.org']]);
 chmod($file,0666);denied(fn()=>MailDesktopConfig::read($file,$uid));
 chmod($file,0600);
 symlink($file,$dir.'/link');denied(fn()=>MailDesktopConfig::read($dir.'/link',$uid));
 file_put_contents($file,'{"schema_version":1,"enabled":"true"}');denied(fn()=>MailDesktopConfig::read($file,$uid));
} finally {if(is_link($dir.'/link'))unlink($dir.'/link');unlink($file);rmdir($dir);}
echo "Desktop launch and config contracts passed\n";
