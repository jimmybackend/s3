<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialKeyFile, MailRuntimeImap};
use ArcadeCloud\Drive\Mail\MailRuntimeCapacity;
use ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig;
use ArcadeCloud\Drive\Mail\Transport\{MailMessageReader, MailparseMimeDecoder};
use RuntimeException;
use Throwable;

final class MailScheduledArchiveWorker
{
    public function __construct(private readonly DriveApplication $app)
    {
    }

    public function run(?array $receipt = null): array
    {
        $config = MailDesktopConfig::load();
        $automatic = self::isEnabled($config);
        $periodic = self::backupEnabled($config);
        if (!$automatic && !$periodic) return ['state'=>'disabled', 'saved'=>0];

        $db = $this->app->db();
        if ($receipt !== null) {
            if (!$automatic) return ['state'=>'disabled', 'saved'=>0];
            [$owner, $account] = $receipt;
            $jobs = new MailArchiveJobRepository($db, false, false, true);
            if (!$jobs->wakeReceipt($owner, $account)) return ['state'=>'idle', 'saved'=>0];
            $target = ['owner_id'=>$owner, 'account_id'=>$account, 'direction'=>'received'];
            $mode = 'receipt';
        } else {
            $queue = [];
            if ($automatic) {
                $queue['messages'] = new MailArchiveJobRepository($db, false, false, true);
                $queue['attachments'] = new MailArchiveJobRepository($db, true, false, true);
            }
            if ($periodic) $queue['backup'] = new MailArchiveJobRepository($db, false, true);
            $target = null;
            $mode = null;
            foreach ($queue as $kind => $repository) {
                $repository->seed();
                $candidate = $repository->next();
                if ($candidate !== null && ($target === null || $candidate['next_run_at'] < $target['next_run_at'])) {
                    $mode = $kind;
                    $target = $candidate;
                }
            }
            if ($target === null) return ['state'=>'idle', 'saved'=>0];
            $jobs = $queue[$mode];
        }
        $saveAttachments = $mode === 'attachments';
        $backup = $mode === 'backup';

        $owner = (int)$target['owner_id'];
        $account = (int)$target['account_id'];
        $direction = $target['direction'];
        try {
            return (new MailRuntimeCapacity($db))->run($owner, function () use ($jobs, $owner, $account, $direction, $saveAttachments, $backup, $receipt): array {
                $job = $jobs->due($owner, $account, $direction);
                if ($job === null || ($receipt !== null && $job['provider'] !== 'institutional') || !$this->jobEnabled($backup)) return ['state'=>'idle', 'saved'=>0];

                $saved = 0;
                try {
                    $keys = MailCredentialKeyFile::load();
                    $imap = new MailRuntimeImap($this->app->db(), $owner, $keys);
                    $revision = (int)$job['config_revision'];
                    $role = $direction === 'received' ? 'inbox' : 'sent';
                    $mailbox = $this->folder($imap->folders($account, $revision), $role);
                    if ($mailbox === null) {
                        $jobs->record($owner, $account, $direction, null, null, null, 60);
                        return ['state'=>'folder_unavailable', 'saved'=>0];
                    }

                    if ($receipt !== null) {
                        return $this->archiveLatestReceipts($imap, $owner, $account, $revision, $mailbox);
                    }

                    $sameFolder = $job['mailbox'] === $mailbox;
                    $validity = $sameFolder && $job['uid_validity'] !== null ? (int)$job['uid_validity'] : null;
                    $window = $imap->archiveWindow($account, $revision, $mailbox, $validity, $sameFolder ? (int)$job['last_uid'] : 0);
                    $store = new MailArchiveStore($this->app);
                    if ($saveAttachments && $window['uids'] !== []) {
                        $uid = $window['uids'][0];
                        $offset = $validity === $window['validity'] && (int)$job['last_uid'] + 1 === $uid
                            ? (int)$job['part_offset'] : 0;
                        $eml = $imap->exportEml($account, $revision, $mailbox, $window['validity'], $uid);
                        try {
                            if ($eml['kind'] !== $direction) throw new RuntimeException('Scheduled archive direction changed.');
                            $page = $this->saveAttachments($store, $owner, $account, $revision, $mailbox, $window['validity'], $uid, $eml['stream'], $offset);
                        } finally {
                            fclose($eml['stream']);
                        }
                        $saved = $page['saved'];
                        $pending = $page['offset'] < $page['total'];
                        $remainingUids = count($window['uids']) > 1;
                        $through = $pending ? $uid - 1 : ($remainingUids ? $uid : $window['through']);
                        $delay = $pending || $remainingUids || $window['more'] ? 1 : 15;
                        $jobs->record($owner, $account, $direction, $mailbox, $window['validity'], $through, $delay,
                            $pending ? $page['offset'] : 0);
                        return ['state'=>'processed_attachments', 'saved'=>$saved];
                    }

                    foreach ($window['uids'] as $uid) {
                        if (!$this->jobEnabled($backup)) return ['state'=>'disabled', 'saved'=>$saved];
                        $file = $imap->exportEml($account, $revision, $mailbox, $window['validity'], $uid);
                        try {
                            if ($file['kind'] !== $direction || !$this->jobEnabled($backup)) {
                                throw new RuntimeException('Scheduled archive direction or configuration changed.');
                            }
                            $identity = [$mailbox, $window['validity'], $uid, null];
                            if ($backup) {
                                $store->saveBackup($owner, $account, $revision, $identity, $file, $keys);
                            } else {
                                $store->save($owner, $account, $revision, $identity, $file);
                            }
                        } finally {
                            fclose($file['stream']);
                        }
                        $jobs->record($owner, $account, $direction, $mailbox, $window['validity'], $uid, 0);
                        $saved++;
                    }
                    $interval = $backup ? 60 * (int)$job['backup_interval_hours'] : 15;
                    $jobs->record($owner, $account, $direction, $mailbox, $window['validity'], $window['through'],
                        $window['more'] ? 1 : $interval, 0);
                    return ['state'=>$backup ? 'processed_backup' : 'processed', 'saved'=>$saved];
                } catch (Throwable $error) {
                    $quota = $error instanceof RuntimeException && $error->getCode() === 413;
                    if ($receipt === null) $jobs->record($owner, $account, $direction, null, null, null, $quota ? 60 : 15);
                    return ['state'=>$quota ? 'quota' : 'retry', 'saved'=>$saved];
                }
            });
        } catch (RuntimeException $error) {
            if ($error->getCode() === 429) return ['state'=>'busy', 'saved'=>0];
            throw $error;
        }
    }

