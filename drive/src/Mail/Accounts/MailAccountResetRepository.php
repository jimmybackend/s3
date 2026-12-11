<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use mysqli;
use RuntimeException;

/** Explicit local reset; no remote revocation, transport calls or S3 writes. */
final class MailAccountResetRepository
{
    public function __construct(private mysqli $db,private readonly int $ownerId)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    /** Owns the transaction. Caller must supply a dedicated connection with no outer transaction. */
    public function resetCustom(int $accountId,int $expectedRevision, ?callable $replace = null): int
    {
        if ($accountId<1 || $expectedRevision<1 || $expectedRevision>=4294967295) throw new RuntimeException('Invalid reset context.');
        $owner=$this->ownerId;
        if (!$this->db->begin_transaction()) throw new RuntimeException('Account reset transaction unavailable.');
        try {
            // Advance revision first while holding the account row lock. Old setup requests are invalidated.
            $s=$this->db->prepare("UPDATE MailCloudAccounts a JOIN Users u ON u.id=a.owner_id SET a.status='pending',a.config_revision=a.config_revision+1 WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.provider='custom' AND a.status IN ('pending','reauth_required','ready') AND u.userstatus='Activo'");
            if (!$s) throw new RuntimeException('Reset statement unavailable.');
            try {
                $s->bind_param('iii',$owner,$accountId,$expectedRevision);
                if (!$s->execute() || $s->affected_rows!==1) throw new RuntimeException('Account reset denied.');
            } finally {$s->close();}
            foreach ([
                'DELETE FROM MailCloudCredentials WHERE owner_id=? AND account_id=?',
                'DELETE FROM MailCloudEndpoints WHERE owner_id=? AND account_id=?'
            ] as $query) {
                $s=$this->db->prepare($query);
                if (!$s) throw new RuntimeException('Reset cleanup unavailable.');
                try {
                    $s->bind_param('ii',$owner,$accountId);
                    if (!$s->execute()) throw new RuntimeException('Reset cleanup failed.');
                } finally {$s->close();}
            }
            if ($replace !== null) $replace($expectedRevision+1);
            if (!$this->db->commit()) throw new RuntimeException('Account reset commit failed.');
            return $expectedRevision+1;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}
