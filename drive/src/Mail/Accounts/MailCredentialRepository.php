<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use mysqli;
use RuntimeException;

/** Server-side only. Never expose decrypted results to an HTTP response. */
final class MailCredentialRepository
{
    public function __construct(private mysqli $db,private readonly int $ownerId,private MailCredentialCipher|MailCredentialKeyring $cipher)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    public function store(int $accountId,string $purpose,#[\SensitiveParameter] string $secret,int $revision): void
    {
        if ($revision<1) throw new RuntimeException('Invalid configuration revision.');
        $envelope=$this->cipher->encrypt($this->ownerId,$accountId,$purpose,$secret);
        $stmt=$this->db->prepare("INSERT INTO MailCloudCredentials (owner_id,account_id,purpose,envelope)
            SELECT a.owner_id,a.id,?,? FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND u.userstatus='Activo' AND a.status IN ('pending','reauth_required')
            AND ((a.provider IN ('gmail','microsoft') AND ? IN ('oauth_access','oauth_refresh'))
            OR (a.provider='institutional' AND ? IN ('imap_password','smtp_password'))
            OR (a.provider='custom' AND ? IN ('imap_password','smtp_password') AND
                (SELECT COUNT(*) FROM MailCloudEndpoints e WHERE e.owner_id=a.owner_id AND e.account_id=a.id)=2))
            ON DUPLICATE KEY UPDATE envelope=VALUES(envelope)");
        if (!$stmt) throw new RuntimeException('Credential statement unavailable.');
        try {
            $ownerId=$this->ownerId;
            $stmt->bind_param('ssiiisss',$purpose,$envelope,$ownerId,$accountId,$revision,$purpose,$purpose,$purpose);
            if (!$stmt->execute() || $stmt->affected_rows<1) throw new RuntimeException('Credential storage denied.');
        } finally { $stmt->close(); }
    }

    /** For controlled server-side setup verification only; not a runtime transport authorization. */
    public function readForSetup(int $accountId,string $purpose): string
    {
        if ($accountId<1 || !in_array($purpose,['imap_password','smtp_password','oauth_access','oauth_refresh'],true)) throw new RuntimeException('Invalid credential context.');
        $stmt=$this->db->prepare("SELECT c.envelope FROM MailCloudCredentials c JOIN MailCloudAccounts a ON a.owner_id=c.owner_id AND a.id=c.account_id
            JOIN Users u ON u.id=a.owner_id WHERE c.owner_id=? AND c.account_id=? AND c.purpose=? AND u.userstatus='Activo'
            AND a.status IN ('pending','reauth_required')");
        if (!$stmt) throw new RuntimeException('Credential statement unavailable.');
        try {
            $ownerId=$this->ownerId;
            $stmt->bind_param('iis',$ownerId,$accountId,$purpose);
            if (!$stmt->execute()) throw new RuntimeException('Credential lookup failed.');
            $row=$stmt->get_result()->fetch_assoc();
            if (!$row) throw new RuntimeException('Credential unavailable.');
            return $this->cipher->decrypt($this->ownerId,$accountId,$purpose,$row['envelope']);
        } finally {$stmt->close();}
    }
}
