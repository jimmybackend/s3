<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Read-only subset of IMAP4. Unsupported response shapes fail closed.
 * Only create with a connector-owned TLS stream for the authorized account.
 */
class ReadOnlyImapSession implements ImapTransport
{
    private const SUMMARY_HEADERS = 'FROM TO SUBJECT DATE CONTENT-TYPE CONTENT-DISPOSITION MESSAGE-ID REFERENCES IN-REPLY-TO';
    private const SUMMARY_HEADER_BYTES = 4096;

    protected MailWire $wire;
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

    protected function tag(): string { return sprintf('M%08d',++$this->sequence); }
    protected function ready(): void { if (!$this->authenticated) throw new RuntimeException('IMAP authentication required.'); }

    protected function command(string $command, ?string $literal = null): array
    {
        $tag = $this->tag();
        $deadline = $this->wire->deadline();
        try {
            $suffix = $literal === null ? '' : ' {'.strlen($literal).'}';
            $this->wire->write($tag.' '.$command.$suffix."\r\n",$deadline);
            $rows = [];
            $bytes = 0;
            for ($i=0;$i<2048;$i++) {
                $row = $this->wire->line($deadline);
                $bytes += strlen($row);
                if ($bytes > 262144 || preg_match('/\{\d+\+?\}$/',$row)) throw new RuntimeException('Unsupported IMAP response.');
                if ($literal !== null && preg_match('/^\+(?: |$)/', $row)) {
                    $this->wire->write($literal."\r\n", $deadline);
                    $literal = null;
                    continue;
                }
                if (preg_match('/^'.preg_quote($tag,'/').' OK(?: |$)/i',$row)) {
                    if ($literal !== null) throw new RuntimeException('IMAP command skipped its literal.');
                    return $rows;
                }
                if (!str_starts_with($row,'* ') || preg_match('/^\* BYE(?: |$)/i',$row)) throw new RuntimeException('IMAP command rejected.');
                $rows[]=$row;
            }
            throw new RuntimeException('IMAP response exceeds bounds.');
        } catch (\Throwable $e) { $this->close(); throw $e; }
    }

    protected function mailbox(string $mailbox): string
    {
        if ($mailbox === '' || strlen($mailbox)>512 || preg_match('/[^\x20-\x7e]/',$mailbox)) {
            throw new RuntimeException('Unsupported mailbox name encoding.');
        }
        return '"'.addcslashes($mailbox,"\\\"").'"';
    }

    protected function mailboxState(string $mailbox, bool $write = false): array
    {
        $this->ready();
        $validity=null; $exists=null; $next=null;
        foreach ($this->command(($write ? 'SELECT ' : 'EXAMINE ').$this->mailbox($mailbox)) as $row) {
            if (preg_match('/^\* OK \[UIDVALIDITY ([1-9][0-9]{0,9})\]/i',$row,$m) && (int)$m[1]<=4294967295) $validity=(int)$m[1];
            if (preg_match('/^\* OK \[UIDNEXT ([1-9][0-9]{0,9})\]/i',$row,$m) && (int)$m[1]<=4294967295) $next=(int)$m[1];
            if (preg_match('/^\* ([0-9]{1,10}) EXISTS$/i',$row,$m) && (int)$m[1]<=4294967295) $exists=(int)$m[1];
        }
        if ($validity===null) throw new RuntimeException('Mailbox UIDVALIDITY unavailable.');
        return ['validity'=>$validity,'exists'=>$exists,'next'=>$next];
    }

    private function examine(string $mailbox): int
    {
        return $this->mailboxState($mailbox)['validity'];
    }

    /** Verify read-only INBOX access without fetching messages or marking them read. */
    public function verifyInbox(): void { $this->examine('INBOX'); }

