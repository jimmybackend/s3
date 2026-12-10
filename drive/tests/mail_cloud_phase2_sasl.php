<?php
declare(strict_types=1);
foreach (['MailSasl','MailTlsSessionGuard'] as $class) {
    require_once __DIR__.'/../src/Mail/Transport/'.$class.'.php';
}
use ArcadeCloud\Drive\Mail\Transport\{MailSasl,MailTlsSessionGuard};
function verify(bool $ok): void { if (!$ok) throw new RuntimeException('Mail SASL contract failed'); }
$s = new MailSasl();
verify($s->select('password',['LOGIN','plain']) === 'PLAIN');
verify($s->select('oauth2',['PLAIN','XOAUTH2']) === 'XOAUTH2');
verify(base64_decode($s->initialResponse('PLAIN','ci@example.org','synthetic password'),true) === "\0ci@example.org\0synthetic password");
verify(base64_decode($s->initialResponse('XOAUTH2','ci@example.org','synthetic-token'),true) === "user=ci@example.org\x01auth=Bearer synthetic-token\x01\x01");
foreach ([
    ['PLAIN',"ci@example.org\r\n",'test'],
    ['XOAUTH2','ci@example.org',"test\x01"],
    ['PLAIN','ci@example.org',''],
    ['LOGIN','ci@example.org','test'],
] as $args) {
    $rejected=false;
    try { $s->initialResponse(...$args); } catch (InvalidArgumentException $expected) { $rejected=true; }
    verify($rejected);
}
$rejected=false;
try { $s->select('oauth2',['PLAIN','LOGIN']); } catch (RuntimeException $expected) { $rejected=true; }
verify($rejected);
$pair=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,STREAM_IPPROTO_IP);
$rejected=false;
try { (new MailTlsSessionGuard())->requireEncrypted($pair[0]); }
catch (RuntimeException $expected) { $rejected=true; }
verify($rejected);
fclose($pair[0]); fclose($pair[1]);
echo "Mail SASL and plaintext rejection contracts passed\n";
