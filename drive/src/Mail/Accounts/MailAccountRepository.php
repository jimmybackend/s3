<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use mysqli;
use RuntimeException;

/** Owner ID must originate exclusively from authenticated server-side context. */
final class MailAccountRepository
{
    public function __construct(private mysqli $db,private readonly int $ownerId)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail account owner.');
    }

    public function createPending(string $email,string $provider): int
    {
        if (strlen($email)>254 || preg_match('/[^\x21-\x7e]/',$email) || !filter_var($email,FILTER_VALIDATE_EMAIL) || !in_array($provider,['institutional','custom','gmail','microsoft'],true)) throw new RuntimeException('Invalid mail account.');
        // Preserve local part case; normalize DNS domain only.
        $at=strrpos($email,'@');
        $email=substr($email,0,$at+1).strtolower(substr($email,$at+1));
        $stmt=$this->db->prepare("INSERT INTO MailCloudAccounts (owner_id,email,provider,status) SELECT id,?,?,'pending' FROM Users WHERE id=? AND userstatus='Activo'");
        if (!$stmt) throw new RuntimeException('Mail account statement unavailable.');
        try {
            $ownerId=$this->ownerId;
            $stmt->bind_param('ssi',$email,$provider,$ownerId);
            if (!$stmt->execute() || $stmt->affected_rows!==1) throw new RuntimeException('Mail account creation denied.');
            return (int)$stmt->insert_id;
        } finally {$stmt->close();}
    }

    public function listAccounts(?int $afterId=null,int $limit=100): array
    {
        if (($afterId!==null && $afterId<0) || $limit<1 || $limit>100) throw new RuntimeException('Invalid mail account page.');
        $cursor=$afterId??0;
        $stmt=$this->db->prepare("SELECT a.id,a.owner_id,a.email,a.provider,a.status,a.config_revision FROM MailCloudAccounts a INNER JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo' WHERE a.owner_id=? AND a.id>? ORDER BY a.id LIMIT ?");
        if (!$stmt) throw new RuntimeException('Mail account statement unavailable.');
        try {
            $ownerId=$this->ownerId;
            $stmt->bind_param('iii',$ownerId,$cursor,$limit);
            if (!$stmt->execute()) throw new RuntimeException('Mail account listing failed.');
            $result=$stmt->get_result();$rows=[];
            while ($row=$result->fetch_assoc()) {
                $row['id']=(int)$row['id'];$row['owner_id']=(int)$row['owner_id'];$row['config_revision']=(int)$row['config_revision'];$rows[]=$row;
            }
            return $rows;
        } finally {$stmt->close();}
    }

    public function remove(int $accountId): bool
    {
        if ($accountId < 1) throw new RuntimeException('Invalid account ID.');
        $statement = $this->db->prepare(
            "DELETE a FROM MailCloudAccounts a INNER JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo'
             WHERE a.owner_id=? AND a.id=?"
        );
        if (!$statement) throw new RuntimeException('Mail account statement unavailable.');
        try {
            $ownerId = $this->ownerId;
            $statement->bind_param('ii', $ownerId, $accountId);
            if (!$statement->execute()) throw new RuntimeException('Mail account removal failed.');
            return $statement->affected_rows === 1;
        } finally {
            $statement->close();
        }
    }

    public function disable(int $accountId): bool
    {
        if ($accountId<1) throw new RuntimeException('Invalid account ID.');
        $stmt=$this->db->prepare("UPDATE MailCloudAccounts a INNER JOIN Users u ON u.id=a.owner_id AND u.userstatus='Activo' SET a.status='disabled' WHERE a.owner_id=? AND a.id=? AND a.status<>'disabled'");
        if (!$stmt) throw new RuntimeException('Mail account statement unavailable.');
        try {
            $ownerId=$this->ownerId;
            $stmt->bind_param('ii',$ownerId,$accountId);
            if (!$stmt->execute()) throw new RuntimeException('Mail account update failed.');
            return $stmt->affected_rows===1;
        } finally {$stmt->close();}
    }
}
