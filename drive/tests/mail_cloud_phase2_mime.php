<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Mail/Transport/MimeDecoder.php';
require_once __DIR__.'/../src/Mail/Transport/MailparseMimeDecoder.php';
use ArcadeCloud\Drive\Mail\Transport\MailparseMimeDecoder;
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
echo "Mailparse MIME contract passed\n";