    public function folders(): array
    {
        $this->ready();
        $list = 'LIST "" "*"';
        foreach ($this->command('CAPABILITY') as $row) {
            if (preg_match('/^\* CAPABILITY (?:.* )?SPECIAL-USE(?: |$)/i', $row)) {
                $list .= ' RETURN (SPECIAL-USE)';
                break;
            }
        }
        $out=[];
        foreach ($this->command($list) as $row) {
            if (!str_starts_with(strtoupper($row),'* LIST ')) continue;
            if (!preg_match('/^\* LIST \(([^()]*)\) (NIL|"[^"]*") ("(?:[^"\\\\]|\\\\.)*"|[^\s{}"]+)$/i',$row,$m)) {
                throw new RuntimeException('Unsupported IMAP LIST response.');
            }
            $name=$m[3];
            if ($name[0]==='"') $name=preg_replace('/\\\\(["\\\\])/','$1',substr($name,1,-1));
            $flags = preg_split('/ +/', trim($m[1]), -1, PREG_SPLIT_NO_EMPTY);
            $normalized = array_map('strtolower', $flags);
            $role = null;
            $selectable = !in_array('\noselect', $normalized, true) && !in_array('\nonexistent', $normalized, true);
            if ($selectable) {
                $role = strcasecmp($name, 'INBOX') === 0 ? 'inbox' : null;
                foreach (['\sent', '\drafts', '\trash', '\junk', '\archive'] as $attribute) {
                    if ($role === null && in_array($attribute, $normalized, true)) $role = substr($attribute, 1);
                }
            }
            $out[] = ['name'=>$name, 'flags'=>$flags, 'delimiter'=>strcasecmp($m[2], 'NIL')===0?null:trim($m[2],'"'),
                'role'=>$role, 'selectable'=>$selectable];
        }
        return $out;
    }

