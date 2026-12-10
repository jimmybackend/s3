<?php
declare(strict_types=1);
foreach (['MailEndpoint','MailWire','MailSasl','MailTlsSessionGuard','ImapTransport','SmtpTransport','ReadOnlyImapSession','SmtpSubmissionSession'] as $class) {
    require_once __DIR__.'/../src/Mail/Transport/'.$class.'.php';
}
use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,ReadOnlyImapSession,SmtpSubmissionSession};
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Protocol integration assertion failed'); }
function connectLab(int $port, string $protocol, string $ca, string $peer='mail.example.org'): array {
    $ep = new MailEndpoint($peer,$protocol==='imap'?993:465,$protocol,'implicit_tls',5);
    $options=$ep->tlsOptions();
    $options['ssl']['cafile']=$ca;
    $socket=@stream_socket_client('tls://127.0.0.1:'.$port,$errno,$err,5,STREAM_CLIENT_CONNECT,stream_context_create($options));
    return [$socket,$ep];
}
[$mode,$port,$ca]=array_slice($argv,1);
if ($mode==='bad-peer') {
    [$socket]=connectLab((int)$port,'imap',$ca,'wrong.example.org');
    check($socket===false);
    exit(0);
}
if ($mode==='imap') {
    [$socket,$ep]=connectLab((int)$port,'imap',$ca);
    check(is_resource($socket));
    $session=new ReadOnlyImapSession($socket,$ep);
    $session->authenticate('password','ci@example.org','synthetic-password');
    $folders=$session->folders();
    check($folders[0]['name']==='INBOX');
    $rows=$session->summaries('INBOX',null,10);
    check(count($rows)===1 && $rows[0]['uid']===42 && $rows[0]['uid_validity']===77);
    $large=$session->summaries('INBOX',null,2);
    check(array_column($large,'uid')===[100000,99999]);
    $out=tmpfile();
    $session->fetchRaw('INBOX',77,42,$out,4096);
    rewind($out);
    check(stream_get_contents($out)==="From: ci@example.org\r\nSubject: test\r\n\r\nhello\r\n");
    fclose($out);
    $session->close();
} else {
    [$socket,$ep]=connectLab((int)$port,'smtp',$ca);
    check(is_resource($socket));
    $session=new SmtpSubmissionSession($socket,$ep,'ci@example.org');
    $session->authenticate('oauth2','ci@example.org','synthetic-token');
    if ($mode==='smtp-spoof') {
        foreach ([
            "From: other@example.org\r\n",
            "From: ci@example.org\r\nFrom: other@example.org\r\n",
            "From: ci@example.org\r\nSender: other@example.org\r\n",
            "From: ci@example.org\r\nBcc: hidden@example.org\r\n",
            "From: ci@example.org\r\nResent-From: other@example.org\r\n",
            "From: ci@example.org\r\nReturn-Path: other@example.org\r\n",
        ] as $headers) {
            $out=tmpfile();
            fwrite($out,$headers."\r\nbody\r\n"); rewind($out);
            $rejected=false;
            try { $session->submit('ci@example.org',['ok@example.org'],$out,4096); }
            catch (RuntimeException $e) { $rejected=true; }
            finally { fclose($out); }
            check($rejected);
        }
        fclose($socket);
        echo "SMTP spoofed headers rejected before envelope\n";
        exit(0);
    }
    $out=tmpfile();
    fwrite($out,"From: ci@example.org\r\nTo: ok@example.org\r\nSubject: test\r\n\r\n.dot\r\n");
    rewind($out);
    $result=$session->submit('ci@example.org',['ok@example.org','bad@example.org'],$out,4096);
    fclose($out);
    check($result['accepted_recipients']===['ok@example.org']);
    check($result['rejected_recipients']===[['recipient'=>'bad@example.org','code'=>550]]);
    check($result['outcome']===($mode==='smtp-unknown'?'unknown':'accepted'));
}
echo "PHP protocol scenario passed: ".$mode."\n";
