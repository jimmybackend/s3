<?php
declare(strict_types=1);
foreach (['MailOAuthRequest','MailOAuthHttpTransport','MailOAuthTokenClient'] as $n) require_once __DIR__.'/../src/Mail/Setup/'.$n.'.php';
use ArcadeCloud\Drive\Mail\Setup\{MailOAuthRequest,MailOAuthTokenClient};
function check(bool $ok):void {if (!$ok) throw new RuntimeException('Token contract failed');}
function denied(callable $fn):void {$ok=false;try{$fn();}catch(RuntimeException $e){$ok=true;}check($ok);}
$valid=['token_type'=>'Bearer','expires_in'=>3600,'access_token'=>'synthetic-access','refresh_token'=>'synthetic-refresh','scope'=>'https://mail.google.com/'];
$p=MailOAuthTokenClient::parseResponse(200,json_encode($valid),1000);
check($p['expires_at']===4600 && $p['refresh_token']==='synthetic-refresh');
unset($valid['refresh_token']);
$p=MailOAuthTokenClient::parseResponse(200,json_encode($valid),1000,'previous-refresh');
check($p['refresh_token']==='previous-refresh');
denied(fn()=>MailOAuthTokenClient::parseResponse(200,json_encode($valid),1000));
foreach ([302,400,401,429,500] as $status) denied(fn()=>MailOAuthTokenClient::parseResponse($status,json_encode($valid),1000,'old'));
foreach (['expires_in'=>0,'access_token'=>"bad\nvalue",'token_type'=>'Basic','refresh_token'=>null,'scope'=>[]] as $k=>$v) denied(fn()=>MailOAuthTokenClient::parseResponse(200,json_encode(array_replace($valid,[$k=>$v])),1000,'old'));
denied(fn()=>MailOAuthTokenClient::parseResponse(200,str_repeat('x',65537),1000,'old'));
denied(fn()=>MailOAuthTokenClient::parseResponse(200,'{',1000,'old'));
$client=new MailOAuthTokenClient(new MailOAuthRequest('gmail','test-client','https://drive.example.org/callback'),'synthetic-client-secret');
denied(fn()=>serialize($client));
denied(fn()=>$client->exchange('code','short',1000));
denied(fn()=>$client->refresh('',1000));
echo "OAuth token response and secret protection contracts passed\n";
