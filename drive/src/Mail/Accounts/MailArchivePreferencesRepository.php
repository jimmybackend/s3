<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use ArcadeCloud\Drive\Mail\MailArchivePreferences;
use mysqli;
use RuntimeException;

final class MailArchivePreferencesRepository
{
    public function __construct(private mysqli $db,private readonly int $ownerId)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    public function read(int $accountId): array
    {
        if ($accountId<1) throw new RuntimeException('Invalid mail account.');
        $stmt=$this->db->prepare("SELECT p.received,p.sent,p.attachments,p.periodic_backup,p.backup_interval_hours
          FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
          LEFT JOIN MailCloudArchivePreferences p ON p.owner_id=a.owner_id AND p.account_id=a.id
          WHERE a.owner_id=? AND a.id=? AND u.userstatus='Activo'");
        if (!$stmt) throw new RuntimeException('Archive preference statement unavailable.');
        try {
            $ownerId=$this->ownerId;
            $stmt->bind_param('ii',$ownerId,$accountId);
            if (!$stmt->execute()) throw new RuntimeException('Archive preference lookup failed.');
            $row=$stmt->get_result()->fetch_assoc();
            if (!$row) throw new RuntimeException('Mail account unavailable.');
            if ($row['received']===null) return MailArchivePreferences::DEFAULTS;
            foreach (['received','sent','attachments','periodic_backup'] as $key) $row[$key]=(bool)$row[$key];
            $row['backup_interval_hours']=(int)$row['backup_interval_hours'];
            return (new MailArchivePreferences())->normalize($row);
        } finally {$stmt->close();}
    }

    public function store(int $accountId,array $settings): void
    {
        if ($accountId<1) throw new RuntimeException('Invalid mail account.');
        $p=(new MailArchivePreferences())->normalize($settings);
        $r=(int)$p['received'];$s=(int)$p['sent'];$a=(int)$p['attachments'];$b=(int)$p['periodic_backup'];$h=$p['backup_interval_hours'];
        $stmt=$this->db->prepare("INSERT INTO MailCloudArchivePreferences (owner_id,account_id,received,sent,attachments,periodic_backup,backup_interval_hours)
           SELECT m.owner_id,m.id,?,?,?,?,? FROM MailCloudAccounts m JOIN Users u ON u.id=m.owner_id
           WHERE m.owner_id=? AND m.id=? AND u.userstatus='Activo' AND m.status<>'disabled'
           ON DUPLICATE KEY UPDATE received=VALUES(received),sent=VALUES(sent),attachments=VALUES(attachments),periodic_backup=VALUES(periodic_backup),backup_interval_hours=VALUES(backup_interval_hours)");
        if (!$stmt) throw new RuntimeException('Archive preference statement unavailable.');
        try {
            $ownerId=$this->ownerId;
            $stmt->bind_param('iiiiiii',$r,$s,$a,$b,$h,$ownerId,$accountId);
            if (!$stmt->execute()) throw new RuntimeException('Archive preference update failed.');
            if ($stmt->affected_rows===0) {
                // Idempotent writes may affect zero rows; verify eligibility explicitly.
                $check=$this->db->prepare("SELECT 1 FROM MailCloudAccounts m JOIN Users u ON u.id=m.owner_id WHERE m.owner_id=? AND m.id=? AND u.userstatus='Activo' AND m.status<>'disabled'");
                if (!$check) throw new RuntimeException('Archive eligibility unavailable.');
                try {
                    $ownerId=$this->ownerId;
                    $check->bind_param('ii',$ownerId,$accountId);
                    if (!$check->execute() || !$check->get_result()->fetch_row()) throw new RuntimeException('Archive preference update denied.');
                } finally {$check->close();}
            }
        } finally {$stmt->close();}
    }
}
