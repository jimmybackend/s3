<?php
declare(strict_types=1);
if (!is_file('/.dockerenv') || getenv('MAIL_CLOUD_CI_LAB')!=='YES') exit(2);
foreach (['MailEndpoint','MailWire','MailSasl','MailTlsSessionGuard','StartTlsNegotiator','SmtpTransport','SmtpSubmissionSession'] as $class) {
    require_once __DIR__.'/../src/Mail/Transport/'.$class.'.php';
}
use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,StartTlsNegotiator,SmtpSubmissionSession};
$ep=new MailEndpoint('mail.example.com',587,'smtp','starttls',10);
$options=$ep->tlsOptions();
$options['ssl']['cafile']='/etc/letsencrypt/live/mail.example.com/fullchain.pem';
$socket=stream_socket_client('tcp://127.0.0.1:587',$errno,$error,10,STREAM_CLIENT_CONNECT,stream_context_create($options));
if (!is_resource($socket)) throw new RuntimeException('Submission listener unavailable.');
(new StartTlsNegotiator())->upgrade($socket,$ep);
$session=new SmtpSubmissionSession($socket,$ep,'ci@example.org');
$secret=getenv('LAB_PASSWORD');
if (!is_string($secret) || $secret==='') throw new RuntimeException('Synthetic credential unavailable.');
$session->authenticate('password','ci@example.org',$secret);
unset($secret);
$out=tmpfile();
try {
    fwrite($out,"From: ci@example.org\r\nTo: ci@example.org\r\nSubject: PHP submission fixture\r\n\r\nmail-cloud-php-submission-marker\r\n");
    rewind($out);
    $result=$session->submit('ci@example.org',['ci@example.org'],$out,4096);
    if ($result['outcome']!=='accepted' || $result['accepted_recipients']!==['ci@example.org'] || $result['rejected_recipients']!==[]) throw new RuntimeException('PHP SMTP submission not accepted.');
} finally { fclose($out); }
echo "PHP authenticated SMTP STARTTLS submission accepted\n";
