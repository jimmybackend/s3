<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Transport/MimeDecoder.php';
require_once __DIR__.'/../src/Mail/Transport/MailparseMimeDecoder.php';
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
    check(trim($preview['html']) === '<p>Hola <strong>mundo</strong> Enlace</p><p>&lt;ejemplo&gt;</p>');
} finally {
    fclose($source);
}
echo "Mailparse MIME and safe preview contracts passed\n";
