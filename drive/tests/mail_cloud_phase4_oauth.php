<?php
declare(strict_types=1);
foreach (['MailOAuthRequest','MailOAuthState'] as $n) require_once __DIR__.'/../src/Mail/Setup/'.$n.'.php';
use ArcadeCloud\Drive\Mail\Setup\{MailOAuthRequest,MailOAuthState};
function check(bool $ok):void {if (!$ok) throw new RuntimeException('OAuth contract failed');}
function denied(callable $fn):void {$rejected=false;try{$fn();}catch(RuntimeException $e){$rejected=true;}check($rejected);}
$g=new MailOAuthRequest('gmail','synthetic-client','https://drive.example.org/mail/callback/google');
$m=new MailOAuthRequest('microsoft','synthetic-ms','https://drive.example.org/mail/callback/microsoft');
$o=new MailOAuthState();$s=[];
$url=$o->begin($s,$g,1,10,3,1000);parse_str(parse_url($url,PHP_URL_QUERY),$q);
check(parse_url($url,PHP_URL_HOST)==='accounts.google.com' && $q['code_challenge_method']==='S256' && $q['access_type']==='offline');
$p=$o->consume($s,$g,$q['state'],1,1001);
check($p['account_id']===10 && $p['revision']===3 && $p['owner_id']===1);
check(rtrim(strtr(base64_encode(hash('sha256',$p['verifier'],true)),'+/','-_'),'=')===$q['code_challenge']);
check(!str_contains($url,$p['verifier']));
denied(function()use(&$s,$o,$g,$q){$o->consume($s,$g,$q['state'],1,1002);});
foreach (['wrong-owner','wrong-provider','expired','wrong-state','wrong-client'] as $case) {
    $u=$o->begin($s,$g,1,10,3,1000);parse_str(parse_url($u,PHP_URL_QUERY),$v);
    $req=$case==='wrong-provider'?$m:($case==='wrong-client'?new MailOAuthRequest('gmail','other','https://drive.example.org/mail/callback/google'):$g);
    $owner=$case==='wrong-owner'?2:1;$now=$case==='expired'?1601:1001;
    $state=$case==='wrong-state'?str_repeat('A',43):$v['state'];
    denied(function()use(&$s,$o,$req,$state,$owner,$now){$o->consume($s,$req,$state,$owner,$now);});
    check($s===[]);
}
$u=$o->begin($s,$m,1,11,1,2000);parse_str(parse_url($u,PHP_URL_QUERY),$v);
check(parse_url($u,PHP_URL_HOST)==='login.microsoftonline.com' && str_contains($v['scope'],'offline_access'));
check($m->tokenEndpoint()==='https://login.microsoftonline.com/common/oauth2/v2.0/token');
denied(fn()=>new MailOAuthRequest('gmail','x','http://drive.example.org/callback'));
denied(fn()=>new MailOAuthRequest('gmail','x','https://drive.example.org/callback?redirect=elsewhere'));
echo "OAuth state, PKCE, provider binding and replay contracts passed\n";
