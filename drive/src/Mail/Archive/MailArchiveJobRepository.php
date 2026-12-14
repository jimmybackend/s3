<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Archive;

use mysqli;
use RuntimeException;

final class MailArchiveJobRepository
{
    private readonly string $table;

    public function __construct(private readonly mysqli $db, private readonly bool $attachments = false, private readonly bool $backup = false, private readonly bool $mandatory = false)
    {
        $this->table = $backup ? 'MailCloudBackupJobs' : ($attachments ? 'MailCloudAttachmentJobs' : 'MailCloudArchiveJobs');
    }

    private function enabled(string $direction): string
    {
        if ($this->backup) return 'p.periodic_backup=1';
        if ($this->mandatory) return '1=1';
        return $this->attachments ? 'p.attachments=1'
            : "(($direction='received' AND p.received=1) OR ($direction='sent' AND p.sent=1))";
    }

    private function eligible(): string
    {
        return " FROM {$this->table} j
            JOIN MailCloudAccounts a ON a.owner_id=j.owner_id AND a.id=j.account_id AND a.status='ready'
            JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
            LEFT JOIN MailCloudArchivePreferences p ON p.owner_id=j.owner_id AND p.account_id=j.account_id
            WHERE j.next_run_at<=UTC_TIMESTAMP() AND " . $this->enabled('j.direction');
    }

    public function seed(): void
    {
        $eligible = $this->enabled('d.direction');
        if (!$this->db->query("INSERT INTO {$this->table} (owner_id,account_id,direction,next_run_at)
            SELECT a.owner_id,a.id,d.direction,UTC_TIMESTAMP()
            FROM MailCloudAccounts a
            LEFT JOIN MailCloudArchivePreferences p ON p.owner_id=a.owner_id AND p.account_id=a.id
            JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
            CROSS JOIN (SELECT 'received' AS direction UNION ALL SELECT 'sent') d
            LEFT JOIN {$this->table} j
                ON j.owner_id=a.owner_id AND j.account_id=a.id AND j.direction=d.direction
            WHERE a.status='ready' AND j.account_id IS NULL AND $eligible
            ORDER BY a.id,d.direction LIMIT 100
            ON DUPLICATE KEY UPDATE last_uid={$this->table}.last_uid")) {
            throw new RuntimeException('Scheduled archive job discovery failed.');
        }
    }

    public function coversUpcomingMessage(int $owner, int $account, string $mailbox, int $validity, int $uid): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM MailCloudArchiveJobs j
            JOIN MailCloudArchivePreferences p ON p.owner_id=j.owner_id AND p.account_id=j.account_id
            WHERE j.owner_id=? AND j.account_id=? AND j.mailbox=? AND j.uid_validity=? AND j.last_uid<?
                AND ((j.direction='received' AND p.received=1) OR (j.direction='sent' AND p.sent=1))
                AND j.next_run_at BETWEEN UTC_TIMESTAMP() - INTERVAL 2 MINUTE AND UTC_TIMESTAMP() + INTERVAL 16 MINUTE LIMIT 1");
        if (!$stmt) throw new RuntimeException('Scheduled archive coverage unavailable.');
        try {
            $stmt->bind_param('iisii', $owner, $account, $mailbox, $validity, $uid);
            if (!$stmt->execute()) throw new RuntimeException('Scheduled archive coverage lookup failed.');
            return (bool)$stmt->get_result()->fetch_row();
        } finally {
            $stmt->close();
        }
    }

    public function wakeReceipt(int $owner, int $account): bool
    {
        $stmt = $this->db->prepare("INSERT INTO MailCloudArchiveJobs (owner_id,account_id,direction,next_run_at)
            SELECT a.owner_id,a.id,'received',UTC_TIMESTAMP()
            FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
            LEFT JOIN MailCloudArchivePreferences p ON p.owner_id=a.owner_id AND p.account_id=a.id
            WHERE ".($this->mandatory ? '1=1' : 'p.received=1')." AND a.owner_id=? AND a.id=? AND a.provider='institutional' AND a.status='ready'
            ON DUPLICATE KEY UPDATE next_run_at=LEAST(MailCloudArchiveJobs.next_run_at,VALUES(next_run_at))");
        if (!$stmt) throw new RuntimeException('Receipt archive trigger unavailable.');
        try {
            $stmt->bind_param('ii', $owner, $account);
            if (!$stmt->execute()) throw new RuntimeException('Receipt archive trigger failed.');
            $active = $this->due($owner, $account, 'received');
            return $active !== null && $active['provider'] === 'institutional';
        } finally {
            $stmt->close();
        }
    }

    public function next(): ?array
    {
        $result = $this->db->query(
            'SELECT j.owner_id,j.account_id,j.direction,j.next_run_at' . $this->eligible() . ' ORDER BY j.next_run_at,j.account_id,j.direction LIMIT 1'
        );
        if ($result === false) throw new RuntimeException('Scheduled archive job lookup failed.');
        return $result->fetch_assoc() ?: null;
    }

    public function due(int $owner, int $account, string $direction): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT j.mailbox,j.uid_validity,j.last_uid,a.config_revision,a.provider,COALESCE(p.backup_interval_hours,168) AS backup_interval_hours,'
            . ($this->attachments ? 'j.part_offset' : '0 AS part_offset')
            . $this->eligible() . ' AND j.owner_id=? AND j.account_id=? AND j.direction=?'
        );
        if (!$stmt) throw new RuntimeException('Scheduled archive job lookup failed.');
        try {
            $stmt->bind_param('iis', $owner, $account, $direction);
            if (!$stmt->execute()) throw new RuntimeException('Scheduled archive job lookup failed.');
            return $stmt->get_result()->fetch_assoc() ?: null;
        } finally {
            $stmt->close();
        }
    }

    public function record(
        int $owner, int $account, string $direction, ?string $mailbox, ?int $validity, ?int $lastUid, int $delay, ?int $partOffset = null
    ): void {
        $offset = $this->attachments ? ',part_offset=COALESCE(?,part_offset)' : '';
        $stmt = $this->db->prepare("UPDATE {$this->table} SET
            mailbox=COALESCE(?,mailbox),uid_validity=COALESCE(?,uid_validity),last_uid=COALESCE(?,last_uid),
            next_run_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? MINUTE) $offset
            WHERE owner_id=? AND account_id=? AND direction=?");
        if (!$stmt) throw new RuntimeException('Scheduled archive checkpoint failed.');
        try {
            if ($this->attachments) {
                $stmt->bind_param('siiiiiis', $mailbox, $validity, $lastUid, $delay, $partOffset, $owner, $account, $direction);
            } else {
                $stmt->bind_param('siiiiis', $mailbox, $validity, $lastUid, $delay, $owner, $account, $direction);
            }
            if (!$stmt->execute()) throw new RuntimeException('Scheduled archive checkpoint failed.');
        } finally {
            $stmt->close();
        }
    }
}
