<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Transport/MimeDecoder.php';
require_once __DIR__.'/../src/Mail/Transport/MailparseMimeDecoder.php';
require_once __DIR__.'/../src/Mail/Transport/MailHtmlSanitizer.php';
require_once __DIR__.'/../src/Mail/Transport/MailMessageReader.php';
use ArcadeCloud\Drive\Mail\Transport\{MailMessageReader, MailparseMimeDecoder};
function check(bool $ok):void { if (!$ok) throw new RuntimeException('MIME contract assertion failed'); }
function source(string $message):mixed { $s=tmpfile(); fwrite($s,$message); rewind($s); return $s; }
$raw="From: ci@example.org\r\nSubject: MIME test\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=fixture\r\n\r\n--fixture\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\nHola=20mundo\r\n--fixture\r\nContent-Type: application/octet-stream; name=test.bin\r\nContent-Disposition: attachment; filename=test.bin\r\nContent-Transfer-Encoding: base64\r\n\r\nAAEC/w==\r\n--fixture--\r\n";
$d=new MailparseMimeDecoder();
$s=source($raw);
$m=$d->inspect($s,4096,10);
fclose($s);
check(count($m['parts'])===3);
check($m['parts'][2]['filename']==='test.bin');
check($m['parts'][2]['id']==='1.2');
$s=source($raw);$out=tmpfile();
$d->extract($s,'1.2',$out,4);
rewind($out);check(stream_get_contents($out)==="\x00\x01\x02\xff");
fclose($s);fclose($out);
foreach ([[10,10],[4096,1]] as [$bytes,$parts]) {
    $s=source($raw);$rejected=false;
    try {$d->inspect($s,$bytes,$parts);} catch(RuntimeException $e){$rejected=true;}
    fclose($s);check($rejected);
}
$s=source($raw);$out=tmpfile();$rejected=false;
try {$d->extract($s,'1.2',$out,3);} catch(RuntimeException $e){$rejected=true;}
check($rejected && ftell($out)===0);
fclose($s);fclose($out);
$large="MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=many\r\n\r\n";
for ($i=0;$i<300;$i++) $large.="--many\r\nContent-Type: text/plain\r\n\r\n".str_repeat('x',100)."\r\n";
$large.="--many--\r\n";
$s=source($large);$rejected=false;
try {$d->inspect($s,1048576,256);} catch(RuntimeException $e){$rejected=true;}
fclose($s);check($rejected);
$source = source($raw);
try {
    $preview = (new MailMessageReader($d))->preview($source);
    check(trim($preview['text']) === 'Hola mundo');
    check($preview['html'] === null && $preview['headers']['subject'] === 'MIME test');
    check($preview['attachments'] === [
        ['part_id'=>'1.2', 'filename'=>'test.bin', 'content_type'=>'application/octet-stream', 'encoded_bytes'=>8],
    ]);
} finally {
    fclose($source);
}

$source = source($raw);
$out = tmpfile();
try {
    $reader = new MailMessageReader($d);
    check($reader->extractAttachment($source,'1.2',$out)['length'] === 4);
    check(stream_get_contents($out) === "\x00\x01\x02\xff");
    rewind($source);
    try {
        $reader->extractAttachment($source,'1.1',$out);
        throw new LogicException('Nonattachment MIME part downloaded');
    } catch (RuntimeException $error) {
        check($error->getMessage() === 'MIME attachment unavailable.');
    }
} finally {
    fclose($source);
    fclose($out);
}

$withAttachments = "MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=page\r\n\r\n";
for ($i = 1; $i <= 4; $i++) {
    $withAttachments .= "--page\r\nContent-Type: text/plain\r\nContent-Disposition: attachment; filename=part-$i.txt\r\n\r\nTest $i\r\n";
}
$withAttachments .= "--page--\r\n";
$source = source($withAttachments);
try {
    $reader = new MailMessageReader($d);
    $first = $reader->attachmentPage($source, 0);
    check($first['total'] === 4 && array_column($first['parts'], 'part_id') === ['1.1','1.2','1.3']);
    rewind($source);
    $second = $reader->attachmentPage($source, 3);
    check(array_column($second['parts'], 'filename') === ['part-4.txt']);
} finally {
    fclose($source);
}

$html = '<p class="preview">Hola <strong>mundo</strong> <a href="https://example.org">Enlace</a>'
    .'<img src="https://example.org/pixel.png" alt="Logo"></p>'
    .'<form action="https://example.org"><input name="example"><button>Enviar</button></form>'
    .'<svg><text>Gráfico externo</text></svg><p>&lt;ejemplo&gt;</p>';
