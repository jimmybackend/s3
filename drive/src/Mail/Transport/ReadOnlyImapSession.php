<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Read-only subset of IMAP4. Unsupported response shapes fail closed.
 * Only create with a connector-owned TLS stream for the authorized account.
 */
final class ReadOnlyImapSession implements ImapTransport
{
    private MailWire $wire;
    private int $sequence = 1;
    private bool $authenticated = false;

    public function __construct(mixed $socket, MailEndpoint $endpoint)
    {
        if ($endpoint->protocol !== 'imap') throw new RuntimeException('IMAP endpoint required.');
        (new MailTlsSessionGuard())->requireEncrypted($socket);
        $this->wire = new MailWire($socket,$endpoint->timeout);
        try {
            if ($endpoint->security === 'implicit_tls' &&
                !preg_match('/^\* OK(?: |$)/i',$this->wire->line($this->wire->deadline()))) {
                throw new RuntimeException('Unexpected IMAP greeting.');
            }
        } catch (\Throwable $e) { $this->close(); throw $e; }
    }

    public function authenticate(string $mode, string $identity, #[\SensitiveParameter] string $secret): void
    {
        if ($this->authenticated) throw new RuntimeException('Session already authenticated.');
        try {
            $caps = $this->command('CAPABILITY');
            $mechanisms = [];
            foreach ($caps as $row) {
                if (str_starts_with(strtoupper($row),'* CAPABILITY ')) {
                    foreach (explode(' ',substr($row,13)) as $cap) {
                        if (str_starts_with(strtoupper($cap),'AUTH=')) $mechanisms[] = substr($cap,5);
                    }
                }
            }
            $sasl = new MailSasl();
            $mechanism = $sasl->select($mode,$mechanisms);
            $payload = $sasl->initialResponse($mechanism,$identity,$secret);
            $tag = $this->tag();
            $deadline = $this->wire->deadline();
            $this->wire->write($tag.' AUTHENTICATE '.$mechanism."\r\n",$deadline);
            if (!preg_match('/^\+(?: |$)/',$this->wire->line($deadline))) throw new RuntimeException('IMAP authentication refused.');
            $this->wire->write($payload."\r\n",$deadline);
            // Real servers may send untagged CAPABILITY/OK responses before the tagged completion.
            $completed = false;
            for ($i=0; $i<32; $i++) {
                $row = $this->wire->line($deadline);
                if (preg_match('/^'.preg_quote($tag,'/').' OK(?: |$)/i',$row)) {
                    $completed = true;
                    break;
                }
                if (str_starts_with($row,'+')) {
                    // Complete OAuth error exchange without resending credentials.
                    $this->wire->write($mechanism==='XOAUTH2' ? "\r\n" : "*\r\n",$deadline);
                    throw new RuntimeException('IMAP authentication continuation rejected.');
                }
                if (!preg_match('/^\* (?:CAPABILITY|OK)(?: |$)/i',$row) || preg_match('/\{\d+\+?\}$/',$row)) {
                    throw new RuntimeException('IMAP authentication rejected.');
                }
            }
            if (!$completed) throw new RuntimeException('IMAP authentication completion unavailable.');
            $this->authenticated = true;
        } catch (\Throwable $e) { $this->close(); throw $e; }
    }

    private function tag(): string { return sprintf('M%08d',++$this->sequence); }
    private function ready(): void { if (!$this->authenticated) throw new RuntimeException('IMAP authentication required.'); }

    private function command(string $command): array
    {
        $tag = $this->tag();
        $deadline = $this->wire->deadline();
        try {
            $this->wire->write($tag.' '.$command."\r\n",$deadline);
            $rows = [];
            $bytes = 0;
            for ($i=0;$i<2048;$i++) {
                $row = $this->wire->line($deadline);
                $bytes += strlen($row);
                if ($bytes > 262144 || preg_match('/\{\d+\+?\}$/',$row)) throw new RuntimeException('Unsupported IMAP response.');
                if (preg_match('/^'.preg_quote($tag,'/').' OK(?: |$)/i',$row)) return $rows;
                if (!str_starts_with($row,'* ') || preg_match('/^\* BYE(?: |$)/i',$row)) throw new RuntimeException('IMAP command rejected.');
                $rows[]=$row;
            }
            throw new RuntimeException('IMAP response exceeds bounds.');
        } catch (\Throwable $e) { $this->close(); throw $e; }
    }

    private function mailbox(string $mailbox): string
    {
        if ($mailbox === '' || strlen($mailbox)>512 || preg_match('/[^\x20-\x7e]/',$mailbox)) {
            throw new RuntimeException('Unsupported mailbox name encoding.');
        }
        return '"'.addcslashes($mailbox,"\\\"").'"';
    }

    private function examineState(string $mailbox): array
    {
        $this->ready();
        $validity=null; $exists=null; $next=null;
        foreach ($this->command('EXAMINE '.$this->mailbox($mailbox)) as $row) {
            if (preg_match('/^\* OK \[UIDVALIDITY ([1-9][0-9]{0,9})\]/i',$row,$m) && (int)$m[1]<=4294967295) $validity=(int)$m[1];
            if (preg_match('/^\* OK \[UIDNEXT ([1-9][0-9]{0,9})\]/i',$row,$m) && (int)$m[1]<=4294967295) $next=(int)$m[1];
            if (preg_match('/^\* ([0-9]{1,10}) EXISTS$/i',$row,$m) && (int)$m[1]<=4294967295) $exists=(int)$m[1];
        }
        if ($validity===null) throw new RuntimeException('Mailbox UIDVALIDITY unavailable.');
        return ['validity'=>$validity,'exists'=>$exists,'next'=>$next];
    }

    private function examine(string $mailbox): int
    {
        return $this->examineState($mailbox)['validity'];
    }

    /** Verify read-only INBOX access without fetching messages or marking them read. */
    public function verifyInbox(): void { $this->examine('INBOX'); }

    public function folders(): array
    {
        $this->ready();
        $out=[];
        foreach ($this->command('LIST "" "*"') as $row) {
            if (!str_starts_with(strtoupper($row),'* LIST ')) continue;
            if (!preg_match('/^\* LIST \(([^()]*)\) (NIL|"[^"]*") ("(?:[^"\\\\]|\\\\.)*"|[^\s{}"]+)$/i',$row,$m)) {
                throw new RuntimeException('Unsupported IMAP LIST response.');
            }
            $name=$m[3];
            if ($name[0]==='"') $name=preg_replace('/\\\\(["\\\\])/','$1',substr($name,1,-1));
            $out[]=['name'=>$name,'flags'=>preg_split('/ +/',trim($m[1]),-1,PREG_SPLIT_NO_EMPTY),'delimiter'=>$m[2]==='NIL'?null:trim($m[2],'"')];
        }
        return $out;
    }

    public function summaries(string $mailbox, ?int $beforeUid, int $limit): array
    {
        if ($limit<1 || $limit>100 || ($beforeUid!==null && ($beforeUid<1 || $beforeUid>4294967295))) throw new RuntimeException('Invalid IMAP page.');
        $state=$this->examineState($mailbox);
        $validity=$state['validity'];
        if ($beforeUid===1 || $state['exists']===0) return [];
        // Fixed-size UID windows bound each SEARCH response even for dense mailboxes.
        // A sparse mailbox may require more work; fail explicitly rather than skip mail.
        if ($state['next']===null) throw new RuntimeException('Mailbox UIDNEXT unavailable.');
        $upper=min($state['next']-1,($beforeUid??4294967296)-1);
        $uids=[];
        for ($window=0;$window<32 && $upper>0 && count($uids)<$limit;$window++) {
            $lower=max(1,$upper-499);
            $found=[];
            foreach ($this->command('UID SEARCH UID '.$lower.':'.$upper) as $row) {
                if (!preg_match('/^\* SEARCH(?: ([0-9 ]+))?$/i',$row,$m)) continue;
                foreach (explode(' ',trim($m[1]??'')) as $uid) {
                    if ($uid==='') continue;
                    $id=(int)$uid;
                    if ($id<$lower || $id>$upper) throw new RuntimeException('IMAP search returned UID outside requested range.');
                    $found[$id]=$id;
                }
            }
            rsort($found,SORT_NUMERIC);
            foreach ($found as $id) $uids[]=$id;
            $upper=$lower-1;
        }
        if (count($uids)<$limit && $upper>0) throw new RuntimeException('Sparse mailbox pagination exceeds scan budget.');
        $uids=array_slice($uids,0,$limit);
        if ($uids===[]) return [];
        $out=[];
        foreach ($this->command('UID FETCH '.implode(',',$uids).' (UID FLAGS RFC822.SIZE)') as $row) {
            if (!preg_match('/^\* \d+ FETCH \(/i',$row)) continue;
            if (!preg_match('/\bUID (\d+)\b/i',$row,$u) || !preg_match('/\bRFC822\.SIZE (\d+)\b/i',$row,$s) ||
                !preg_match('/\bFLAGS \(([^()]*)\)/i',$row,$f) || !in_array((int)$u[1],$uids,true)) throw new RuntimeException('Unexpected IMAP summary.');
            $out[(int)$u[1]]=['uid'=>(int)$u[1],'uid_validity'=>$validity,'size'=>(int)$s[1],'flags'=>preg_split('/ +/',trim($f[1]),-1,PREG_SPLIT_NO_EMPTY)];
        }
        krsort($out,SORT_NUMERIC);
        return array_values($out);
    }

    /** Resumable bounded UID scan. Cursor is exclusive and must be paired with UIDVALIDITY.
     * An empty page may have a continuation in a sparse mailbox.
     */
    public function summaryPage(string $mailbox,?int $beforeUid,?int $uidValidity,int $limit):array
    {
        if ($limit<1 || $limit>100 || ($beforeUid!==null && ($beforeUid<1 || $beforeUid>4294967295))
            || (($beforeUid===null)!==($uidValidity===null))) throw new RuntimeException('Invalid IMAP page cursor.');
        $state=$this->examineState($mailbox);
        $validity=$state['validity'];
        if ($uidValidity!==null && $uidValidity!==$validity) throw new RuntimeException('Mailbox UIDVALIDITY changed.');
        if ($state['next']===null && $state['exists']!==0) throw new RuntimeException('Mailbox UIDNEXT unavailable.');
        $upper=$state['exists']===0?0:min($state['next']-1,($beforeUid??4294967296)-1);
        $uids=[];
        // At most four search commands per page, even if the UID range is sparse.
        for ($window=0;$window<4 && $upper>0 && count($uids)<$limit;$window++) {
            $lower=max(1,$upper-499);
            $found=[];
            $searchSeen=false;
            foreach ($this->command('UID SEARCH UID '.$lower.':'.$upper) as $row) {
                if (!preg_match('/^\* SEARCH(?: ([0-9 ]+))?$/i',$row,$m)) continue;
                if ($searchSeen) throw new RuntimeException('Duplicate IMAP search response.');
                $searchSeen=true;
                foreach (explode(' ',trim($m[1]??'')) as $uid) {
                    if ($uid==='') continue;
                    $id=(int)$uid;
                    if ($id<$lower || $id>$upper) throw new RuntimeException('IMAP search UID outside range.');
                    $found[$id]=$id;
                }
            }
            if (!$searchSeen) throw new RuntimeException('IMAP search result unavailable.');
            rsort($found,SORT_NUMERIC);
            foreach ($found as $id) {
                $uids[]=$id;
                if (count($uids)===$limit) break;
            }
            // Resume below the last consumed UID, not below the entire search window.
            $upper=count($uids)===$limit?end($uids)-1:$lower-1;
        }
        $out=[];
        if ($uids!==[]) foreach ($this->command('UID FETCH '.implode(',',$uids).' (UID FLAGS RFC822.SIZE)') as $row) {
            if (!preg_match('/^\* \d+ FETCH \(/i',$row)) continue;
            if (!preg_match('/\bUID (\d+)\b/i',$row,$u) || !preg_match('/\bRFC822\.SIZE (\d+)\b/i',$row,$s)
                || !preg_match('/\bFLAGS \(([^()]*)\)/i',$row,$f) || !in_array((int)$u[1],$uids,true))
                throw new RuntimeException('Unexpected IMAP summary.');
            $out[(int)$u[1]]=['uid'=>(int)$u[1],'uid_validity'=>$validity,'size'=>(int)$s[1],
                'flags'=>preg_split('/ +/',trim($f[1]),-1,PREG_SPLIT_NO_EMPTY)];
        }
        krsort($out,SORT_NUMERIC);
        return ['uid_validity'=>$validity,'messages'=>array_values($out),'next_before_uid'=>$upper>0?$upper+1:null];
    }

    public function fetchRaw(string $mailbox,int $uidValidity,int $uid,mixed $destination,int $maxBytes): void
    {
        if ($uid<1 || $uid>4294967295 || $maxBytes<1 || $maxBytes>26214400 || !is_resource($destination)) throw new RuntimeException('Invalid IMAP fetch.');
        if ($this->examine($mailbox)!==$uidValidity) throw new RuntimeException('Mailbox UIDVALIDITY changed.');
        $tag=$this->tag();
        $deadline=$this->wire->deadline();
        try {
            $this->wire->write($tag.' UID FETCH '.$uid." (UID BODY.PEEK[])\r\n",$deadline);
            $row=$this->wire->line($deadline);
            if (!preg_match('/^\* \d+ FETCH \(UID (\d+) BODY\[\] \{(\d+)\}$/i',$row,$m) || (int)$m[1]!==$uid || (int)$m[2]>$maxBytes) throw new RuntimeException('Unexpected or oversized IMAP message.');
            $this->wire->literal((int)$m[2],$destination,$deadline);
            if ($this->wire->line($deadline)!==')' || !preg_match('/^'.preg_quote($tag,'/').' OK(?: |$)/i',$this->wire->line($deadline))) throw new RuntimeException('Incomplete IMAP fetch.');
        } catch (\Throwable $e) { $this->close(); throw $e; }
    }

    public function close(): void { $this->authenticated=false; $this->wire->close(); }
}
