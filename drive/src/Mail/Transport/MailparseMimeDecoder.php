<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Optional PECL mailparse adapter. All returned content is untrusted. */
final class MailparseMimeDecoder implements MimeDecoder
{
    private const MAX_RAW = 26214400;
    private const MAX_PARTS = 256;

    private function parse(mixed $source,int $maxBytes,int $maxParts,callable $operation): mixed
    {
        if (!extension_loaded('mailparse')) throw new RuntimeException('Mailparse extension unavailable.');
        if (!is_resource($source) || get_resource_type($source)!=='stream' || $maxBytes<1 || $maxBytes>self::MAX_RAW || $maxParts<1 || $maxParts>self::MAX_PARTS) throw new RuntimeException('Invalid MIME input bounds.');
        $spool=tmpfile();
        if ($spool===false) throw new RuntimeException('MIME spool unavailable.');
        $message=null;
        try {
            $bytes=stream_copy_to_stream($source,$spool,$maxBytes+1);
            if ($bytes===false || $bytes>$maxBytes || $bytes===0 || !feof($source)) throw new RuntimeException('Invalid or oversized MIME input.');
            rewind($spool);
            $message=mailparse_msg_create();
            while (!feof($spool)) {
                $chunk=fread($spool,16384);
                if ($chunk===false || ($chunk==='' && !feof($spool))) throw new RuntimeException('MIME read failed.');
                if ($chunk!=='' && !mailparse_msg_parse($message,$chunk)) throw new RuntimeException('MIME parse failed.');
                $this->checkStructure(mailparse_msg_get_structure($message),$maxParts);
            }
            $parts=mailparse_msg_get_structure($message);
            $this->checkStructure($parts,$maxParts);
            return $operation($message,$parts,$spool);
        } finally {
            if (is_resource($message)) mailparse_msg_free($message);
            fclose($spool);
        }
    }

    /** Check after each parser chunk, limiting growth earlier than a final-only check. */
    private function checkStructure(mixed $parts,int $maxParts): void
    {
        if (!is_array($parts) || count($parts)>$maxParts) throw new RuntimeException('MIME part limit exceeded.');
        foreach ($parts as $id) {
            if (!is_string($id) || !preg_match('/\A1(?:\.[1-9][0-9]*){0,11}\z/D',$id)) throw new RuntimeException('MIME nesting limit exceeded.');
        }
    }

    public function inspect(mixed $messageStream,int $maxBytes,int $maxParts): array
    {
        return $this->parse($messageStream,$maxBytes,$maxParts,function($message,$parts){
            $result=['headers'=>[],'parts'=>[]];
            foreach ($parts as $id) {
                $part=mailparse_msg_get_part($message,$id);
                $data=mailparse_msg_get_part_data($part);
                if ($id==='1') $result['headers']=$data['headers']??[];
                $result['parts'][]=[
                    'id'=>$id,
                    'content_type'=>$data['content-type']??'application/octet-stream',
                    'charset'=>$data['charset']??null,
                    'disposition'=>$data['content-disposition']??null,
                    'filename'=>$data['disposition-filename']??$data['content-name']??null,
                    'content_id'=>$data['content-id']??null,
                    'transfer_encoding'=>$data['transfer-encoding']??null,
                    'encoded_bytes'=>max(0,(int)($data['ending-pos-body']??0)-(int)($data['starting-pos-body']??0)),
                ];
                unset($part);
            }
            return $result;
        });
    }

    public function extract(mixed $messageStream,string $partId,mixed $destination,int $maxBytes): void
    {
        if (!is_resource($destination) || get_resource_type($destination)!=='stream' || $maxBytes<1 || $maxBytes>self::MAX_RAW) throw new RuntimeException('Invalid MIME output bounds.');
        $this->parse($messageStream,self::MAX_RAW,self::MAX_PARTS,function($message,$parts,$spool) use ($partId,$destination,$maxBytes){
            if (!in_array($partId,$parts,true)) throw new RuntimeException('MIME part unavailable.');
            $part=mailparse_msg_get_part($message,$partId);
            $data=mailparse_msg_get_part_data($part);
            $type=strtolower((string)($data['content-type']??''));
            if (str_starts_with($type,'multipart/')) throw new RuntimeException('Cannot extract multipart container.');
            $stage=tmpfile();
            if ($stage===false) throw new RuntimeException('MIME output spool unavailable.');
            $written=0;
            try {
                rewind($spool);
                $ok=mailparse_msg_extract_part_file($part,$spool,static function(string $chunk) use ($stage,$maxBytes,&$written): void {
                    $written+=strlen($chunk);
                    if ($written>$maxBytes || fwrite($stage,$chunk)!==strlen($chunk)) throw new RuntimeException('Decoded MIME output limit or write failure.');
                });
                if ($ok!==true) throw new RuntimeException('MIME extraction failed.');
                rewind($stage);
                if (stream_copy_to_stream($stage,$destination)!==$written) throw new RuntimeException('MIME destination write failed.');
            } finally { fclose($stage); unset($part); }
        });
    }
}
