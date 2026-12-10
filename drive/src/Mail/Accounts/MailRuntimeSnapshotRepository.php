<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use mysqli;
use RuntimeException;

/** Reads an owner-scoped coherent account snapshot. Internal only: contains ciphertext.
 * No connection, decryption or ready transition. Never serialize to an HTTP response.
 */
final class MailRuntimeSnapshotRepository
{
    public function __construct(private mysqli $db,private readonly int $ownerId)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    public function imap(int $accountId,int $revision):array
    {
        if ($accountId<1 || $revision<1) throw new RuntimeException('Invalid mail context.');
        $s=$this->db->prepare("SELECT a.id,a.owner_id,a.email,a.provider,a.status,a.config_revision,
            c.purpose,c.envelope,e.host,e.port,e.security,e.login_identity,
            m.generation,m.expires_at,m.granted_scope
            FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
            JOIN MailCloudCredentials c ON c.owner_id=a.owner_id AND c.account_id=a.id
                AND c.purpose=IF(a.provider IN ('gmail','microsoft'),'oauth_access','imap_password')
            LEFT JOIN MailCloudEndpoints e ON e.owner_id=a.owner_id AND e.account_id=a.id AND e.protocol='imap'
            LEFT JOIN MailCloudOAuthMetadata m ON m.owner_id=a.owner_id AND m.account_id=a.id
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status='ready' AND u.userstatus='Activo'");
        if (!$s) throw new RuntimeException('Mail runtime lookup unavailable.');
        try {
            $owner=$this->ownerId;
            $s->bind_param('iii',$owner,$accountId,$revision);
            if (!$s->execute()) throw new RuntimeException('Mail runtime lookup failed.');
            $row=$s->get_result()->fetch_assoc();
            if (!$row) throw new RuntimeException('Mail runtime account unavailable.');
            foreach (['id','owner_id','config_revision'] as $field) $row[$field]=(int)$row[$field];
            foreach (['port','generation','expires_at'] as $field) if ($row[$field]!==null) $row[$field]=(int)$row[$field];
            return $row;
        } finally {$s->close();}
    }
}