$message = "From: ci@example.org\r\nContent-Type: text/html; charset=utf-8\r\n"
    ."Content-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html));
$source = source($message);
try {
    $preview = (new MailMessageReader($d))->preview($source);
    check($preview['text'] === null);
    check(str_contains($preview['html'], '<p class="preview">Hola <strong>mundo</strong> <a href="https://example.org" target="_blank" rel="noopener noreferrer">Enlace</a>'));
    check(str_contains($preview['html'], '<img src="https://example.org/pixel.png" referrerpolicy="no-referrer" alt="Logo">'));
    check(!str_contains($preview['html'], '<form') && !str_contains($preview['html'], '<svg'));
    $styled = \ArcadeCloud\Drive\Mail\Transport\MailHtmlSanitizer::sanitize('<table bgcolor="#eeeeee"><tr><td style="color:#123456;padding:12px;background-image:url(https://example.org/pixel)" onclick="alert(1)"><a href="javascript:alert(1)">Unsafe</a></td></tr></table>', true);
    check(str_contains($styled, 'bgcolor="#eeeeee"') && str_contains($styled, 'style="color:#123456;padding:12px;background-image:url(https://example.org/pixel)"'));
    check(!str_contains($styled, 'onclick') && !str_contains($styled, 'javascript:'));
    $rich = \ArcadeCloud\Drive\Mail\Transport\MailHtmlSanitizer::sanitize('<style>.hero{color:red}</style><body class="mail"><div class="hero"><img src="javascript:alert(1)" onerror="alert(1)"><script>alert(1)</script></div></body>', true);
    check(str_contains($rich, '<style>.hero{color:red}</style>') && str_contains($rich, 'class="hero"'));
    check(!str_contains($rich, 'javascript:') && !str_contains($rich, 'onerror') && !str_contains($rich, '<script'));
} finally {
    fclose($source);
}
echo "Mailparse MIME and safe preview contracts passed\n";

require_once __DIR__.'/../src/Mail/Submission/MailMimeComposer.php';
$composer = new \ArcadeCloud\Drive\Mail\Submission\MailMimeComposer();
$upload = source("\x00\x01\x02\xff");
$fields = [
    'to'=>['recipient@EXAMPLE.org'],
    'cc'=>['recipient@example.org','copy@example.org'],
    'bcc'=>['private@example.org'],
    'subject'=>str_repeat('Notificación bíblica ', 6),
    'text'=>"Información\r\nLínea siguiente",
    'html'=>'<p>Información</p><img src="https://example.org/beacon">',
    'signature'=>'Campus Vida Plena',
    'in_reply_to'=>'<source@example.org>',
    'references'=>['<previous@example.org>'],
];
try {
    $email = $composer->compose('ci@example.org',$fields,str_repeat('f',32),1765400000,
        [['filename'=>'Lección.txt','stream'=>$upload,'bytes'=>4]]);
    check($email['recipients']===['recipient@example.org','copy@example.org','private@example.org']);
    $wire = stream_get_contents($email['stream']);
    check(str_contains($wire, "From: ci@example.org\r\n") && str_contains($wire, "Cc: copy@example.org\r\n"));
    check(!str_contains($wire,'private@example.org') && !preg_match('/[\x80-\xff]/',$wire));
    check(str_contains($wire,"In-Reply-To: <source@example.org>\r\n"));
    check($email['message_id']==='<'.str_repeat('f',32).'@example.org>');
    rewind($email['stream']);
    $message = $reader->preview($email['stream']);
    check(str_contains($message['text'],'Campus Vida Plena'));
    check(str_contains($message['html'],'<p>Información</p>') && !str_contains($message['html'],'example.org'));
    check($message['headers']['subject']===rtrim($fields['subject']));
    $download=tmpfile();
    try {
        rewind($email['stream']);
        $reader->extractAttachment($email['stream'],$message['attachments'][0]['part_id'],$download);
        check(stream_get_contents($download)==="\x00\x01\x02\xff");
    } finally {
        fclose($download);
        fclose($email['stream']);
    }
    try {
        $composer->compose('ci@example.org',array_replace($fields,['subject'=>"Invalid\r\nSubject"]),str_repeat('f',32),1765400000);
        throw new LogicException('Invalid outbound header accepted');
    } catch (RuntimeException $error) {
        check($error->getMessage()==='Invalid message content.');
    }
} finally {
    fclose($upload);
}
echo "Canonical MIME composition, private recipients and round trip passed\n";
