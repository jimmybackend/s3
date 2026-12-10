<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use mysqli;
use RuntimeException;

/** Explicit offline maintenance primitive. Caller must coordinate writers and key retirement. */
final class MailCredentialRotationRepository
{
    public function __construct(private mysqli $db,private MailCredentialKeyring $keys) {}

    /** Rotate one row atomically, using ciphertext compare-and-swap to avoid lost updates. */
    public function rotate(int $ownerId,int $accountId,string $purpose): bool
    {
        if (PHP_SAPI!=='cli' || $ownerId<1 || $accountId<1 || !in_array($purpose,['imap_password','smtp_password','oauth_access','oauth_refresh'],true)) throw new RuntimeException('Invalid maintenance operation.');
        $stmt=$this->db->prepare('SELECT envelope FROM MailCloudCredentials WHERE owner_id=? AND account_id=? AND purpose=?');
        if (!$stmt) throw new RuntimeException('Rotation statement unavailable.');
        try {
            $stmt->bind_param('iis',$ownerId,$accountId,$purpose);
            if (!$stmt->execute()) throw new RuntimeException('Rotation lookup failed.');
            $row=$stmt->get_result()->fetch_assoc();
        } finally {$stmt->close();}
        if (!$row) return false;
        $previous=$row['envelope'];
        $next=$this->keys->reencrypt($ownerId,$accountId,$purpose,$previous);
        $stmt=$this->db->prepare('UPDATE MailCloudCredentials SET envelope=? WHERE owner_id=? AND account_id=? AND purpose=? AND envelope=?');
        if (!$stmt) throw new RuntimeException('Rotation statement unavailable.');
        try {
            $stmt->bind_param('siiss',$next,$ownerId,$accountId,$purpose,$previous);
            if (!$stmt->execute()) throw new RuntimeException('Rotation update failed.');
            return $stmt->affected_rows===1;
        } finally {$stmt->close();}
    }
}