    public function summaries(string $mailbox, ?int $beforeUid, int $limit): array
    {
        if ($limit<1 || $limit>100 || ($beforeUid!==null && ($beforeUid<1 || $beforeUid>4294967295))) throw new RuntimeException('Invalid IMAP page.');
        $state=$this->mailboxState($mailbox);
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
    public function summaryPage(string $mailbox, ?int $beforeUid, ?int $uidValidity, int $limit, string $search = '', string $filter = 'all'): array
    {
        self::validatePage($mailbox, $beforeUid, $uidValidity, $limit);
        self::validateSearch($search, $filter);
        $criteria = match ($filter) {
            'unread'=>' UNSEEN',
            'read'=>' SEEN',
            'flagged'=>' FLAGGED',
            default=>'',
        };
        $searchPrefix = $search === '' ? 'UID SEARCH UID ' : 'UID SEARCH CHARSET UTF-8 UID ';
        $literal = $search === '' ? null : $search;
        $state=$this->mailboxState($mailbox);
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
            $command = $searchPrefix.$lower.':'.$upper.$criteria.($literal === null ? '' : ' TEXT');
            foreach ($this->command($command, $literal) as $row) {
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
        if ($out !== []) {
            $headers = $this->summaryHeaders(array_keys($out));
            // A message can disappear between the metadata and header commands.
            foreach (array_intersect_key($out, $headers) as $uid => $message) {
                $message['seen'] = in_array('\\seen', array_map('strtolower', $message['flags']), true);
                $out[$uid] = $message + $headers[$uid];
            }
            $out = array_intersect_key($out, $headers);
        }
        krsort($out,SORT_NUMERIC);
        return ['uid_validity'=>$validity,'messages'=>array_values($out),'next_before_uid'=>$upper>0?$upper+1:null];
    }

    /** Fetch only selected headers, with a hard per-message limit and no \Seen side effect. */
    private function summaryHeaders(array $uids): array
    {
        $tag = $this->tag();
        $deadline = $this->wire->deadline();
        $out = [];
        $literalPattern = '/(?<=\s|\()BODY\[HEADER\.FIELDS \(([^()]*)\)\](?:<0>)? \{([0-9]{1,5})\}$/iD';
        try {
            $this->wire->write($tag.' UID FETCH '.implode(',', $uids).' (UID BODY.PEEK[HEADER.FIELDS ('
                .self::SUMMARY_HEADERS.')]<0.'.self::SUMMARY_HEADER_BYTES.">)\r\n", $deadline);
            for ($i = 0; $i < 2048; $i++) {
                $row = $this->wire->line($deadline);
                if (preg_match('/^'.preg_quote($tag, '/').' OK(?: |$)/i', $row)) return $out;
                if (!str_starts_with($row, '* ') || preg_match('/^\* BYE(?: |$)/i', $row)) {
                    throw new RuntimeException('IMAP header fetch rejected.');
                }
                if (!preg_match('/^\* [0-9]+ FETCH \(/i', $row, $prefix)
                    || !preg_match($literalPattern, $row, $literal, PREG_OFFSET_CAPTURE)) {
                    if (preg_match('/\{[0-9]+\+?\}$/', $row)) throw new RuntimeException('Unexpected IMAP header literal.');
                    continue;
                }
                $fields = explode(' ', strtoupper($literal[1][0]));
                $expectedFields = explode(' ', self::SUMMARY_HEADERS);
                if (count($fields) !== count($expectedFields) || array_diff($expectedFields, $fields) || (int)$literal[2][0] > self::SUMMARY_HEADER_BYTES) {
                    throw new RuntimeException('Unexpected IMAP header literal.');
                }
                $stage = fopen('php://memory', 'w+b');
                if ($stage === false) throw new RuntimeException('IMAP header buffer unavailable.');
                try {
                    $this->wire->literal((int)$literal[2][0], $stage, $deadline);
                    rewind($stage);
                    $raw = stream_get_contents($stage);
                    if ($raw === false) throw new RuntimeException('IMAP header buffer unavailable.');
                } finally {
                    fclose($stage);
                }
                $suffix = $this->wire->line($deadline);
                $before = substr($row, strlen($prefix[0]), $literal[0][1] - strlen($prefix[0]));
                $attributes = trim($before.' '.$suffix);
                if (!preg_match('/^UID ([1-9][0-9]{0,9})\s*\)$/iD', $attributes, $match)) {
                    throw new RuntimeException('Unexpected IMAP header identity.');
                }
                $uid = (int)$match[1];
                if (!in_array($uid, $uids, true) || isset($out[$uid])) throw new RuntimeException('Unexpected IMAP header UID.');
                $out[$uid] = self::parseSummaryHeaders($raw);
            }
            throw new RuntimeException('IMAP header response exceeds bounds.');
        } catch (\Throwable $error) {
            $this->close();
            throw $error;
        }
    }

    public static function parseSummaryHeaders(string $raw): array
    {
        $fields = ['from'=>null, 'to'=>null, 'subject'=>null, 'date'=>null, 'has_attachments'=>null, 'thread_keys'=>[]];
        if ($raw !== "\r\n" && !str_ends_with($raw, "\r\n\r\n")) return $fields;
        $unfolded = preg_replace('/\r\n[ \t]+/', ' ', $raw);
        foreach (explode("\r\n", $unfolded) as $line) {
            if (!str_contains($line, ':')) continue;
            [$name, $value] = explode(':', $line, 2);
            $name = strtolower($name);
            $value = trim($value);
            if (in_array($name, ['from', 'to', 'subject', 'date'], true) && $fields[$name] === null) {
                if ($name !== 'date' && function_exists('iconv_mime_decode')) {
                    $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
                    if (is_string($decoded)) $value = $decoded;
                }
                $fields[$name] = preg_replace('/[\x00-\x1f\x7f]/', ' ', $value);
            }
            if (in_array($name, ['message-id', 'references', 'in-reply-to'], true)) {
                preg_match_all('/<[^<>\s@]+@[^<>\s@]+>/', $value, $identifiers);
                $limit = $name === 'message-id' ? 1 : 19;
                foreach (array_slice($identifiers[0], 0, $limit) as $identifier) {
                    if (strlen($identifier) <= 254 && count($fields['thread_keys']) < 24) {
                        $fields['thread_keys'][] = hash('sha256', $identifier);
                    }
                }
            }
            if (($name === 'content-type' && preg_match('/^multipart\/mixed(?:\s*;|$)/i', $value))
                || ($name === 'content-disposition' && preg_match('/^attachment(?:\s*;|$)/i', $value))) {
                $fields['has_attachments'] = true;
            }
        }
        return $fields;
    }

    public static function validateSearch(string $search, string $filter): void
    {
        if (strlen($search) > 240 || !preg_match('//u', $search) || preg_match('/[\x00-\x1f\x7f]/', $search)
            || !in_array($filter, ['all', 'unread', 'read', 'flagged'], true)) {
            throw new RuntimeException('Invalid IMAP mailbox search.');
        }
    }

    public static function validatePage(string $mailbox, ?int $beforeUid, ?int $uidValidity, int $limit): void
    {
        if ($mailbox === '' || strlen($mailbox) > 512 || preg_match('/[^\x20-\x7e]/', $mailbox)
            || $limit < 1 || $limit > 100
            || ($beforeUid === null) !== ($uidValidity === null)
            || ($beforeUid !== null && ($beforeUid < 1 || $beforeUid > 4294967295))
            || ($uidValidity !== null && ($uidValidity < 1 || $uidValidity > 4294967295))) {
            throw new RuntimeException('Invalid IMAP page cursor.');
        }
    }

    /** Bounded ascending UID scan for scheduled copies, without opening message content. */
    public function archiveWindow(string $mailbox, ?int $previousValidity, int $after): array
    {
        $state = $this->mailboxState($mailbox);
        $validity = $state['validity'];
        $after = $previousValidity === $validity ? $after : 0;
        if ($state['exists'] === 0) return ['validity'=>$validity, 'through'=>$after, 'uids'=>[], 'more'=>false];
        if ($state['next'] === null || $after > $state['next'] - 1) {
            throw new RuntimeException('Archive mailbox UID cursor unavailable.');
        }
        $latest = $state['next'] - 1;
        $upper = min($latest, $after + 500);
        if ($upper === $after) return ['validity'=>$validity, 'through'=>$after, 'uids'=>[], 'more'=>false];

        $uids = null;
        $lower = $after + 1;
        foreach ($this->command("UID SEARCH UID $lower:$upper") as $row) {
            if (!preg_match('/^\* SEARCH(?: ([0-9 ]+))?$/i', $row, $matches)) continue;
            if ($uids !== null) throw new RuntimeException('Duplicate IMAP search response.');
            $uids = [];
            foreach (explode(' ', trim($matches[1] ?? '')) as $token) {
                if ($token === '') continue;
                $uid = (int)$token;
                if ($uid < $lower || $uid > $upper) throw new RuntimeException('IMAP search UID outside range.');
                $uids[$uid] = $uid;
            }
        }
        if ($uids === null) throw new RuntimeException('Archive search response unavailable.');
        sort($uids, SORT_NUMERIC);
        $selected = array_slice($uids, 0, 3);
        $through = count($uids) > count($selected) ? $selected[2] : $upper;
        return ['validity'=>$validity, 'through'=>$through, 'uids'=>$selected, 'more'=>$through < $latest];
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
            if (!preg_match('/^\* \d+ FETCH \((?:UID (\d+) )?BODY\[\] \{(\d+)\}$/i', $row, $matches)
                || ($matches[1] !== '' && (int)$matches[1] !== $uid)
                || (int)$matches[2] < 1 || (int)$matches[2] > $maxBytes) {
                throw new RuntimeException('Unexpected or oversized IMAP message.');
            }
            $this->wire->literal((int)$matches[2], $destination, $deadline);
            $closing = $this->wire->line($deadline);
            $correctUid = $matches[1] !== ''
                ? $closing === ')'
                : preg_match('/^ UID (\d+)\)$/i', $closing, $tail) && (int)$tail[1] === $uid;
            if (!$correctUid || !preg_match('/^'.preg_quote($tag, '/').' OK(?: |$)/i', $this->wire->line($deadline))) {
                throw new RuntimeException('Incomplete IMAP fetch.');
            }
        } catch (\Throwable $e) { $this->close(); throw $e; }
    }

    public function close(): void { $this->authenticated=false; $this->wire->close(); }
}
