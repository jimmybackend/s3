<?php
declare(strict_types=1);
foreach (['MailEndpoint','MailWire','MailSasl','MailTlsSessionGuard','ImapTransport','MailMessageReader','SmtpTransport','ReadOnlyImapSession','WritableImapSession','SmtpSubmissionSession'] as $class) {
    require_once __DIR__.'/../src/Mail/Transport/'.$class.'.php';
}
use ArcadeCloud\Drive\Mail\Transport\{MailEndpoint,WritableImapSession,SmtpSubmissionSession};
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
    $session=new WritableImapSession($socket,$ep,true);
    $session->authenticate('password','ci@example.org','synthetic-password');
    $folders=$session->folders();
    check($folders[0]['name']==='INBOX' && $folders[0]['role']==='inbox');
    check($folders[1]['role']==='sent' && $folders[1]['selectable']);
    check($folders[2]['role']===null && !$folders[2]['selectable']);
    $rows=$session->summaries('INBOX',null,10);
    check(count($rows)===1 && $rows[0]['uid']===42 && $rows[0]['uid_validity']===77);
    $large=$session->summaries('INBOX',null,2);
    check(array_column($large,'uid')===[100000,99999]);
    $filtered = $session->summaryPage('INBOX', null, null, 5, 'teología', 'unread');
    check(array_column($filtered['messages'], 'uid') === [42] && $filtered['next_before_uid'] === null);
    $flagged = $session->summaryPage('INBOX', null, null, 5, '', 'flagged');
    check($flagged['messages'] === [] && $flagged['next_before_uid'] === null);
    $page=$session->summaryPage('INBOX',null,null,1);
    check(array_column($page['messages'],'uid')===[10000] && $page['next_before_uid']===10000);
    $message=$page['messages'][0];
    check($message['from']==='ci@example.org' && $message['to']==='receiver@example.org' && $message['subject']==='test folded' && $message['has_attachments']===true && $message['seen']===false);
    check($message['thread_keys']===array_map(static fn(string $id): string => hash('sha256', $id), ['<test@ci.example.org>', '<root@ci.example.org>']));
    $page=$session->summaryPage('INBOX',$page['next_before_uid'],$page['uid_validity'],10);
    check(array_column($page['messages'],'uid')===[9999] && $page['next_before_uid']===8000);
    $message=$page['messages'][0];
    check($message['subject']==='read' && $message['seen']===true);
    $page=$session->summaryPage('INBOX',$page['next_before_uid'],$page['uid_validity'],10);
    check($page['messages']===[] && $page['next_before_uid']===6000);
    $page=$session->summaryPage('INBOX',$page['next_before_uid'],$page['uid_validity'],10);
    check(array_column($page['messages'],'uid')===[4200] && $page['next_before_uid']===4000);
    $message=$page['messages'][0];
    check($message['subject']===null && $message['has_attachments']===null);
    try {
        $session->summaryPage('INBOX',$page['next_before_uid'],$page['uid_validity'],10);
        throw new LogicException('Stale UIDVALIDITY accepted');
    } catch (RuntimeException $error) {
        check($error->getMessage()==='Mailbox UIDVALIDITY changed.');
    }
    // Fixture exercises UID before and after the literal.
    for ($reply = 0; $reply < 2; $reply++) {
        $out=tmpfile();
        $session->fetchRaw('INBOX',77,42,$out,4096);
        rewind($out);
        check(stream_get_contents($out)==="From: ci@example.org\r\nSubject: test\r\n\r\nhello\r\n");
        fclose($out);
    }
    check($session->archiveWindow('INBOX', 77, 2) === [
        'validity'=>77, 'through'=>22, 'uids'=>[3, 17, 22], 'more'=>true,
    ]);
    check($session->archiveWindow('INBOX', 77, 22) === [
        'validity'=>78, 'through'=>99, 'uids'=>[7], 'more'=>false,
    ]);
    $digest = hash('sha256', "From: ci@example.org\r\nSubject: test\r\n\r\nhello\r\n", true);
    check($session->retainArchivedInbox(77,42,$digest,false) === 'verified');
    check($session->retainArchivedInbox(77,42,$digest,true) === 'removed');
    check($session->updateMessages('INBOX',77,[42],'read',null) === ['updated'=>1]);
    foreach ([
        [77,[42],'flag','Mailbox UIDVALIDITY changed.'],
        [77,[42,43],'unread','Mailbox messages changed.'],
    ] as [$validity,$uids,$operation,$expected]) {
        try {
            $session->updateMessages('INBOX',$validity,$uids,$operation,null);
            throw new LogicException('Unexpected remote IMAP write');
        } catch (RuntimeException $error) {
            check($error->getMessage()===$expected);
        }
    }
    check($session->updateMessages('INBOX',77,[42],'archive',null) === ['updated'=>1, 'destination'=>'Historico']);
    try {
        $session->updateMessages('INBOX',77,[42],'trash',null);
        throw new LogicException('Unexpected MOVE fallback');
    } catch (RuntimeException $error) {
        check($error->getMessage()==='IMAP MOVE unavailable.');
    }
    $sentCopy=tmpfile();
    try {
        $copy="From: ci@example.org\r\nSubject: test\r\n\r\nhello\r\n";
        fwrite($sentCopy,$copy);
        check($session->appendSent($sentCopy,strlen($copy),'<fixture@example.org>') === 'stored');
        check($session->appendSent($sentCopy,strlen($copy),'<fixture@example.org>') === 'already_stored');
    } finally {
        fclose($sentCopy);
    }
    check($session->updateMessages('INBOX',77,[42],'trash',null) === ['updated'=>1, 'destination'=>'Trash']);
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
