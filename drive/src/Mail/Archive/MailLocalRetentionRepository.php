<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use mysqli;
use RuntimeException;

final class MailLocalRetentionRepository
{
    public function __construct(private readonly mysqli $db)
    {
    }

    public function candidate(int $owner, int $account, int $days): ?array
    {
        $stmt = $this->db->prepare("SELECT h.catalog_id,h.uid_validity,h.uid,a.config_revision
            FROM MailCloudHistory h
            JOIN MailCloudAccounts a ON a.owner_id=h.owner_id AND a.id=h.account_id
                AND a.status='ready' AND a.provider='institutional'
            JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
            LEFT JOIN MailCloudLocalRetention r ON r.owner_id=h.owner_id AND r.account_id=h.account_id
                AND r.uid_validity=h.uid_validity AND r.uid=h.uid
            JOIN FileS3 f ON f.id_=h.catalog_id AND f.user_id_=h.owner_id AND f.Found=1 AND f.AccessType<>'secure'
            WHERE h.owner_id=? AND h.account_id=? AND h.direction='received' AND UPPER(h.mailbox)='INBOX'
              AND h.archived_at <= DATE_SUB(NOW(), INTERVAL ? DAY)
              AND (r.outcome IS NULL OR (r.outcome='prepared' AND r.catalog_id=h.catalog_id))
            ORDER BY h.archived_at,h.catalog_id LIMIT 1");
        if (!$stmt) throw new RuntimeException('Local retention lookup unavailable.');
        try {
            $stmt->bind_param('iii', $owner, $account, $days);
            if (!$stmt->execute()) throw new RuntimeException('Local retention lookup unavailable.');
            return $stmt->get_result()->fetch_assoc() ?: null;
        } finally {
            $stmt->close();
        }
    }

    public function journal(int $owner, int $account, array $entry, string $version, string $outcome): void
    {
        $stmt = $this->db->prepare("INSERT INTO MailCloudLocalRetention
            (owner_id,account_id,uid_validity,uid,catalog_id,version_id,outcome)
            VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE outcome=VALUES(outcome),logged_at=CURRENT_TIMESTAMP");
        if (!$stmt) throw new RuntimeException('Local retention audit unavailable.');
        $validity = (int)$entry['uid_validity'];
        $uid = (int)$entry['uid'];
        $catalog = (int)$entry['catalog_id'];
        try {
            $stmt->bind_param('iiiiiss', $owner, $account, $validity, $uid, $catalog, $version, $outcome);
            if (!$stmt->execute()) throw new RuntimeException('Local retention audit unavailable.');
        } finally {
            $stmt->close();
        }
    }
}
