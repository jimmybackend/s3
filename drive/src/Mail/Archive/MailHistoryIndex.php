<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use mysqli;
use RuntimeException;

final class MailHistoryIndex
{
    public function __construct(private readonly mysqli $db, private readonly int $owner)
    {
    }

    public function record(int $account, string $sourceId, int $catalogId, string $direction, array $identity, array $headers): void
    {
        [$mailbox, $validity, $uid] = $identity;
        $owner = $this->owner;
        $subject = mb_substr(mb_scrub($headers['subject'] ?? '', 'UTF-8'), 0, 255, 'UTF-8');
        $sender = mb_substr(mb_scrub($headers['from'] ?? '', 'UTF-8'), 0, 255, 'UTF-8');
        $date = mb_substr(mb_scrub($headers['date'] ?? '', 'UTF-8'), 0, 128, 'UTF-8');
        $stmt = $this->db->prepare("INSERT INTO MailCloudHistory
            (owner_id,account_id,source_id,catalog_id,direction,mailbox,uid_validity,uid,subject,sender,date_label)
            SELECT a.owner_id,a.account_id,a.source_id,a.catalog_id,?,?,?,?,?,?,?
            FROM MailCloudArchiveObjects a WHERE a.owner_id=? AND a.account_id=? AND a.source_id=? AND a.catalog_id=?
            ON DUPLICATE KEY UPDATE catalog_id=MailCloudHistory.catalog_id");
        if (!$stmt) throw new RuntimeException('Mail history statement unavailable.');
        try {
            $stmt->bind_param('ssiisssiisi', $direction, $mailbox, $validity, $uid, $subject, $sender, $date,
                $owner, $account, $sourceId, $catalogId);
            if (!$stmt->execute()) throw new RuntimeException('Mail history indexing failed.');
        } finally {
            $stmt->close();
        }
    }

    public function page(?int $before, ?int $sentAccount = null): array
    {
        $cursor = $before ?? PHP_INT_MAX;
        $sent = $sentAccount !== null ? " AND h.account_id=? AND h.direction='sent'" : '';
        $stmt = $this->db->prepare("SELECT h.catalog_id,h.account_id,h.subject,h.sender,h.date_label,h.direction,a.email,f.Ruta AS route
            FROM MailCloudHistory h
            LEFT JOIN MailCloudAccounts a ON a.owner_id=h.owner_id AND a.id=h.account_id
            JOIN MailCloudArchiveObjects o ON o.owner_id=h.owner_id AND o.account_id=h.account_id
                 AND o.source_id=h.source_id AND o.catalog_id=h.catalog_id
            JOIN FileS3 f ON f.id_=h.catalog_id AND f.user_id_=h.owner_id AND f.Found=1
                 AND f.Ruta=o.route AND f.Encriptado=o.object_name AND f.AccessType<>'secure'
            WHERE h.owner_id=? AND h.catalog_id<?$sent ORDER BY h.catalog_id DESC LIMIT 26");
        if (!$stmt) throw new RuntimeException('Mail history listing unavailable.');
        try {
            $owner = $this->owner;
            if ($sentAccount === null) $stmt->bind_param('ii', $owner, $cursor);
            else $stmt->bind_param('iii', $owner, $cursor, $sentAccount);
            if (!$stmt->execute()) throw new RuntimeException('Mail history listing unavailable.');
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $page = array_slice($rows, 0, 25);
            foreach ($page as &$message) {
                $message['catalog_id'] = (string)$message['catalog_id'];
                $message['account_id'] = (string)$message['account_id'];
            }
            unset($message);
            return ['messages'=>$page, 'before'=>count($rows) === 26 ? $page[24]['catalog_id'] : null];
        } finally {
            $stmt->close();
        }
    }

    public function containsMessage(int $account, string $mailbox, int $validity, int $uid): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM MailCloudHistory h
            JOIN MailCloudArchiveObjects o ON o.owner_id=h.owner_id AND o.account_id=h.account_id
                AND o.source_id=h.source_id AND o.catalog_id=h.catalog_id
            JOIN FileS3 f ON f.id_=h.catalog_id AND f.user_id_=h.owner_id AND f.Found=1
                AND f.Ruta=o.route AND f.Encriptado=o.object_name AND f.AccessType<>'secure'
            WHERE h.owner_id=? AND h.account_id=? AND h.mailbox=? AND h.uid_validity=? AND h.uid=? LIMIT 1");
        if (!$stmt) throw new RuntimeException('Mail history lookup unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('iisii', $owner, $account, $mailbox, $validity, $uid);
            if (!$stmt->execute()) throw new RuntimeException('Mail history lookup failed.');
            return (bool)$stmt->get_result()->fetch_row();
        } finally {
            $stmt->close();
        }
    }

    public function latestReceipt(int $account, int $after): ?array
    {
        $stmt = $this->db->prepare("SELECT h.catalog_id,h.archived_at
            FROM MailCloudHistory h
            JOIN MailCloudAccounts a ON a.owner_id=h.owner_id AND a.id=h.account_id AND a.provider='institutional'
            JOIN Users u ON u.id=h.owner_id AND u.userstatus='Activo'
            WHERE h.owner_id=? AND h.account_id=? AND h.direction='received' AND UPPER(h.mailbox)='INBOX'
                AND h.catalog_id>? ORDER BY h.catalog_id DESC LIMIT 1");
        if (!$stmt) throw new RuntimeException('Receipt lookup unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('iii', $owner, $account, $after);
            if (!$stmt->execute()) throw new RuntimeException('Receipt lookup failed.');
            return $stmt->get_result()->fetch_assoc() ?: null;
        } finally {
            $stmt->close();
        }
    }

    public function reference(int $catalogId): ?array
    {
        $stmt = $this->db->prepare("SELECT a.route,a.object_name,a.bytes,a.content_hash,r.version_id,h.account_id,h.mailbox,h.uid_validity,h.uid,
                HEX(a.source_id) AS source_hex,c.config_revision
            FROM MailCloudHistory h
            JOIN MailCloudArchiveObjects a ON a.owner_id=h.owner_id AND a.account_id=h.account_id
                 AND a.source_id=h.source_id AND a.catalog_id=h.catalog_id
            LEFT JOIN MailCloudAccounts c ON c.owner_id=h.owner_id AND c.id=h.account_id
            LEFT JOIN MailCloudLocalRetention r ON r.owner_id=h.owner_id AND r.account_id=h.account_id
                AND r.uid_validity=h.uid_validity AND r.uid=h.uid AND r.catalog_id=h.catalog_id
            WHERE h.owner_id=? AND h.catalog_id=?");
        if (!$stmt) throw new RuntimeException('Archived message lookup unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('ii', $owner, $catalogId);
            if (!$stmt->execute()) throw new RuntimeException('Archived message lookup unavailable.');
            return $stmt->get_result()->fetch_assoc() ?: null;
        } finally {
            $stmt->close();
        }
    }
}
