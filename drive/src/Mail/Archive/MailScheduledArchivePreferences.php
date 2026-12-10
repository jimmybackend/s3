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
        $statement = $this->db->prepare("SELECT COALESCE(p.received,0) AS received,COALESCE(p.sent,0) AS sent,COALESCE(p.attachments,0) AS attachments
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
            return ['received'=>(bool)$row['received'], 'sent'=>(bool)$row['sent'], 'attachments'=>(bool)$row['attachments']];
        } finally {
            $statement->close();
        }
    }

    public function save(int $account, int $revision, bool $received, bool $sent, ?bool $attachments = null): array
    {
        $statement = $this->db->prepare("INSERT INTO MailCloudArchivePreferences (owner_id,account_id,received,sent,attachments)
            SELECT a.owner_id,a.id,?,?,COALESCE(?,0) FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status<>'disabled'
            ON DUPLICATE KEY UPDATE received=VALUES(received),sent=VALUES(sent),attachments=COALESCE(?,MailCloudArchivePreferences.attachments)");
        if (!$statement) throw new RuntimeException('Archive preferences unavailable.');
        try {
            $owner = $this->owner;
            $statement->bind_param('iiiiiii', $received, $sent, $attachments, $owner, $account, $revision, $attachments);
            if (!$statement->execute()) throw new RuntimeException('Archive preferences could not be saved.');
            return $this->read($account, $revision);
        } finally {
            $statement->close();
        }
    }
}
