<?php
declare(strict_types=1);
foreach (['MailEndpoint','InstitutionalImapConnector'] as $n) require_once __DIR__.'/../src/Mail/Transport/'.$n.'.php';
foreach (['MailProviderCatalog','MailSetupAvailability'] as $n) require_once __DIR__.'/../src/Mail/Setup/'.$n.'.php';
use ArcadeCloud\Drive\Mail\Setup\{MailProviderCatalog,MailSetupAvailability};
function check(bool $ok):void {if (!$ok) throw new RuntimeException('Provider contract failed');}
$c=new MailProviderCatalog();
$i=$c->profile('institutional');
check($i['connector']==='institutional' && $i['smtp']===null && $i['smtp_enabled']===false);
$g=$c->profile('gmail');$m=$c->profile('microsoft','work');
check($g['auth']==='oauth2' && $g['imap']->host==='imap.gmail.com' && $g['smtp']->port===587);
check($m['auth']==='oauth2' && $m['smtp']->security==='starttls');
check($c->profile('custom')['editable']===true);
try {$c->profile('gmail','arbitrary');throw new RuntimeException('Unexpected profile');} catch(InvalidArgumentException $e){}
$config=json_decode(file_get_contents(__DIR__.'/../config/mail-cloud.json.example'),true,16,JSON_THROW_ON_ERROR);
foreach (['institutional','custom','gmail','microsoft'] as $p) check(!(new MailSetupAvailability($config))->available($p));
$config['enabled']=true;$config['providers']['custom']=true;
check((new MailSetupAvailability($config))->available('custom'));
check(!(new MailSetupAvailability($config))->available('gmail'));
$config['providers']['google_oauth']='true';
check(!(new MailSetupAvailability($config))->available('gmail'));
echo "Mail provider profile and disabled configuration contracts passed\n";
