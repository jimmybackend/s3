<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialKeyFile, MailRuntimeImap};
use ArcadeCloud\Drive\Mail\MailRuntimeCapacity;
use ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig;
use RuntimeException;
use Throwable;

final class MailScheduledArchiveWorker
{
    public function __construct(private readonly DriveApplication $app)
    {
    }

    public function run(): array
    {
        if (!self::isEnabled(MailDesktopConfig::load())) return ['state'=>'disabled', 'saved'=>0];

        $db = $this->app->db();
        $jobs = new MailArchiveJobRepository($db);
        $jobs->seed();
        $target = $jobs->next();
        if ($target === null) return ['state'=>'idle', 'saved'=>0];

        $owner = (int)$target['owner_id'];
        $account = (int)$target['account_id'];
        $direction = $target['direction'];
        try {
            return (new MailRuntimeCapacity($db))->run($owner, function () use ($jobs, $owner, $account, $direction): array {
                $job = $jobs->due($owner, $account, $direction);
                if ($job === null || !self::isEnabled(MailDesktopConfig::load())) return ['state'=>'idle', 'saved'=>0];

                $saved = 0;
                try {
                    $imap = new MailRuntimeImap($this->app->db(), $owner, MailCredentialKeyFile::load());
                    $revision = (int)$job['config_revision'];
                    $role = $direction === 'received' ? 'inbox' : 'sent';
                    $mailbox = $this->folder($imap->folders($account, $revision), $role);
                    if ($mailbox === null) {
                        $jobs->record($owner, $account, $direction, null, null, null, 60);
                        return ['state'=>'folder_unavailable', 'saved'=>0];
                    }

                    $sameFolder = $job['mailbox'] === $mailbox;
                    $validity = $sameFolder && $job['uid_validity'] !== null ? (int)$job['uid_validity'] : null;
                    $window = $imap->archiveWindow($account, $revision, $mailbox, $validity, $sameFolder ? (int)$job['last_uid'] : 0);
                    $store = new MailArchiveStore($this->app);
                    foreach ($window['uids'] as $uid) {
                        if (!self::isEnabled(MailDesktopConfig::load())) return ['state'=>'disabled', 'saved'=>$saved];
                        $file = $imap->exportEml($account, $revision, $mailbox, $window['validity'], $uid);
                        try {
                            if ($file['kind'] !== $direction || !self::isEnabled(MailDesktopConfig::load())) {
                                throw new RuntimeException('Scheduled archive direction or configuration changed.');
                            }
                            $store->save($owner, $account, $revision, [$mailbox, $window['validity'], $uid, null], $file, null);
                        } finally {
                            fclose($file['stream']);
                        }
                        $jobs->record($owner, $account, $direction, $mailbox, $window['validity'], $uid, 0);
                        $saved++;
                    }
                    $jobs->record($owner, $account, $direction, $mailbox, $window['validity'], $window['through'], $window['more'] ? 1 : 15);
                    return ['state'=>'processed', 'saved'=>$saved];
                } catch (Throwable $error) {
                    $quota = $error instanceof RuntimeException && $error->getCode() === 413;
                    $jobs->record($owner, $account, $direction, null, null, null, $quota ? 60 : 15);
                    return ['state'=>$quota ? 'quota' : 'retry', 'saved'=>$saved];
                }
            });
        } catch (RuntimeException $error) {
            if ($error->getCode() === 429) return ['state'=>'busy', 'saved'=>0];
            throw $error;
        }
    }

    public static function isEnabled(array $config): bool
    {
        return ($config['enabled'] ?? false) === true
            && ($config['runtime_enabled'] ?? false) === true
            && ($config['archive']['enabled'] ?? false) === true
            && ($config['archive']['automatic_enabled'] ?? false) === true;
    }

    private function folder(array $folders, string $role): ?string
    {
        foreach ($folders as $folder) {
            if ($folder['selectable'] && $folder['role'] === $role) return $folder['name'];
        }
        return null;
    }
}
