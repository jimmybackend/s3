<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Accounts\MailCredentialCipher;
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring;
use ArcadeCloud\Drive\Mail\Accounts\{MailRuntimeAdmission, MailRuntimeSnapshotRepository};
use ArcadeCloud\Drive\Mail\Submission\MailSmtpAdmission;
use mysqli;
use RuntimeException;

/** Serialized setup and runtime refresh. Dedicated nonpersistent DB connection, no enclosing transaction.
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

    public function refreshRuntimeIfDue(int $accountId, int $revision, int $now, callable $loadConfig, bool $forSubmission = false): array
    {
        return $this->coordinateRuntime($accountId, $revision, $now, $loadConfig,
            static function (MailOAuthRequest $profile, #[\SensitiveParameter] string $refreshToken, int $clock): array {
                return MailOAuthClientSecretFile::load($profile)->refresh($refreshToken, $clock);
            }, $forSubmission);
    }

    /** Test seam. Policy and profile are still evaluated against the current account. */
    public function coordinateRuntime(int $accountId, int $revision, int $now, callable $loadConfig, callable $request, bool $forSubmission = false): array
    {
        $lock = new MailOAuthAccountLock($this->db, $this->ownerId, $accountId);
        if (!$lock->acquire()) return ['status'=>'busy'];
        $snapshot = null;
        $response = null;
        try {
            $snapshots = new MailRuntimeSnapshotRepository($this->db, $this->ownerId);
            $read = $forSubmission ? $snapshots->smtp(...) : $snapshots->imap(...);
            $getProfile = $forSubmission ? MailOAuthDesktopProfile::submissionRequest(...) : MailOAuthDesktopProfile::runtimeRequest(...);
            $row = $read($accountId, $revision);
            $config = $loadConfig();
            $provider = $row['provider'];
            if (!in_array($provider, ['gmail','microsoft'], true)) throw new RuntimeException('OAuth provider unavailable.');
            if ($forSubmission) (new MailSmtpAdmission($config, $this->ownerId))->authorize($row, $now, true);
            else (new MailRuntimeAdmission($config, $this->ownerId))->requireOAuthRefresh($row, $now);
            if ($row['expires_at'] > $now + 120) return ['status'=>'not_due'];
            $profile = $getProfile($config, $provider);
            $snapshot = $this->tokens->runtimeRefreshSnapshot($accountId, $provider, $revision, $now);
            if ($snapshot === null || $snapshot['generation'] !== $row['generation'] || $read($accountId, $revision) !== $row) {
                throw new RuntimeException('OAuth runtime snapshot changed.');
            }

            // All provider I/O occurs under the account lock, outside a transaction.
            $response = $request($profile, $snapshot['refresh_token'], $now);
            if (!is_array($response)) throw new RuntimeException('Invalid OAuth refresh response.');
            $response['scope'] ??= $snapshot['scope'];
            $currentConfig = $loadConfig();
            $refreshed = array_replace($row, [
                'expires_at'=>$response['expires_at'] ?? null,
                'granted_scope'=>$response['scope'],
            ]);
            if ($forSubmission) (new MailSmtpAdmission($currentConfig, $this->ownerId))->authorize($refreshed, $now);
            else (new MailRuntimeAdmission($currentConfig, $this->ownerId))->requireImap($row, $refreshed, $now);
            $currentProfile = $getProfile($currentConfig, $provider);
            if ($profile->clientId() !== $currentProfile->clientId()
                || $profile->redirectUri() !== $currentProfile->redirectUri()
                || !$lock->held() || $read($accountId, $revision) !== $row) {
                throw new RuntimeException('OAuth runtime authorization changed.');
            }
            $next = $this->tokens->storeRuntimeRefresh($accountId, $provider, $revision, $snapshot['generation'], $response, $now);
            return ['status'=>'refreshed', 'generation'=>$next];
        } finally {
            $this->clearSecrets($snapshot, $response);
            $lock->release();
        }
    }

    /** Internal test seam. Callback is trusted server code, never a request-supplied callable. */
    public function coordinate(int $accountId,string $provider,int $revision,int $now,callable $request):array
    {
        if ($accountId<1 || $revision<1 || $now<1 || !in_array($provider,['gmail','microsoft'],true)) throw new RuntimeException('Invalid OAuth refresh context.');
        $lock=new MailOAuthAccountLock($this->db,$this->ownerId,$accountId);
        if (!$lock->acquire()) return ['status'=>'busy'];
        $snapshot=null;$response=null;
        try {
            $snapshot=$this->tokens->refreshSnapshot($accountId,$provider,$revision,$now);
            if ($snapshot===null) return ['status'=>'not_due'];
            // No DB transaction is held open during the bounded network request.
            $response=$request($snapshot['refresh_token'],$now);
            if (!is_array($response)) throw new RuntimeException('Invalid OAuth refresh response.');
            if (($response['scope']??null)===null) $response['scope']=$snapshot['scope'];
            if (!$lock->held()) throw new RuntimeException('OAuth refresh lock lost.');
            $next=$this->tokens->store($accountId,$provider,$revision,$snapshot['generation'],$response,$now);
            return ['status'=>'refreshed','generation'=>$next];
        } finally {
            $this->clearSecrets($snapshot, $response);
            $lock->release();
        }
    }

    private function clearSecrets(#[\SensitiveParameter] ?array &$snapshot, #[\SensitiveParameter] mixed &$response): void
    {
        if (is_string($snapshot['refresh_token'] ?? null)) sodium_memzero($snapshot['refresh_token']);
        if (is_array($response)) foreach (['access_token','refresh_token'] as $field) {
            if (is_string($response[$field] ?? null)) sodium_memzero($response[$field]);
        }
    }
}
