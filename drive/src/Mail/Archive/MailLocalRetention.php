<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialKeyFile, MailRuntimeImap};
use ArcadeCloud\Drive\Mail\MailRuntimeCapacity;

final class MailLocalRetention
{
    public function __construct(private readonly DriveApplication $app)
    {
    }

    public function run(int $owner, int $account, int $days, bool $apply): array
    {
        $db = $this->app->db();
        return (new MailRuntimeCapacity($db))->run($owner, function () use ($db, $owner, $account, $days, $apply): array {
            $repo = new MailLocalRetentionRepository($db);
            $entry = $repo->candidate($owner, $account, $days);
            if ($entry === null) return ['state'=>'no_candidate'];
            $store = new MailArchiveStore($this->app);
            $proof = $store->historyProof($owner, (int)$entry['catalog_id'], $apply);
            if ($apply) $repo->journal($owner, $account, $entry, $proof['version'], 'prepared');

            $runtime = new MailRuntimeImap($db, $owner, MailCredentialKeyFile::load());
            $outcome = $runtime->retainArchivedInbox($account, (int)$entry['config_revision'], (int)$entry['uid_validity'],
                (int)$entry['uid'], $proof['digest'], $apply);
            if ($apply) $repo->journal($owner, $account, $entry, $proof['version'], $outcome);

            return ['state'=>$outcome, 'archive_id'=>(string)$entry['catalog_id']];
        });
    }
}