    private function archiveLatestReceipts(MailRuntimeImap $imap, int $owner, int $account, int $revision, string $mailbox): array
    {
        $page = $imap->summaryPage($account, $revision, $mailbox, null, null, 3);
        $store = new MailArchiveStore($this->app);
        $saved = 0;
        foreach ($page['messages'] as $message) {
            if (!self::isEnabled(MailDesktopConfig::load())) break;
            $uid = $message['uid'];
            $validity = $message['uid_validity'];
            $file = $imap->exportEml($account, $revision, $mailbox, $validity, $uid);
            try {
                if ($file['kind'] !== 'received' || !self::isEnabled(MailDesktopConfig::load())) break;
                $store->save($owner, $account, $revision, [$mailbox, $validity, $uid, null], $file);
                $saved++;
                $offset = 0;
                do {
                    $parts = $this->saveAttachments($store, $owner, $account, $revision, $mailbox, $validity, $uid, $file['stream'], $offset);
                    $offset = $parts['offset'];
                } while ($offset < $parts['total']);
            } finally {
                fclose($file['stream']);
            }
        }
        return ['state'=>'processed_receipt', 'saved'=>$saved];
    }

    private function saveAttachments(
        MailArchiveStore $store, int $owner, int $account, int $revision,
        string $mailbox, int $validity, int $uid, mixed $eml, int $offset
    ): array {
        if (!extension_loaded('mbstring')) throw new RuntimeException('Attachment decoder unavailable.');
        $reader = new MailMessageReader(new MailparseMimeDecoder());
        $page = $reader->attachmentPage($eml, $offset);
        foreach ($page['parts'] as $part) {
            if (!self::isEnabled(MailDesktopConfig::load())) throw new RuntimeException('Scheduled archive disabled.');
            $target = tmpfile();
            if ($target === false) throw new RuntimeException('Attachment spool unavailable.');
            try {
                if (!rewind($eml)) throw new RuntimeException('Archive EML source unavailable.');
                $metadata = $reader->extractAttachment($eml, $part['part_id'], $target);
                $store->save($owner, $account, $revision, [$mailbox, $validity, $uid, $part['part_id']],
                    $metadata + ['kind'=>'attachment', 'stream'=>$target]);
            } finally {
                fclose($target);
            }
        }

        $saved = count($page['parts']);
        return ['saved'=>$saved, 'offset'=>$offset + $saved, 'total'=>$page['total']];
    }

    public static function isEnabled(array $config): bool
    {
        return ($config['enabled'] ?? false) === true
            && ($config['runtime_enabled'] ?? false) === true
            && ($config['archive']['enabled'] ?? false) === true
            ;
    }

    public static function backupEnabled(array $config): bool
    {
        return ($config['enabled'] ?? false) === true
            && ($config['runtime_enabled'] ?? false) === true
            && ($config['archive']['enabled'] ?? false) === true
            && ($config['backup']['enabled'] ?? false) === true;
    }

    private function jobEnabled(bool $backup): bool
    {
        $config = MailDesktopConfig::load();
        return $backup ? self::backupEnabled($config) : self::isEnabled($config);
    }

    private function folder(array $folders, string $role): ?string
    {
        foreach ($folders as $folder) {
            if ($folder['selectable'] && $folder['role'] === $role) return $folder['name'];
        }
        return null;
    }
}
