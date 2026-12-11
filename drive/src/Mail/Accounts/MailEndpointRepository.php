<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use mysqli;
use RuntimeException;

/** Custom provider setup only. No DNS resolution, credentials or transport connections. */
final class MailEndpointRepository
{
    public function __construct(private mysqli $db,private readonly int $ownerId)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    /** Endpoints cannot be replaced after credentials exist. Future explicit reset must revoke credentials atomically. */
    public function store(int $accountId,MailEndpoint $endpoint,string $identity,int $revision): void
    {
        if ($revision<1 || $accountId<1 || $identity==='' || strlen($identity)>254 || preg_match('/[^\x21-\x7e]/',$identity)) throw new RuntimeException('Invalid endpoint identity.');
        $owner=$this->ownerId;
        $protocol=$endpoint->protocol;$host=strtolower($endpoint->host);$port=$endpoint->port;$security=$endpoint->security;
        // Insert only, never overwrite a hostname that a saved credential might be sent to.
        $stmt=$this->db->prepare("INSERT INTO MailCloudEndpoints (owner_id,account_id,protocol,host,port,security,login_identity)
           SELECT a.owner_id,a.id,?,?,?,?,? FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
           WHERE a.owner_id=? AND a.id=? AND a.provider='custom' AND a.config_revision=? AND a.status='pending' AND u.userstatus='Activo'
           AND NOT EXISTS (SELECT 1 FROM MailCloudCredentials c WHERE c.owner_id=a.owner_id AND c.account_id=a.id)");
        if (!$stmt) throw new RuntimeException('Endpoint statement unavailable.');
        try {
            $stmt->bind_param('ssissiii',$protocol,$host,$port,$security,$identity,$owner,$accountId,$revision);
            if (!$stmt->execute() || $stmt->affected_rows!==1) throw new RuntimeException('Endpoint storage denied.');
        } finally {$stmt->close();}
    }

    public function listEndpoints(int $accountId, bool $includeReady = false): array
    {
        if ($accountId<1) throw new RuntimeException('Invalid account.');
        $owner=$this->ownerId;
        $states=$includeReady ? "'pending','reauth_required','ready'" : "'pending','reauth_required'";
        $stmt=$this->db->prepare("SELECT e.protocol,e.host,e.port,e.security,e.login_identity FROM MailCloudEndpoints e
          JOIN MailCloudAccounts a ON a.owner_id=e.owner_id AND a.id=e.account_id JOIN Users u ON u.id=a.owner_id
          WHERE e.owner_id=? AND e.account_id=? AND a.provider='custom' AND a.status IN ($states) AND u.userstatus='Activo' ORDER BY e.protocol");
        if (!$stmt) throw new RuntimeException('Endpoint statement unavailable.');
        try {
            $stmt->bind_param('ii',$owner,$accountId);
            if (!$stmt->execute()) throw new RuntimeException('Endpoint lookup failed.');
            $rows=[];$result=$stmt->get_result();
            while ($row=$result->fetch_assoc()) {
                $row['port']=(int)$row['port'];
                new MailEndpoint($row['host'],$row['port'],$row['protocol'],$row['security']);
                $rows[]=$row;
            }
            return $rows;
        } finally {$stmt->close();}
    }
}
