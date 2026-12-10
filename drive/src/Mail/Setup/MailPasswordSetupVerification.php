<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialCipher,MailCredentialKeyring};
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use mysqli;
use RuntimeException;

/** Candidate password-account verification. No ready transition or persistent proof.
 * Caller must enforce authenticated owner, trusted institutional entitlement, worker
 * isolation, egress controls and rate limits. Never expose callbacks to HTTP input.
 */
final class MailPasswordSetupVerification
{
    public function __construct(private mysqli $db,private readonly int $ownerId,private MailCredentialCipher|MailCredentialKeyring $cipher,private MailSetupAvailability $availability)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    private function snapshot(int $id,int $revision):array
    {
        if ($id<1 || $revision<1) throw new RuntimeException('Invalid setup context.');
        $owner=$this->ownerId;
        $s=$this->db->prepare("SELECT a.email,a.provider,c.purpose,c.envelope,e.host,e.port,e.security,e.login_identity FROM MailCloudAccounts a
            JOIN Users u ON u.id=a.owner_id JOIN MailCloudCredentials c ON c.owner_id=a.owner_id AND c.account_id=a.id
            LEFT JOIN MailCloudEndpoints e ON e.owner_id=a.owner_id AND e.account_id=a.id AND e.protocol=IF(c.purpose='imap_password','imap','smtp')
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status IN ('pending','reauth_required') AND u.userstatus='Activo'
            AND a.provider IN ('custom','institutional') AND c.purpose IN ('imap_password','smtp_password') ORDER BY c.purpose");
        if (!$s) throw new RuntimeException('Setup snapshot unavailable.');
        try {
            $s->bind_param('iii',$owner,$id,$revision);
            if (!$s->execute()) throw new RuntimeException('Setup snapshot failed.');
            $rows=$s->get_result()->fetch_all(MYSQLI_ASSOC);
            if (!$rows) throw new RuntimeException('Setup account unavailable.');
            return $rows;
        } finally {$s->close();}
    }

    public function verify(int $id,int $revision,array $authorizedInstitutionalMailboxes):array
    {
        $probe=new MailAccessProbe();
        return $this->coordinate($id,$revision,$authorizedInstitutionalMailboxes,
            static function(string $provider,string $email,string $protocol,?MailEndpoint $endpoint,string $identity,#[\SensitiveParameter] string $secret)use($probe):void {
                if ($provider==='institutional') $probe->institutionalImap($identity,$secret);
                elseif ($protocol==='imap') $probe->externalImap($endpoint,'password',$identity,$secret);
                else $probe->externalSmtp($endpoint,'password',$identity,$secret,$email);
            });
    }

    /** Internal test seam; entitlement list is trusted owner-specific server data. */
    public function coordinate(int $id,int $revision,array $authorizedInstitutionalMailboxes,callable $probe):array
    {
        $rows=$this->snapshot($id,$revision);
        $provider=$rows[0]['provider'];$email=$rows[0]['email'];
        $this->availability->requireAvailable($provider);
        $expected=$provider==='institutional'?['imap_password']:['imap_password','smtp_password'];
        if (array_column($rows,'purpose')!==$expected) throw new RuntimeException('Incomplete mail configuration.');
        if ($provider==='institutional' && !in_array($email,$authorizedInstitutionalMailboxes,true)) throw new RuntimeException('Institutional entitlement unavailable.');
        // Validate all saved endpoints before sending any credentials.
        $plan=[];
        foreach ($rows as $row) {
            $protocol=$row['purpose']==='imap_password'?'imap':'smtp';
            $endpoint=null;$identity=$email;
            if ($provider==='custom') {
                if (!is_string($row['host']) || !is_string($row['security']) || !is_string($row['login_identity']) || $row['login_identity']==='') throw new RuntimeException('Mail endpoint unavailable.');
                $endpoint=new MailEndpoint($row['host'],(int)$row['port'],$protocol,$row['security']);
                $identity=$row['login_identity'];
            }
            $plan[]=[$protocol,$endpoint,$identity,$row];
        }
        foreach ($plan as [$protocol,$endpoint,$identity,$row]) {
            if ($this->snapshot($id,$revision)!==$rows) throw new RuntimeException('Mail setup changed.');
            $secret=$this->cipher->decrypt($this->ownerId,$id,$row['purpose'],$row['envelope']);
            try {$probe($provider,$email,$protocol,$endpoint,$identity,$secret);}
            finally {sodium_memzero($secret);}
        }
        if ($this->snapshot($id,$revision)!==$rows) throw new RuntimeException('Mail setup changed.');
        return ['status'=>'verified_pending','imap'=>true,'smtp_auth'=>$provider==='custom'];
    }
}
