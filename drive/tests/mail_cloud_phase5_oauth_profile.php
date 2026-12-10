<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Setup/MailOAuthRequest.php';
require_once __DIR__.'/../src/Mail/Setup/MailSetupAvailability.php';
require_once __DIR__.'/../src/Mail/Setup/MailOAuthDesktopProfile.php';
use ArcadeCloud\Drive\Mail\Setup\MailOAuthDesktopProfile as Profile;
function denied(callable $fn):void {try{$fn();}catch(RuntimeException){return;}throw new RuntimeException('Unsafe OAuth profile accepted');}
$config=['schema_version'=>1,'enabled'=>true,'desktop_setup_enabled'=>true,'desktop_oauth_enabled'=>true,'providers'=>['google_oauth'=>true,'microsoft_oauth'=>true],'oauth_clients'=>['gmail'=>['client_id'=>'synthetic','redirect_uri'=>'https://example.org/mail/oauth-callback.php'],'microsoft'=>['client_id'=>'synthetic','redirect_uri'=>'https://example.org/drive/mail/oauth-callback.php']]];
foreach (['gmail','microsoft'] as $provider) if(Profile::request($config,$provider)->provider()!==$provider)throw new RuntimeException('Provider mismatch');
denied(fn()=>Profile::request(array_replace($config,['desktop_oauth_enabled'=>false]),'gmail'));
denied(fn()=>Profile::request($config,'custom'));
$config['oauth_clients']['gmail']['redirect_uri']='https://example.org/other.php';
denied(fn()=>Profile::request($config,'gmail'));
echo "OAuth desktop profile contract passed\n";
