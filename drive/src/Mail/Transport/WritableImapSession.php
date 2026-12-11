<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Explicit message mutations in a fresh authenticated account session. */
final class WritableImapSession extends ReadOnlyImapSession
{
    public function __construct(mixed $socket, MailEndpoint $endpoint, private readonly bool $institutional = false)
    {
        parent::__construct($socket, $endpoint);
    }

    public static function validateAction(string $mailbox, int $uidValidity, array $uids, string $action, ?string $destination): void
    {
        self::validatePage($mailbox, 1, $uidValidity, 1);
        if (!array_is_list($uids) || $uids === [] || count($uids) > 50 || count(array_unique($uids, SORT_REGULAR)) !== count($uids)
            || !in_array($action, ['read','unread','flag','unflag','archive','trash','move'], true)
            || (($action === 'move') !== ($destination !== null))) {
            throw new RuntimeException('Invalid IMAP message action.');
        }
        foreach ($uids as $uid) {
            if (!is_int($uid) || $uid < 1 || $uid > 4294967295) throw new RuntimeException('Invalid IMAP message UID.');
        }
        if ($destination !== null) self::validatePage($destination, null, null, 1);
    }

    public function updateMessages(string $mailbox, int $uidValidity, array $uids, string $action, ?string $destination): array
    {
        self::validateAction($mailbox, $uidValidity, $uids, $action, $destination);
        $target = null;
        if (in_array($action, ['move','archive','trash'], true)) {
            $target = $this->moveDestination($action, $destination);
            if ($target === $mailbox || (strcasecmp($target, 'INBOX') === 0 && strcasecmp($mailbox, 'INBOX') === 0)) {
                throw new RuntimeException('Select a different destination mailbox.');
            }
        }
        $state = $this->mailboxState($mailbox, true);
        if ($state['validity'] !== $uidValidity) throw new RuntimeException('Mailbox UIDVALIDITY changed.');

        $uidSet = implode(',', $uids);
        $found = [];
        foreach ($this->command('UID FETCH '.$uidSet.' (UID)') as $row) {
            if (preg_match('/^\* [0-9]+ FETCH \(.*\bUID ([1-9][0-9]{0,9})\b/i', $row, $match)
                && in_array((int)$match[1], $uids, true)) {
                $found[(int)$match[1]] = true;
            }
        }
        if (count($found) !== count($uids)) throw new RuntimeException('Mailbox messages changed.');

        if ($target !== null) {
            // A server can complete a subset before returning an error. Never retry automatically.
            $this->command('UID MOVE '.$uidSet.' '.$this->mailbox($target));
        } else {
            $operation = match ($action) {
                'read'=>'+FLAGS.SILENT (\Seen)',
                'unread'=>'-FLAGS.SILENT (\Seen)',
                'flag'=>'+FLAGS.SILENT (\Flagged)',
                'unflag'=>'-FLAGS.SILENT (\Flagged)',
            };
            $this->command('UID STORE '.$uidSet.' '.$operation);
        }
        $result = ['updated'=>count($uids)];
        if ($target !== null) $result['destination'] = $target;
        return $result;
    }

    /** One immutable INBOX UID. Never runs an unscoped EXPUNGE. */
    public function retainArchivedInbox(int $uidValidity, int $uid, string $digest, bool $apply): string
    {
        self::validatePage('INBOX', $uid, $uidValidity, 1);
        if (strlen($digest) !== 32) throw new RuntimeException('Invalid retention digest.');
        $state = $this->mailboxState('INBOX');
        if ($state['validity'] !== $uidValidity) throw new RuntimeException('Mailbox UIDVALIDITY changed.');

        if (!$this->containsRetentionUid($uid)) return 'missing';

        $source = tmpfile();
        if ($source === false) throw new RuntimeException('Retention spool unavailable.');
        try {
            $this->fetchRaw('INBOX', $uidValidity, $uid, $source, MailMessageReader::RAW_LIMIT);
            if (!fflush($source) || !hash_equals($digest, (string)hash_file('sha256', stream_get_meta_data($source)['uri'], true))) {
                throw new RuntimeException('IMAP bytes differ from the S3 archive.');
            }
        } finally {
            fclose($source);
        }
        if (!$apply) return 'verified';

        $supported = false;
        foreach ($this->command('CAPABILITY') as $row) {
            if (preg_match('/^\* CAPABILITY .*\bUIDPLUS(?: |$)/i', $row)) $supported = true;
        }
        if (!$supported) throw new RuntimeException('UID EXPUNGE unavailable for this mailbox.');
        $state = $this->mailboxState('INBOX', true);
        if ($state['validity'] !== $uidValidity) throw new RuntimeException('Mailbox UIDVALIDITY changed.');
        $this->command("UID STORE $uid +FLAGS.SILENT (\Deleted)");
        $this->command("UID EXPUNGE $uid");
        if ($this->containsRetentionUid($uid)) throw new RuntimeException('Local removal could not be confirmed.');
        return 'removed';
    }

