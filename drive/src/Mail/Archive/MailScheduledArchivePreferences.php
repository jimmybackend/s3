<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use mysqli;
use RuntimeException;

final class MailScheduledArchivePreferences
{
    public function __construct(private readonly mysqli $db, private readonly int $owner)
    {
    }

    public function read(int $account, int $revision): array
    {
        $statement = $this->db->prepare("SELECT COALESCE(p.received,0) AS received,COALESCE(p.sent,0) AS sent,COALESCE(p.attachments,0) AS attachments,
            COALESCE(p.periodic_backup,0) AS periodic_backup,COALESCE(p.backup_interval_hours,168) AS backup_interval_hours
            FROM MailCloudAccounts a
            JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
            LEFT JOIN MailCloudArchivePreferences p ON p.owner_id=a.owner_id AND p.account_id=a.id
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status<>'disabled'");
        if (!$statement) throw new RuntimeException('Archive preferences unavailable.');
        try {
            $owner = $this->owner;
            $statement->bind_param('iii', $owner, $account, $revision);
            if (!$statement->execute()) throw new RuntimeException('Archive preferences unavailable.');
            $row = $statement->get_result()->fetch_assoc();
            if (!$row) throw new RuntimeException('Mail account unavailable.', 403);
            return ['received'=>(bool)$row['received'], 'sent'=>(bool)$row['sent'], 'attachments'=>(bool)$row['attachments'],
                'periodic_backup'=>(bool)$row['periodic_backup'], 'backup_interval_hours'=>(int)$row['backup_interval_hours']];
        } finally {
            $statement->close();
        }
    }

    public function save(int $account, int $revision, bool $received, bool $sent, ?bool $attachments = null,
        ?bool $backup = null, ?int $interval = null): array
    {
        if ($interval !== null && !in_array($interval, [24,168,720], true)) {
            throw new RuntimeException('Invalid backup interval.', 400);
        }
        $before = $this->read($account, $revision);
        $statement = $this->db->prepare("INSERT INTO MailCloudArchivePreferences
            (owner_id,account_id,received,sent,attachments,periodic_backup,backup_interval_hours)
            SELECT a.owner_id,a.id,?,?,COALESCE(?,0),COALESCE(?,0),COALESCE(?,168) FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status<>'disabled'
            ON DUPLICATE KEY UPDATE received=VALUES(received),sent=VALUES(sent),attachments=COALESCE(?,MailCloudArchivePreferences.attachments),
                periodic_backup=COALESCE(?,MailCloudArchivePreferences.periodic_backup),
                backup_interval_hours=COALESCE(?,MailCloudArchivePreferences.backup_interval_hours)");
        if (!$statement) throw new RuntimeException('Archive preferences unavailable.');
        if (!$this->db->begin_transaction()) throw new RuntimeException('Archive preferences unavailable.');
        try {
            $owner = $this->owner;
            $statement->bind_param('iiiiiiiiiii', $received, $sent, $attachments, $backup, $interval,
                $owner, $account, $revision, $attachments, $backup, $interval);
            if (!$statement->execute()) throw new RuntimeException('Archive preferences could not be saved.');
            $after = $this->read($account, $revision);
            if ($after['periodic_backup'] && (!$before['periodic_backup'] || $before['backup_interval_hours'] !== $after['backup_interval_hours'])) {
                $this->rescheduleBackup($account);
            }
            if (!$this->db->commit()) throw new RuntimeException('Archive preferences could not be committed.');
            return $after;
        } catch (\Throwable $error) {
            $this->db->rollback();
            throw $error;
        } finally {
            $statement->close();
        }
    }

    private function rescheduleBackup(int $account): void
    {
        $stmt = $this->db->prepare('UPDATE MailCloudBackupJobs SET next_run_at=UTC_TIMESTAMP() WHERE owner_id=? AND account_id=?');
        if (!$stmt) throw new RuntimeException('Backup schedule unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('ii', $owner, $account);
            if (!$stmt->execute()) throw new RuntimeException('Backup schedule unavailable.');
        } finally {
            $stmt->close();
        }
    }
}
