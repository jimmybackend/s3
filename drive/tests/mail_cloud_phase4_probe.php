<?php
declare(strict_types=1);
foreach (['MailEndpoint','ExternalMailAddressPolicy','ExternalMailConnector','InstitutionalImapConnector'] as $n) require_once __DIR__.'/../src/Mail/Transport/'.$n.'.php';
require_once __DIR__.'/../src/Mail/Setup/MailAccessProbe.php';
use ArcadeCloud\Drive\Mail\Setup\MailAccessProbe;
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
function denied(callable $fn):void {$ok=false;try{$fn();}catch(RuntimeException $e){$ok=true;}if (!$ok) throw new RuntimeException('Probe contract failed');}
$p=new MailAccessProbe();
$imap=new MailEndpoint('imap.example.org',993,'imap','implicit_tls');
$smtp=new MailEndpoint('smtp.example.org',587,'smtp','starttls');
// Reject incorrect protocols before any DNS lookup or connection.
denied(fn()=>$p->externalImap($smtp,'password','ci@example.org','synthetic'));
denied(fn()=>$p->externalSmtp($imap,'password','ci@example.org','synthetic','ci@example.org'));
echo "Mail access probe protocol guards passed\n";
