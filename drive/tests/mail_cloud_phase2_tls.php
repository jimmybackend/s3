<?php
declare(strict_types=1);
foreach (['MailEndpoint','InstitutionalImapConnector','StartTlsNegotiator'] as $class) {
    require_once __DIR__.'/../src/Mail/Transport/'.$class.'.php';
}
use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,InstitutionalImapConnector,StartTlsNegotiator};
function verify(bool $ok): void { if (!$ok) throw new RuntimeException('TLS contract regression'); }
$profile = new InstitutionalImapConnector();
verify($profile->endpoint()->host === 'mail.mailit.click');
verify($profile->endpoint()->port === 993);
verify(InstitutionalImapConnector::ADDRESS === '127.0.0.1');
verify($profile->endpoint()->tlsOptions()['ssl']['verify_peer_name']);
foreach ([
    ['smtp',587,"220 ready\r\n250 localhost\r\n"],
    ['smtp',587,"220 ready\r\n250-STARTTLS\r\n250 OK\r\n454 unavailable\r\n"],
    ['imap',143,"* PREAUTH ready\r\n"],
    ['imap',143,"* OK ready\r\nA0001 NO refused\r\n"],
] as [$protocol,$port,$reply]) {
    $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
    verify(is_array($pair));
    fwrite($pair[1], $reply);
    $rejected = false;
    try {
        (new StartTlsNegotiator())->upgrade($pair[0], new MailEndpoint('mail.example.org',$port,$protocol,'starttls',1));
    } catch (RuntimeException $expected) { $rejected = true; }
    verify($rejected && !is_resource($pair[0]));
    stream_set_blocking($pair[1], false);
    $commands = stream_get_contents($pair[1]);
    verify(!str_contains($commands, 'AUTH') && !str_contains($commands, 'LOGIN'));
    fclose($pair[1]);
}
echo "Mail TLS negotiation rejection contract passed\n";
