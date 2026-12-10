<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use mysqli;
use RuntimeException;

/**
 * Owner-scoped authorization gate for an existing pending OAuth account.
 * No network request, token persistence or readiness transition.
 * Caller supplies authenticated identity and exclusively locked server session.
 */
final class MailOAuthSetupAuthorization
{
    public function __construct(private mysqli $db,private readonly int $ownerId,private MailSetupAvailability $availability)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    private function account(int $accountId,string $provider,int $revision):array
    {
        $this->availability->requireAvailable($provider);
        if ($accountId<1 || $revision<1 || !in_array($provider,['gmail','microsoft'],true)) throw new RuntimeException('Invalid OAuth account context.');
        $owner=$this->ownerId;
        $s=$this->db->prepare("SELECT a.email,COALESCE(m.generation,0) AS generation FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id LEFT JOIN MailCloudOAuthMetadata m ON m.owner_id=a.owner_id AND m.account_id=a.id WHERE a.owner_id=? AND a.id=? AND a.provider=? AND a.config_revision=? AND a.status IN ('pending','reauth_required') AND u.userstatus='Activo'");
        if (!$s) throw new RuntimeException('OAuth account lookup unavailable.');
        try {
            $s->bind_param('iisi',$owner,$accountId,$provider,$revision);
            if (!$s->execute()) throw new RuntimeException('OAuth account lookup failed.');
            $row=$s->get_result()->fetch_assoc();
            if (!$row) throw new RuntimeException('OAuth account unavailable.');
            return ['email'=>$row['email'],'generation'=>(int)$row['generation']];
        } finally {$s->close();}
    }

    public function begin(array &$session,MailOAuthRequest $request,int $accountId,int $revision,int $now):string
    {
        $account=$this->account($accountId,$request->provider(),$revision);
        $url=(new MailOAuthState())->begin($session,$request,$this->ownerId,$accountId,$revision,$now,$account['generation']);
        return $url;
    }

    /** Consume once, recheck DB ownership/revision/generation, then persist session before exchange. */
    public function consume(array &$session,MailOAuthRequest $request,string $state,int $now):array
    {
        $context=(new MailOAuthState())->consume($session,$request,$state,$this->ownerId,$now);
        $account=$this->account($context['account_id'],$context['provider'],$context['revision']);
        if ($account['generation']!==$context['generation']) throw new RuntimeException('OAuth authorization superseded.');
        $context['email']=$account['email'];
        return $context;
    }
}
