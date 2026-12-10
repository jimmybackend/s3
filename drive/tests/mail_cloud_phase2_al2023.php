<?php
declare(strict_types=1);
if (!is_file('/.dockerenv') || getenv('MAIL_CLOUD_CI_LAB')!=='YES') exit(2);
foreach (['MailEndpoint','MailWire','MailSasl','MailTlsSessionGuard','ImapTransport','ReadOnlyImapSession','WritableImapSession'] as $class) {
    require_once __DIR__.'/../src/Mail/Transport/'.$class.'.php';
}
use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,WritableImapSession};
function check(bool $ok):void { if (!$ok) throw new RuntimeException('AL2023 PHP IMAP integration failed'); }
check(PHP_MAJOR_VERSION===8 && PHP_MINOR_VERSION===5);
$ep=new MailEndpoint('mail.example.com',993,'imap','implicit_tls',10);
$options=$ep->tlsOptions();
$options['ssl']['cafile']='/etc/letsencrypt/live/mail.example.com/fullchain.pem';
$socket=stream_socket_client('tls://127.0.0.1:993',$errno,$error,10,STREAM_CLIENT_CONNECT,stream_context_create($options));
check(is_resource($socket));
$session=new WritableImapSession($socket,$ep);
try {
    $secret=getenv('LAB_PASSWORD');
    check(is_string($secret) && $secret!=='');
    $session->authenticate('password','ci@example.org',$secret);
    unset($secret);
    check(in_array('INBOX',array_column($session->folders(),'name'),true));
    $rows=$session->summaryPage('INBOX',null,null,10,'synthetic','unread')['messages'];
    check(count($rows)>0 && is_string($rows[0]['subject']) && $rows[0]['subject']!=='');
    $out=tmpfile();
    try {
        $session->fetchRaw('INBOX',$rows[0]['uid_validity'],$rows[0]['uid'],$out,1048576);
        rewind($out);
        check(str_contains(stream_get_contents($out),'mail-cloud-lmtp-ci-marker'));
    } finally { fclose($out); }
    $uid = $rows[0]['uid'];
    $validity = $rows[0]['uid_validity'];
    check($session->updateMessages('INBOX',$validity,[$uid],'read',null) === ['updated'=>1]);
    check($session->summaryPage('INBOX',null,null,10,'synthetic','unread')['messages'] === []);
    check($session->updateMessages('INBOX',$validity,[$uid],'unread',null) === ['updated'=>1]);
    check(count($session->summaryPage('INBOX',null,null,10,'synthetic','unread')['messages']) === 1);
    echo "AL2023 PHP 8.5 authenticated Dovecot IMAPS, EML and flags verified\n";
} finally { $session->close(); }