    private function containsRetentionUid(int $uid): bool
    {
        $searched = false;
        foreach ($this->command("UID SEARCH UID $uid:$uid") as $row) {
            if (preg_match('/^\* SEARCH(?: ([0-9 ]+))?$/iD', $row, $match)) {
                if ($searched) throw new RuntimeException('Duplicate retention search response.');
                $searched = true;
                $found = trim($match[1] ?? '');
                if ($found !== '' && $found !== (string)$uid) throw new RuntimeException('Unexpected retention UID.');
            }
        }
        if (!$searched) throw new RuntimeException('Retention search unavailable.');
        return $found !== '';

    }

    public function appendSent(mixed $message, int $bytes, string $messageId): string
    {
        if (!is_resource($message) || $bytes < 1 || $bytes > 26214400
            || strlen($messageId) > 254 || !preg_match('/\A<[^<>\x00-\x20\x7f]+@[^<>\x00-\x20\x7f]+>\z/D', $messageId)) {
            throw new RuntimeException('Invalid sent message copy.');
        }
        $folder = $this->standardFolder('sent');
        if ($folder === null) return 'unavailable';
        $this->mailboxState($folder);
        $searched = false;
        foreach ($this->command('UID SEARCH HEADER Message-ID "'.addcslashes($messageId, "\\\"").'"') as $row) {
            if (preg_match('/^\* SEARCH(?: ([0-9 ]+))?$/iD', $row, $matches)) {
                $searched = true;
                if (trim($matches[1] ?? '') !== '') return 'already_stored';
            }
        }
        if (!$searched || !rewind($message)) return 'unavailable';

        $tag = $this->tag();
        $deadline = $this->wire->deadline();
        $started = false;
        try {
            $this->wire->write($tag.' APPEND '.$this->mailbox($folder).' (\Seen) {'.$bytes."}\r\n", $deadline);
            for ($i = 0; $i < 32; $i++) {
                $line = $this->wire->line($deadline);
                if (preg_match('/^'.preg_quote($tag,'/').' (OK|NO|BAD)(?: |$)/i', $line, $status)) {
                    return strtoupper($status[1]) === 'OK' && $started ? 'stored' : 'unavailable';
                }
                if (!$started && preg_match('/^\+(?: |$)/', $line)) {
                    $started = true;
                    while ($bytes > 0) {
                        $chunk = fread($message, min(16384, $bytes));
                        if ($chunk === false || $chunk === '') throw new RuntimeException('Sent message spool changed.');
                        $bytes -= strlen($chunk);
                        $this->wire->write($chunk, $deadline);
                    }
                    $this->wire->write("\r\n", $deadline);
                    continue;
                }
                if (!str_starts_with($line, '* ') || preg_match('/^\* BYE(?: |$)/i', $line)
                    || preg_match('/\{[0-9]+\+?\}$/', $line)) throw new RuntimeException('Unexpected APPEND response.');
            }
        } catch (\Throwable) {
            $this->close();
        }
        return $started ? 'unknown' : 'unavailable';
    }

    private function moveDestination(string $action, ?string $destination): string
    {
        $this->ready();
        $supportsMove = false;
        foreach ($this->command('CAPABILITY') as $row) {
            if (preg_match('/^\* CAPABILITY (?:.* )?(?:MOVE|IMAP4REV2)(?: |$)/i', $row)) $supportsMove = true;
        }
        if (!$supportsMove) throw new RuntimeException('IMAP MOVE unavailable.');
        if ($action !== 'move') {
            return $this->standardFolder($action) ?? throw new RuntimeException('IMAP destination unavailable or ambiguous.');
        }
        foreach ($this->folders() as $folder) {
            if ($folder['selectable'] && $folder['name'] === $destination) return $destination;
        }
        throw new RuntimeException('IMAP destination unavailable.');
    }

    private function standardFolder(string $role): ?string
    {
        $names = match ($role) {
            'sent'=>['Sent', 'Sent Items', 'Sent Mail', 'Enviados'],
            'trash'=>['Trash', 'Deleted Items', 'Papelera'],
            'archive'=>['Archive', 'Archived', 'Archivados'],
        };
        $aliasesByName = array_map('strtolower', $names);
        $folders = $this->folders();
        $targets = [];
        $aliases = [];
        foreach ($folders as $folder) {
            if (!$folder['selectable']) continue;
            if ($folder['role'] === $role) $targets[] = $folder['name'];
            $parts = $folder['delimiter'] ? explode($folder['delimiter'], $folder['name']) : [$folder['name']];
            $leaf = strtolower(end($parts));
            if ($folder['role'] === null && in_array($leaf, $aliasesByName, true)) {
                $aliases[] = $folder['name'];
            }
        }
        $targets = $targets ?: $aliases;
        if (count($targets) === 1) return $targets[0];
        if ($targets !== [] || !$this->institutional) return null;

        $name = $names[0];
        foreach ($folders as $folder) {
            if (strcasecmp($folder['name'], $name) === 0) return null;
        }
        $this->command('CREATE '.$this->mailbox($name));
        return $name;
    }
}
