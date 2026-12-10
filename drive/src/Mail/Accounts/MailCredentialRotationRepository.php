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

    /**
     * Offline bounded scan, including disabled accounts and inactive owners.
     * Writers must be stopped externally. Cursor is the last verified primary key.
     * No plaintext, envelope or key material is returned.
     */
    public function batch(?array $after=null,int $limit=50,bool $verifyOnly=true): array
    {
        if (PHP_SAPI!=='cli' || $limit<1 || $limit>100) throw new RuntimeException('Invalid maintenance batch.');
        $owner=0;$account=0;$purpose='';
        if ($after!==null) {
            if (count($after)!==3 || !is_int($after['owner_id']??null) || !is_int($after['account_id']??null)
                || $after['owner_id']<1 || $after['account_id']<1 || !in_array($after['purpose']??null,['imap_password','smtp_password','oauth_access','oauth_refresh'],true)) throw new RuntimeException('Invalid rotation cursor.');
            $owner=$after['owner_id'];$account=$after['account_id'];$purpose=$after['purpose'];
        }
        $stmt=$this->db->prepare("SELECT owner_id,account_id,purpose,envelope FROM MailCloudCredentials
          WHERE owner_id>? OR (owner_id=? AND account_id>?) OR (owner_id=? AND account_id=? AND CAST(purpose AS CHAR)>?)
          ORDER BY owner_id,account_id,CAST(purpose AS CHAR) LIMIT ?");
        if (!$stmt) throw new RuntimeException('Rotation scan unavailable.');
        try {
            $stmt->bind_param('iiiiisi',$owner,$owner,$account,$owner,$account,$purpose,$limit);
            if (!$stmt->execute()) throw new RuntimeException('Rotation scan failed.');
            $rows=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } finally {$stmt->close();}
        $result=['scanned'=>0,'old_key'=>0,'rotated'=>0,'next_cursor'=>$after,'complete'=>count($rows)<$limit];
        foreach ($rows as $row) {
            $owner=(int)$row['owner_id'];$account=(int)$row['account_id'];$purpose=$row['purpose'];
            $envelope=$row['envelope'];
            // Authenticate even already-current envelopes; a prefix alone proves nothing.
            $secret=$this->keys->decrypt($owner,$account,$purpose,$envelope);
            sodium_memzero($secret);
            $old=!str_starts_with($envelope,'v1.'.$this->keys->activeKeyId().'.');
            if ($old) {
                $result['old_key']++;
                if (!$verifyOnly) {
                    if (!$this->rotate($owner,$account,$purpose)) throw new RuntimeException('Rotation conflict; stop writers and restart verification.');
                    $result['rotated']++;
                }
            }
            $result['scanned']++;
            $result['next_cursor']=['owner_id'=>$owner,'account_id'=>$account,'purpose'=>$purpose];
        }
        return $result;
    }
}
