<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Accounts\MailCredentialCipher;
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring;
use mysqli;
use RuntimeException;

/** Candidate setup refresh only. Dedicated nonpersistent DB connection, no enclosing transaction.
 * All provider-side refreshes for an account must use this coordinator.
 */
final class MailOAuthRefreshCoordinator
{
    private MailOAuthTokenRepository $tokens;
    public function __construct(private mysqli $db,private readonly int $ownerId,MailCredentialCipher|MailCredentialKeyring $cipher)
    {
        $this->tokens=new MailOAuthTokenRepository($db,$ownerId,$cipher);
    }

    public function refreshIfDue(int $accountId,int $revision,MailOAuthTokenClient $client,int $now):array
    {
        return $this->coordinate($accountId,$client->provider(),$revision,$now,
            static fn(#[\SensitiveParameter] string $token,int $clock):array=>$client->refresh($token,$clock));
    }

    /** Internal test seam. Callback is trusted server code, never a request-supplied callable. */
    public function coordinate(int $accountId,string $provider,int $revision,int $now,callable $request):array
    {
        if ($accountId<1 || $revision<1 || $now<1 || !in_array($provider,['gmail','microsoft'],true)) throw new RuntimeException('Invalid OAuth refresh context.');
        $row=$this->db->query('SELECT DATABASE() AS db_name')->fetch_assoc();
        if (empty($row['db_name'])) throw new RuntimeException('OAuth database unavailable.');
        $name='mail-refresh:'.substr(hash('sha256',$row['db_name'].':'.$this->ownerId.':'.$accountId),0,48);
        // Reject recursive use as named locks can be reentrant on a single session.
        if ($this->lockQuery('SELECT IS_USED_LOCK(?) = CONNECTION_ID()',$name)===1) throw new RuntimeException('Recursive OAuth refresh denied.');
        $acquired=$this->lockQuery('SELECT GET_LOCK(?,0)',$name);
        if ($acquired===0) return ['status'=>'busy'];
        if ($acquired!==1) throw new RuntimeException('OAuth refresh lock unavailable.');
        $snapshot=null;$response=null;
        try {
            $snapshot=$this->tokens->refreshSnapshot($accountId,$provider,$revision,$now);
            if ($snapshot===null) return ['status'=>'not_due'];
            // No DB transaction is held open during the bounded network request.
            $response=$request($snapshot['refresh_token'],$now);
            if (!is_array($response)) throw new RuntimeException('Invalid OAuth refresh response.');
            if (($response['scope']??null)===null) $response['scope']=$snapshot['scope'];
            if ($this->lockQuery('SELECT IS_USED_LOCK(?) = CONNECTION_ID()',$name)!==1) throw new RuntimeException('OAuth refresh lock lost.');
            $next=$this->tokens->store($accountId,$provider,$revision,$snapshot['generation'],$response,$now);
            return ['status'=>'refreshed','generation'=>$next];
        } finally {
            if (is_string($snapshot['refresh_token']??null)) sodium_memzero($snapshot['refresh_token']);
            if (is_array($response)) foreach (['access_token','refresh_token'] as $field) {
                if (is_string($response[$field]??null)) sodium_memzero($response[$field]);
            }
            $this->lockQuery('SELECT RELEASE_LOCK(?)',$name);
        }
    }

    private function lockQuery(string $sql,string $name):?int
    {
        $s=$this->db->prepare($sql);
        if (!$s) throw new RuntimeException('OAuth lock statement unavailable.');
        try {
            $s->bind_param('s',$name);
            if (!$s->execute()) throw new RuntimeException('OAuth lock query failed.');
            $row=$s->get_result()->fetch_row();
            return isset($row[0])?(int)$row[0]:null;
        } finally {$s->close();}
    }
}
