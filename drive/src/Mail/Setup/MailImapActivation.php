<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Accounts\{MailRuntimeSnapshotRepository,MailRuntimeAdmission,MailCredentialCipher,MailCredentialKeyring};
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use mysqli;
use RuntimeException;

/** Internal IMAP-only activation. Dedicated DB connection, no outer transaction.
 * Not wired to HTTP. Caller must enforce worker isolation, limits and authenticated owner.
 * SMTP authorization is independent; ready does not imply permission to send.
 */
final class MailImapActivation
{
    private MailRuntimeSnapshotRepository $snapshots;

    public function __construct(private mysqli $db,private readonly int $ownerId,private MailCredentialCipher|MailCredentialKeyring $cipher)
    {
        $this->snapshots=new MailRuntimeSnapshotRepository($db,$ownerId);
    }

    public function activate(int $id,int $revision):void
    {
        $probe=new MailAccessProbe();
        $this->coordinate($id,$revision,static fn():array=>MailDesktopConfig::load(),
            static function(string $provider,?MailEndpoint $endpoint,string $identity,#[\SensitiveParameter] string $secret)use($probe):void {
                if ($provider==='institutional') $probe->institutionalImap($identity,$secret);
                else $probe->externalImap($endpoint,in_array($provider,['gmail','microsoft'],true)?'oauth2':'password',$identity,$secret);
            });
    }

    /** Trusted internal test seam only. No caller-provided verification result. */
    public function coordinate(int $id,int $revision,callable $loadConfig,callable $probe):void
    {
        $started=hrtime(true);
        $row=$this->snapshots->pendingImap($id,$revision);
        $provider=$row['provider'];
        $lock=null;
        if (in_array($provider,['gmail','microsoft'],true)) {
            $lock=new MailOAuthAccountLock($this->db,$this->ownerId,$id);
            if (!$lock->acquire()) throw new RuntimeException('Mail activation busy.');
        }
        try {
            if ($this->snapshots->pendingImap($id,$revision)!==$row) throw new RuntimeException('Mail activation evidence stale.');
            $this->requireCandidate($row,$loadConfig());
            $endpoint=null;$identity=$row['email'];
            if ($provider==='custom') {
                if (!is_string($row['host']) || !is_int($row['port']) || !is_string($row['security'])
                    || !is_string($row['login_identity']) || $row['login_identity']==='') throw new RuntimeException('IMAP endpoint unavailable.');
                $endpoint=new MailEndpoint($row['host'],$row['port'],'imap',$row['security']);
                $identity=$row['login_identity'];
            }
            if (in_array($provider,['gmail','microsoft'],true)) $endpoint=(new MailProviderCatalog())->profile($provider)['imap'];
            $secret=$this->cipher->decrypt($this->ownerId,$id,$row['purpose'],$row['envelope']);
            try {$probe($provider,$endpoint,$identity,$secret);}
            finally {sodium_memzero($secret);}
            if (!$this->db->begin_transaction()) throw new RuntimeException('Mail activation transaction unavailable.');
            try {
                $current=$this->snapshots->pendingImap($id,$revision,true);
                if ($current!==$row || hrtime(true)-$started>60_000_000_000) throw new RuntimeException('Mail activation evidence stale.');
                if ($lock!==null && !$lock->held()) throw new RuntimeException('Mail activation lock lost.');
                $this->requireCandidate($current,$loadConfig());
                $s=$this->db->prepare("UPDATE MailCloudAccounts a JOIN Users u ON u.id=a.owner_id SET a.status='ready' WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status IN ('pending','reauth_required') AND u.userstatus='Activo'");
                if (!$s) throw new RuntimeException('Mail activation unavailable.');
                try {
                    $owner=$this->ownerId;
                    $s->bind_param('iii',$owner,$id,$revision);
                    if (!$s->execute() || $s->affected_rows!==1) throw new RuntimeException('Mail activation denied.');
                } finally {$s->close();}
                if (!$this->db->commit()) throw new RuntimeException('Mail activation commit failed.');
            } catch (\Throwable $e) {
                $this->db->rollback();
                throw $e;
            }
        } finally {
            if ($lock!==null) $lock->release();
        }
    }

    private function requireCandidate(array $row,array $config):void
    {
        $oauth=in_array($row['provider'],['gmail','microsoft'],true);
        if ($oauth) {
            if ($row['purpose']!=='oauth_access') throw new RuntimeException('OAuth credential unavailable.');
        } elseif (!in_array($row['provider'],['custom','institutional'],true) || $row['purpose']!=='imap_password'
            || $row['generation']!==null || $row['expires_at']!==null || $row['granted_scope']!==null) {
            throw new RuntimeException('Unsupported activation candidate.');
        }
        if ($row['provider']!=='custom' && ($row['host']!==null || $row['port']!==null || $row['security']!==null || $row['login_identity']!==null))
            throw new RuntimeException('Unexpected fixed-provider endpoint.');
        // Only the candidate status is projected; the database status is still pending.
        $candidate=$row;$candidate['status']='ready';
        (new MailRuntimeAdmission($config,$this->ownerId))->requireImap($candidate,$oauth?$row:null,time());
    }
}
