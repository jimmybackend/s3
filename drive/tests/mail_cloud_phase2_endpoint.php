<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Transport/MailEndpoint.php';
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
function verify(bool $ok): void { if (!$ok) throw new RuntimeException('Endpoint contract failed'); }
foreach ([['imap',993,'implicit_tls'],['imap',143,'starttls'],['smtp',465,'implicit_tls'],['smtp',587,'starttls']] as [$protocol,$port,$security]) {
    $e = new MailEndpoint('mail.example.org',$port,$protocol,$security);
    $tls = $e->tlsOptions()['ssl'];
    verify($tls['verify_peer'] && $tls['verify_peer_name'] && !$tls['allow_self_signed']);
    verify($tls['peer_name'] === 'mail.example.org');
}
foreach (['127.0.0.1','::1','localhost','https://mail.example.org','mail.example.org/','mail..org',"mail.example.org\r\n",'-mail.example.org'] as $host) {
    try { new MailEndpoint($host,993,'imap','implicit_tls'); throw new RuntimeException('Invalid endpoint accepted'); }
    catch (InvalidArgumentException $expected) {}
}
foreach ([[25,'smtp','none',10],[587,'smtp','implicit_tls',10],[993,'imap','implicit_tls',31]] as [$port,$protocol,$security,$timeout]) {
    try { new MailEndpoint('mail.example.org',$port,$protocol,$security,$timeout); throw new RuntimeException('Invalid endpoint accepted'); }
    catch (InvalidArgumentException $expected) {}
}
echo "Mail endpoint contract passed\n";
