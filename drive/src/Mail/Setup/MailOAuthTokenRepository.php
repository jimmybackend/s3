<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Accounts\MailCredentialCipher;
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring;
use mysqli;
use RuntimeException;

/** Server-only candidate token storage. Dedicated connection, no enclosing transaction. */
final class MailOAuthTokenRepository
{
    public function __construct(private mysqli $db,private readonly int $ownerId,private MailCredentialCipher|MailCredentialKeyring $cipher)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    /** Initial exchange or replacement after a separately authorized setup. Never marks ready.
     * Expected generation is zero for first write; otherwise exact last observed generation.
     * Scope and identity authorization must be independently verified by caller before use.
     */
    public function store(int $accountId,string $provider,int $revision,int $expectedGeneration,#[\SensitiveParameter] array $tokens,int $now):int
    {
        return $this->storeForState($accountId, $provider, $revision, $expectedGeneration, $tokens, $now, false);
    }

    /** Runtime refresh uses UPDATE semantics enforced by the exact existing generation and ready state. */
    public function storeRuntimeRefresh(int $accountId, string $provider, int $revision, int $expectedGeneration, #[\SensitiveParameter] array $tokens, int $now): int
    {
        if ($expectedGeneration < 1) throw new RuntimeException('Missing OAuth runtime generation.');
        return $this->storeForState($accountId, $provider, $revision, $expectedGeneration, $tokens, $now, true);
    }

    private function storeForState(int $accountId, string $provider, int $revision, int $expectedGeneration, #[\SensitiveParameter] array $tokens, int $now, bool $runtime): int
    {
        if ($accountId<1 || $revision<1 || $expectedGeneration<0 || $expectedGeneration>=2147483647 || $now<1 || $now>PHP_INT_MAX-86400 || !in_array($provider,['gmail','microsoft'],true)) throw new RuntimeException('Invalid OAuth storage context.');
        $expiry=$tokens['expires_at']??null;
        if (!is_int($expiry) || $expiry<=$now || $expiry>$now+86400) throw new RuntimeException('Invalid OAuth expiry.');
        $scope=$tokens['scope']??null;
        if ($scope!==null && (!is_string($scope) || strlen($scope)>4096 || preg_match('/[\x00-\x1f\x7f]/',$scope))) throw new RuntimeException('Invalid OAuth scope.');
        $encrypted=[];
        foreach (['access_token'=>'oauth_access','refresh_token'=>'oauth_refresh'] as $field=>$purpose) {
            $secret=$tokens[$field]??null;
            if (!is_string($secret) || $secret==='' || strlen($secret)>16384 || preg_match('/[^\x21-\x7e]/',$secret)) throw new RuntimeException('Invalid OAuth credential.');
            $encrypted[$purpose]=$this->cipher->encrypt($this->ownerId,$accountId,$purpose,$secret);
        }
        unset($secret,$tokens);
        $owner=$this->ownerId;
        if (!$this->db->begin_transaction()) throw new RuntimeException('OAuth transaction unavailable.');
        try {
            $state = $runtime ? "= 'ready'" : "IN ('pending','reauth_required')";
            $s=$this->db->prepare("SELECT a.id FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id WHERE a.owner_id=? AND a.id=? AND a.provider=? AND a.config_revision=? AND a.status $state AND u.userstatus='Activo' FOR UPDATE");
            if (!$s) throw new RuntimeException('OAuth account lookup unavailable.');
            try {
                $s->bind_param('iisi',$owner,$accountId,$provider,$revision);
                if (!$s->execute() || !$s->get_result()->fetch_row()) throw new RuntimeException('OAuth account unavailable.');
            } finally {$s->close();}
            $s=$this->db->prepare('SELECT generation FROM MailCloudOAuthMetadata WHERE owner_id=? AND account_id=? FOR UPDATE');
            if (!$s) throw new RuntimeException('OAuth generation lookup unavailable.');
            try {
                $s->bind_param('ii',$owner,$accountId);
                if (!$s->execute()) throw new RuntimeException('OAuth generation lookup failed.');
                $row=$s->get_result()->fetch_assoc();
                $generation=$row?(int)$row['generation']:0;
            } finally {$s->close();}
            if ($generation!==$expectedGeneration) throw new RuntimeException('OAuth generation conflict.');
            $next=$generation+1;
            foreach ($encrypted as $purpose=>$envelope) {
                $s=$this->db->prepare('INSERT INTO MailCloudCredentials(owner_id,account_id,purpose,envelope) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE envelope=VALUES(envelope)');
                if (!$s) throw new RuntimeException('OAuth credential statement unavailable.');
                try {
                    $s->bind_param('iiss',$owner,$accountId,$purpose,$envelope);
                    if (!$s->execute()) throw new RuntimeException('OAuth credential storage failed.');
                } finally {$s->close();}
            }
            $s=$this->db->prepare('INSERT INTO MailCloudOAuthMetadata(owner_id,account_id,generation,expires_at,granted_scope) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE generation=VALUES(generation),expires_at=VALUES(expires_at),granted_scope=VALUES(granted_scope)');
            if (!$s) throw new RuntimeException('OAuth metadata statement unavailable.');
            try {
                $s->bind_param('iiiis',$owner,$accountId,$next,$expiry,$scope);
                if (!$s->execute()) throw new RuntimeException('OAuth metadata storage failed.');
            } finally {$s->close();}
            if (!$this->db->commit()) throw new RuntimeException('OAuth commit failed.');
            return $next;
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw new RuntimeException('OAuth token persistence denied or failed.');
        }
    }

    /** Metadata only; never returns credential envelopes or plaintext. */
    public function metadata(int $accountId):?array
    {
        if ($accountId<1) throw new RuntimeException('Invalid OAuth account.');
        $owner=$this->ownerId;
        $s=$this->db->prepare("SELECT m.generation,m.expires_at,m.granted_scope FROM MailCloudOAuthMetadata m JOIN MailCloudAccounts a ON a.owner_id=m.owner_id AND a.id=m.account_id JOIN Users u ON u.id=a.owner_id WHERE m.owner_id=? AND m.account_id=? AND a.provider IN ('gmail','microsoft') AND a.status IN ('pending','reauth_required') AND u.userstatus='Activo'");
        if (!$s) throw new RuntimeException('OAuth metadata unavailable.');
        try {
            $s->bind_param('ii',$owner,$accountId);
            if (!$s->execute()) throw new RuntimeException('OAuth metadata lookup failed.');
            $row=$s->get_result()->fetch_assoc();
            if (!$row) return null;
            return ['generation'=>(int)$row['generation'],'expires_at'=>(int)$row['expires_at'],'granted_scope'=>$row['granted_scope']];
        } finally {$s->close();}
    }

    /** Internal coherent snapshot for setup refresh. Never expose or log its result. */
    public function refreshSnapshot(int $accountId,string $provider,int $revision,int $now,int $leadSeconds=120):?array
    {
        return $this->refreshSnapshotForState($accountId, $provider, $revision, $now, $leadSeconds, false);
    }

    public function runtimeRefreshSnapshot(int $accountId, string $provider, int $revision, int $now): ?array
    {
        return $this->refreshSnapshotForState($accountId, $provider, $revision, $now, 120, true);
    }

    private function refreshSnapshotForState(int $accountId, string $provider, int $revision, int $now, int $leadSeconds, bool $runtime): ?array
    {
        if ($accountId<1 || $revision<1 || $now<1 || $now>PHP_INT_MAX-600 || $leadSeconds<0 || $leadSeconds>600 || !in_array($provider,['gmail','microsoft'],true)) throw new RuntimeException('Invalid OAuth refresh context.');
        $owner=$this->ownerId;
        $state = $runtime ? "= 'ready'" : "IN ('pending','reauth_required')";
        $s=$this->db->prepare("SELECT m.generation,m.expires_at,m.granted_scope,c.envelope FROM MailCloudOAuthMetadata m
            JOIN MailCloudAccounts a ON a.owner_id=m.owner_id AND a.id=m.account_id
            JOIN Users u ON u.id=a.owner_id
            JOIN MailCloudCredentials c ON c.owner_id=m.owner_id AND c.account_id=m.account_id AND c.purpose='oauth_refresh'
            WHERE m.owner_id=? AND m.account_id=? AND a.provider=? AND a.config_revision=? AND a.status $state AND u.userstatus='Activo'");
        if (!$s) throw new RuntimeException('OAuth refresh lookup unavailable.');
        try {
            $s->bind_param('iisi',$owner,$accountId,$provider,$revision);
            if (!$s->execute()) throw new RuntimeException('OAuth refresh lookup failed.');
            $row=$s->get_result()->fetch_assoc();
            if (!$row) throw new RuntimeException('OAuth refresh account unavailable.');
            if ((int)$row['expires_at']>$now+$leadSeconds) return null;
            return ['generation'=>(int)$row['generation'],'scope'=>$row['granted_scope'],
                'refresh_token'=>$this->cipher->decrypt($owner,$accountId,'oauth_refresh',$row['envelope'])];
        } finally {$s->close();}
    }
}
