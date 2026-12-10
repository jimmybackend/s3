<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Explicit message mutations in a fresh authenticated account session. */
final class WritableImapSession extends ReadOnlyImapSession
{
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
        return ['updated'=>count($uids)];
    }

    private function moveDestination(string $action, ?string $destination): string
    {
        $this->ready();
        $supportsMove = false;
        foreach ($this->command('CAPABILITY') as $row) {
            if (preg_match('/^\* CAPABILITY (?:.* )?(?:MOVE|IMAP4REV2)(?: |$)/i', $row)) $supportsMove = true;
        }
        if (!$supportsMove) throw new RuntimeException('IMAP MOVE unavailable.');
        $targets = [];
        foreach ($this->folders() as $folder) {
            if (!$folder['selectable']) continue;
            if ($action === 'move' ? $folder['name'] === $destination : $folder['role'] === $action) {
                $targets[] = $folder['name'];
            }
        }
        if (count($targets) !== 1) throw new RuntimeException('IMAP destination unavailable or ambiguous.');
        return $targets[0];
    }
}
