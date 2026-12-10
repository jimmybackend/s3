<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Single authenticated SMTP transaction, no automatic retries. */
final class SmtpSubmissionSession implements SmtpTransport
{
    private MailWire $wire;
    private bool $authenticated=false;
    private bool $used=false;
    private array $capabilities=[];

    public function __construct(mixed $socket, MailEndpoint $endpoint, private readonly string $authorizedSender)
    {
        if ($endpoint->protocol!=='smtp') throw new RuntimeException('SMTP endpoint required.');
        self::address($authorizedSender);
        (new MailTlsSessionGuard())->requireEncrypted($socket);
        $this->wire=new MailWire($socket,$endpoint->timeout);
        try {
            if ($endpoint->security==='implicit_tls' && $this->reply($this->wire->deadline())[0]!==220) throw new RuntimeException('SMTP greeting rejected.');
            // STARTTLS connector already consumed greeting and EHLO; refresh capabilities.
            [$code,$this->capabilities]=$this->command('EHLO localhost');
            if ($code!==250) throw new RuntimeException('SMTP EHLO rejected.');
        } catch (\Throwable $e) { $this->wire->close(); throw $e; }
    }

    private function reply(int $deadline): array
    {
        $lines=[];$code=null;
        for($i=0;$i<32;$i++){
            $line=$this->wire->line($deadline,512);
            if(!preg_match('/^([2-5][0-9]{2})([- ])(.*)$/D',$line,$m) || ($code!==null && $code!==(int)$m[1])) throw new RuntimeException('Malformed SMTP reply.');
            $code=(int)$m[1];$lines[]=$m[3];
            if($m[2]===' ') return [$code,$lines];
        }
        throw new RuntimeException('SMTP response too long.');
    }

