<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail;

use ArcadeCloud\Drive\Mail\Archive\{MailArchiveJobRepository, MailArchiveStore, MailHistoryIndex, MailScheduledArchivePreferences, MailScheduledArchiveWorker};
use ArcadeCloud\Drive\Mail\Accounts\{MailAccountRepository, MailCredentialKeyFile, MailRuntimeImap};
use ArcadeCloud\Drive\Mail\Setup\{MailDesktopConfig, MailImapActivation, MailSetupHttpGuard};
use ArcadeCloud\Drive\Security\SessionManager;
use mysqli;
use RuntimeException;
use Throwable;

final class MailInboxController
{
    public function __construct(private readonly mysqli $db, private readonly MailArchiveStore $archive)
    {
    }

    public function handle(SessionManager $session, array $server, callable $readBody, callable $sendAttachment): array
    {
        $session->start();
        try {
            $owner = $session->userId();
            if (!$session->isAuthenticated() || $owner < 1) throw new RuntimeException('Mail session unavailable.', 401);
            MailSetupHttpGuard::authorize($server, (string)$session->get('mail_runtime_csrf', ''));
            $config = MailDesktopConfig::load();
            if (($config['enabled'] ?? false) !== true || ($config['runtime_enabled'] ?? false) !== true) {
                throw new RuntimeException('Mail runtime unavailable.', 503);
            }
            $body = $readBody();
            if (!is_string($body) || strlen($body) > 4096) throw new RuntimeException('Invalid request size.', 413);
            try {
                $input = json_decode($body, true, 4, JSON_THROW_ON_ERROR);
                if (!is_array($input)) throw new RuntimeException('Invalid JSON.');
                $request = MailInboxRequest::parse($input);
            } catch (Throwable) {
                throw new RuntimeException('Invalid mail request.', 400);
            }
            if ($request['action'] !== 'accounts') {
                $now = microtime(true);
                if ((float)$session->get('mail_runtime_last_attempt', 0) > $now - 0.25) {
                    throw new RuntimeException('Mail runtime busy.', 429);
                }
                $session->set('mail_runtime_last_attempt', $now);
            }
        } finally {
            $session->closeWrite();
        }
        if ($request['action'] === 'accounts') return $this->accounts($owner, $config['providers'] ?? []);
        if (in_array($request['action'], ['history','sent_history'], true)) {
            return $this->archive->history($owner, $request['before'], $request['account'] ?? null);
        }
        if (in_array($request['action'], ['history_preview','history_attachment'], true)) {
            return (new MailRuntimeCapacity($this->db))->run($owner, function () use ($owner, $request, $sendAttachment): array {
                $part = $request['part_id'] ?? null;
                $result = $this->archive->readHistory($owner, $request['catalog_id'], $part);
                if ($part === null) return $result;
                try {
                    $sendAttachment($result);
                } finally {
                    fclose($result['stream']);
                }
                return [];
            });
        }
        if ($request['action'] === 'history_archive_attachment') {
            return (new MailRuntimeCapacity($this->db))->run($owner, fn(): array =>
                $this->archive->saveHistoryAttachment($owner, $request['catalog_id'], $request['part_id']));
        }
        if (in_array($request['action'], ['archive_preferences', 'archive_preferences_save'], true)) {
            if (!MailScheduledArchiveWorker::isEnabled($config) && !MailScheduledArchiveWorker::backupEnabled($config)) {
                throw new RuntimeException('Automatic archive disabled.', 503);
            }
            $preferences = new MailScheduledArchivePreferences($this->db, $owner);
            $account = $request['account'];
            $revision = $request['revision'];
            if ($request['action'] === 'archive_preferences') {
                $values = $preferences->read($account, $revision);
                return MailScheduledArchiveWorker::isEnabled($config) ? array_replace($values, ['received'=>true,'sent'=>true,'attachments'=>true]) : $values;
            }
            return (new MailRuntimeCapacity($this->db))->run($owner, static fn(): array =>
                $preferences->save($account, $revision, true, true, true,
                    $request['periodic_backup'], $request['backup_interval_hours']));
        }
        if ($request['action'] === 'archive' && ($config['archive']['enabled'] ?? false) !== true) {
            throw new RuntimeException('Mail archive unavailable.', 503);
        }
        return (new MailRuntimeCapacity($this->db))->run($owner, function () use ($owner, $request, $sendAttachment, $config): array {
            $key = MailCredentialKeyFile::load();
            $account = $request['account'];
            $revision = $request['revision'];
            if ($request['action'] === 'activate') {
                (new MailImapActivation($this->db, $owner, $key))->activate($account, $revision);
                return ['status'=>'ready'];
            }
            $imap = new MailRuntimeImap($this->db, $owner, $key);
            if ($request['action'] === 'attachment') {
                $download = $imap->attachment($account, $revision, $request['mailbox'], $request['uid_validity'],
                    $request['uid'], $request['part_id']);
                try {
                    $sendAttachment($download);
                } finally {
                    fclose($download['stream']);
                }
                return [];
            }
            if ($request['action'] === 'archive') {
                $part = $request['part_id'];
                $file = $part === null
                    ? $imap->exportEml($account, $revision, $request['mailbox'], $request['uid_validity'], $request['uid'])
                    : $imap->attachment($account, $revision, $request['mailbox'], $request['uid_validity'], $request['uid'], $part) + ['kind'=>'attachment'];
                try {
                    $identity = [$request['mailbox'], $request['uid_validity'], $request['uid'], $part];
                    return $this->archive->save($owner, $account, $revision, $identity, $file);
                } finally {
                    fclose($file['stream']);
                }
            }
            if ($request['action'] === 'preview') {
                $mailbox = $request['mailbox'];
                $validity = $request['uid_validity'];
                $uid = $request['uid'];
                $preview = $imap->preview($account, $revision, $mailbox, $validity, $uid);
                if (($config['archive']['enabled'] ?? false) === true) {
                    try {
                        $preview['hide_manual_archive'] = (new MailHistoryIndex($this->db, $owner))->containsMessage($account, $mailbox, $validity, $uid)
                            || (MailScheduledArchiveWorker::isEnabled($config)
                                && (new MailArchiveJobRepository($this->db))->coversUpcomingMessage($owner, $account, $mailbox, $validity, $uid));
                    } catch (RuntimeException) {
                        // Reading mail still works while archive storage is unavailable.
                    }
                }
                return $preview;
            }
            return match ($request['action']) {
                'folders'=>$imap->folders($account, $revision),
                'page'=>$imap->summaryPage($account, $revision, $request['mailbox'], $request['before_uid'],
                    $request['uid_validity'], 25, $request['search'], $request['filter']),
                'update'=>$imap->updateMessages($account, $revision, $request['mailbox'], $request['uid_validity'],
                    $request['uids'], $request['operation'], $request['destination']),
            };
        });
    }

    private function accounts(int $owner, array $providers): array
    {
        $accounts = [];
        foreach ((new MailAccountRepository($this->db, $owner))->listAccounts() as $row) {
            $provider = match ($row['provider']) {
                'gmail'=>'google_oauth',
                'microsoft'=>'microsoft_oauth',
                default=>$row['provider'],
            };
            if (($providers[$provider] ?? false) !== true || $row['status'] === 'disabled') continue;
            $accounts[] = [
                'id'=>(string)$row['id'],
                'revision'=>(string)$row['config_revision'],
                'email'=>$row['email'],
                'status'=>$row['status'],
            ];
        }
        return $accounts;
    }
}
