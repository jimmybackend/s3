<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Transport/MailEndpoint.php';
require_once __DIR__.'/../src/Mail/Setup/MailCustomSetupInput.php';
require_once __DIR__.'/../src/Mail/Setup/MailSetupHttpGuard.php';
require_once __DIR__.'/../src/Mail/Transport/ImapTransport.php';
require_once __DIR__.'/../src/Mail/Transport/ReadOnlyImapSession.php';
require_once __DIR__.'/../src/Mail/Transport/WritableImapSession.php';
require_once __DIR__.'/../src/Mail/MailInboxRequest.php';
use ArcadeCloud\Drive\Mail\MailInboxRequest;
use ArcadeCloud\Drive\Mail\Setup\{MailCustomSetupInput,MailSetupHttpGuard};
function denied(callable $fn):void {try{$fn();}catch(RuntimeException|InvalidArgumentException){return;}throw new RuntimeException('Invalid request accepted');}
$data=['email'=>'ci@example.org','imap_host'=>'imap.example.org','imap_port'=>993,'imap_security'=>'implicit_tls','imap_login'=>'incoming','imap_password'=>'synthetic-a','smtp_host'=>'smtp.example.org','smtp_port'=>587,'smtp_security'=>'starttls','smtp_login'=>'outgoing','smtp_password'=>'synthetic-b'];
$p=MailCustomSetupInput::parse($data);
if ($p['imap']->port!==993 || $p['smtp']->port!==587 || $p['smtp_password']!=='synthetic-b') throw new RuntimeException('Invalid parsed setup.');
foreach (['owner_id'=>2,'imap_port'=>'993','smtp_port'=>25,'imap_host'=>'127.0.0.1','smtp_password'=>"bad\nsecret",'email'=>'bad'] as $key=>$value) denied(fn()=>MailCustomSetupInput::parse(array_replace($data,[$key=>$value])));
$token=str_repeat('a',64);
$server=['REQUEST_METHOD'=>'POST','CONTENT_TYPE'=>'application/json','HTTP_SEC_FETCH_SITE'=>'same-origin','HTTP_X_MAIL_CSRF'=>$token];
MailSetupHttpGuard::authorize($server,$token);
foreach (['REQUEST_METHOD'=>'GET','CONTENT_TYPE'=>'text/plain','HTTP_SEC_FETCH_SITE'=>'cross-site','HTTP_X_MAIL_CSRF'=>'bad'] as $key=>$value) denied(fn()=>MailSetupHttpGuard::authorize(array_replace($server,[$key=>$value]),$token));
denied(fn()=>MailSetupHttpGuard::authorize($server,''));
$page = ['action'=>'page','account'=>'9007199254740993','revision'=>'1','mailbox'=>'INBOX','before_uid'=>null,'uid_validity'=>null];
$parsed = MailInboxRequest::parse($page);
if ($parsed['account'] !== 9007199254740993 || $parsed['revision'] !== 1 || $parsed['before_uid'] !== null) {
    throw new RuntimeException('IMAP cursor or account identity changed.');
}
foreach ([
    ['owner_id'=>2], ['before_uid'=>52], ['mailbox'=>"INBOX\r\n"], ['account'=>'9223372036854775808'],
    ['account'=>1.5], ['account'=>true], ['action'=>'delete'],
] as $override) denied(fn()=>MailInboxRequest::parse(array_replace($page,$override)));
$page['before_uid'] = 52;
$page['uid_validity'] = 7;
if (MailInboxRequest::parse($page)['uid_validity'] !== 7) throw new RuntimeException('IMAP UIDVALIDITY changed.');
$update = ['action'=>'update','account'=>'1','revision'=>'1','mailbox'=>'INBOX','uid_validity'=>77,
    'operation'=>'move','destination'=>'Archivo','uids'=>[15,29]];
if (MailInboxRequest::parse($update)['uids'] !== [15,29]) throw new RuntimeException('UID selection changed.');
foreach ([['uids'=>[15,15]],['uids'=>[0]],['operation'=>'expunge'],['destination'=>null],['uids'=>[4294967296]]] as $override) {
    denied(fn()=>MailInboxRequest::parse(array_replace($update, $override)));
}
$attachment = ['action'=>'attachment','account'=>'1','revision'=>'1','mailbox'=>'INBOX','uid_validity'=>77,'uid'=>15,'part_id'=>'1.2'];
if (MailInboxRequest::parse($attachment)['part_id']!=='1.2') throw new RuntimeException('MIME identity changed.');
denied(fn()=>MailInboxRequest::parse(array_replace($attachment,['part_id'=>'1/2'])));
$archive = array_replace($attachment,['action'=>'archive','part_id'=>null,'destination'=>null]);
if (MailInboxRequest::parse($archive)['uid']!==15) throw new RuntimeException('Archive mailbox identity changed.');
denied(fn()=>MailInboxRequest::parse(array_replace($archive,['destination'=>'Data/Documentos/'])));
if (MailInboxRequest::parse(['action'=>'history_archive_attachment','catalog_id'=>'18','part_id'=>'1.2'])['catalog_id'] !== 18) {
    throw new RuntimeException('Archived attachment ID was not normalized.');
}
denied(fn()=>MailInboxRequest::parse(['action'=>'history_archive_attachment','catalog_id'=>'18','part_id'=>'../x']));
denied(fn()=>MailInboxRequest::parse(['action'=>'archive_folders','destination'=>null,'page'=>0]));
echo "Mail setup and inbox input and HTTP guard contracts passed\n";
