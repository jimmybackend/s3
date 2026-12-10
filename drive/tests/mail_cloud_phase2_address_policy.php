<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Transport/MailEndpoint.php';
require_once __DIR__.'/../src/Mail/Transport/ExternalMailAddressPolicy.php';
require_once __DIR__.'/../src/Mail/Transport/ExternalMailConnector.php';
use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,ExternalMailAddressPolicy,ExternalMailConnector};
function verify(bool $ok): void { if (!$ok) throw new RuntimeException('Address policy regression'); }
$p = new ExternalMailAddressPolicy();
$e = new MailEndpoint('mail.example.org',993,'imap','implicit_tls');
foreach (['8.8.8.8','2606:4700:4700::1111'] as $ip) verify($p->isPublic($ip));
foreach (['127.0.0.1','10.0.0.1','172.16.0.1','192.168.0.1','169.254.169.254','100.64.0.1','0.0.0.0','224.0.0.1','240.0.0.1','192.0.2.1','::','::1','::ffff:8.8.8.8','::ffff:127.0.0.1','fc00::1','fe80::1','ff02::1','64:ff9b::a00:1','2002:7f00:1::1','2001:db8::1','not-an-ip'] as $ip) verify(!$p->isPublic($ip));
verify($p->approve($e,['8.8.8.8','8.8.8.8']) === ['8.8.8.8']);
foreach ([[],['8.8.8.8','127.0.0.1'],[null],array_fill(0,33,'8.8.8.8')] as $addresses) {
    $rejected=false;
    try { $p->approve($e,$addresses); } catch (RuntimeException $expected) { $rejected=true; }
    verify($rejected);
}
$rejected=false;
try { (new ExternalMailConnector($p))->connectImplicitTls(new MailEndpoint('mail.example.org',587,'smtp','starttls')); }
catch (RuntimeException $expected) { $rejected=true; }
verify($rejected);
$connector=new ExternalMailConnector($p);
verify($connector->connectionOrder($e,['8.8.8.8','1.1.1.1','2606:4700:4700::1111','2606:4700:4700::1001','9.9.9.9'])===
    ['8.8.8.8','2606:4700:4700::1111','1.1.1.1','2606:4700:4700::1001']);
verify($connector->connectionOrder($e,['2606:4700:4700::1111','2606:4700:4700::1001','8.8.8.8'])===
    ['2606:4700:4700::1111','8.8.8.8','2606:4700:4700::1001']);
$rejected=false;
try { $connector->connectionOrder($e,['8.8.8.8','1.1.1.1','9.9.9.9','8.8.4.4','169.254.169.254']); }
catch (RuntimeException $expected) { $rejected=true; }
verify($rejected);
echo "External mail address policy contract passed\n";