    private function command(#[\SensitiveParameter] string $command, ?int $totalDeadline = null): array
    {
        $deadline=min($this->wire->deadline(), $totalDeadline ?? PHP_INT_MAX);
        $this->wire->write($command."\r\n",$deadline);
        return $this->reply($deadline);
    }

    public function authenticate(string $mode,string $identity,#[\SensitiveParameter] string $secret): void
    {
        if($this->authenticated || $this->used) throw new RuntimeException('SMTP session unavailable.');
        try {
            $mechanisms=[];
            foreach($this->capabilities as $cap) if(preg_match('/^AUTH[ =](.+)$/i',$cap,$m)) $mechanisms=array_merge($mechanisms,preg_split('/ +/',trim($m[1])));
            $sasl=new MailSasl();
            $mechanism=$sasl->select($mode,$mechanisms);
            $payload=$sasl->initialResponse($mechanism,$identity,$secret);
            [$code]=$this->command('AUTH '.$mechanism.' '.$payload);
            if($code===334) { $this->command(''); throw new RuntimeException('SMTP authentication rejected.'); }
            if($code!==235) throw new RuntimeException('SMTP authentication rejected.');
            $this->authenticated=true;
        } catch (\Throwable $e) { $this->wire->close(); throw $e; }
    }

    private static function address(string $email): void
    {
        if(strlen($email)>254 || preg_match('/[^\x21-\x7e]|[<>]/',$email) || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid SMTP envelope address.');
    }

    /** Validate and spool canonical CRLF RFC message before any SMTP envelope commands. */
    private function prepare(mixed $source,int $maxBytes): mixed
    {
        if(!is_resource($source) || $maxBytes<1 || $maxBytes>26214400) throw new RuntimeException('Invalid message stream.');
        $spool=tmpfile();
        if($spool===false) throw new RuntimeException('SMTP spool unavailable.');
        $bytes=0;$separator=false;$headers=[];$last=null;$headerBytes=0;
        try {
            while(!feof($source)) {
                $line=fgets($source,1001);
                if($line===false) { if(feof($source)) break; throw new RuntimeException('Message read failed.'); }
                $bytes+=strlen($line);
                if($bytes>$maxBytes || strlen($line)>1000 || !str_ends_with($line,"\r\n") || preg_match('/[\r\n\x00]/',substr($line,0,-2))) throw new RuntimeException('Invalid or oversized RFC message line.');
                if (!$separator) {
                    $headerBytes+=strlen($line);
                    if ($headerBytes>65536) throw new RuntimeException('SMTP headers too large.');
                    if ($line==="\r\n") {
                        $separator=true;
                        $from=$headers['from']??[];
                        if (count($from)!==1 || trim($from[0])!==$this->authorizedSender) throw new RuntimeException('RFC From not authorized.');
                        if (isset($headers['sender']) && (count($headers['sender'])!==1 || trim($headers['sender'][0])!==$this->authorizedSender)) throw new RuntimeException('RFC Sender not authorized.');
                        foreach (array_keys($headers) as $name) {
                            if ($name==='bcc' || $name==='return-path' || str_starts_with($name,'resent-')) throw new RuntimeException('Prohibited outbound header.');
                        }
                    } elseif (preg_match('/^[ \t]/',$line)) {
                        if ($last===null) throw new RuntimeException('Invalid folded header.');
                        $index=count($headers[$last])-1;
                        $headers[$last][$index].=' '.trim($line);
                    } else {
                        if (!preg_match('/\A([!-9;-~]+):([^\r\n]*)\r\n\z/D',$line,$m)) throw new RuntimeException('Malformed outbound header.');
                        $last=strtolower($m[1]);
                        $headers[$last][]=trim($m[2]);
                    }
                }
                // Until 8BITMIME/SMTPUTF8 negotiation is implemented, require 7-bit wire encoding.
                if (preg_match('/[\x80-\xff]/',$line)) throw new RuntimeException('Outbound message requires 7-bit MIME encoding.');
                if(fwrite($spool,$line)!==strlen($line)) throw new RuntimeException('SMTP spool write failed.');
            }
            if(!$separator) throw new RuntimeException('RFC message header separator missing.');
            rewind($spool);return $spool;
        } catch(\Throwable $e){fclose($spool);throw $e;}
    }

    public function submit(string $sender,array $recipients,mixed $messageStream,int $maxBytes): array
    {
        if(!$this->authenticated || $this->used || $sender!==$this->authorizedSender || $recipients===[] || count($recipients)>100) throw new RuntimeException('SMTP submission not authorized.');
        self::address($sender);
        foreach($recipients as $recipient){ if(!is_string($recipient)) throw new RuntimeException('Invalid recipient.'); self::address($recipient); }
        $spool=$this->prepare($messageStream,$maxBytes);
        $this->used=true;
        $accepted=[];$rejected=[];$dataStarted=false;$outcome='rejected';
        $totalDeadline = hrtime(true) + 45_000_000_000;
        try {
            if($this->command('MAIL FROM:<'.$sender.'>', $totalDeadline)[0]!==250) throw new RuntimeException('SMTP sender rejected.');
            foreach(array_unique($recipients) as $recipient) {
                [$code]=$this->command('RCPT TO:<'.$recipient.'>', $totalDeadline);
                if(in_array($code,[250,251,252],true)) $accepted[]=$recipient;
                else $rejected[]=['recipient'=>$recipient,'code'=>$code];
            }
            if($accepted!==[] && $this->command('DATA', $totalDeadline)[0]===354) {
                $dataStarted=true;
                $deadline=min($this->wire->deadline(), $totalDeadline);
                while(($line=fgets($spool))!==false) $this->wire->write((str_starts_with($line,'.')?'.':'').$line,$deadline);
                $this->wire->write(".\r\n",$deadline);
                [$code]=$this->reply($deadline);
                $outcome=$code===250?'accepted':($code>=400?'rejected':'unknown');
            }
        } catch(\Throwable $e) { $outcome=$dataStarted?'unknown':'rejected'; }
        finally { fclose($spool);$this->wire->close(); }
        return ['accepted_recipients'=>$accepted,'rejected_recipients'=>$rejected,'outcome'=>$outcome];
    }

    /** Close an authenticated probe without issuing envelope or DATA commands. */
    public function close(): void { $this->authenticated=false; $this->used=true; $this->wire->close(); }
}
