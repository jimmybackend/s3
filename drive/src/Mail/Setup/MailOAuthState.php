<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use RuntimeException;

/**
 * State stored in an exclusively locked server-side authenticated session.
 * Caller must persist consumption before network exchange, regenerate session ID
 * at login and destroy pending state at logout. Never store this array in cookies.
 */
final class MailOAuthState
{
    private const KEY='mail_oauth_pending_v1';
    private const TTL=600;

    private static function encode(string $bytes):string {return rtrim(strtr(base64_encode($bytes),'+/','-_'),'=');}

    public function begin(array &$session,MailOAuthRequest $request,int $ownerId,int $accountId,int $revision,int $now,int $generation=0):string
    {
        if ($ownerId<1 || $accountId<1 || $revision<1 || $now<1 || $generation<0 || $generation>=2147483647) throw new RuntimeException('Invalid OAuth context.');
        $state=self::encode(random_bytes(32));
        $verifier=self::encode(random_bytes(32));
        $challenge=self::encode(hash('sha256',$verifier,true));
        // Only one pending request per session. Starting a new flow invalidates the previous one.
        $session[self::KEY]=[
            'state_hash'=>hash('sha256',$state),'verifier'=>$verifier,
            'provider'=>$request->provider(),'client_id'=>$request->clientId(),'redirect_uri'=>$request->redirectUri(),
            'owner_id'=>$ownerId,'account_id'=>$accountId,'revision'=>$revision,'issued_at'=>$now,'generation'=>$generation,
        ];
        return $request->authorizationUrl($state,$challenge);
    }

    /** Returns server-only exchange context. A failed callback also consumes the pending request. */
    public function consume(array &$session,MailOAuthRequest $request,string $state,int $authenticatedOwnerId,int $now):array
    {
        $p=$session[self::KEY]??null;
        unset($session[self::KEY]);
        if (!is_array($p) || $authenticatedOwnerId<1 || !preg_match('/\A[A-Za-z0-9_-]{43}\z/D',$state)
            || !is_string($p['state_hash']??null) || !hash_equals($p['state_hash'],hash('sha256',$state))
            || ($p['owner_id']??null)!==$authenticatedOwnerId || ($p['provider']??null)!==$request->provider()
            || ($p['client_id']??null)!==$request->clientId() || ($p['redirect_uri']??null)!==$request->redirectUri()
            || !is_int($p['issued_at']??null) || $now<$p['issued_at'] || $now-$p['issued_at']>self::TTL
            || !is_int($p['account_id']??null) || $p['account_id']<1 || !is_int($p['revision']??null) || $p['revision']<1
            || !is_int($p['generation']??null) || $p['generation']<0 || $p['generation']>=2147483647
            || !is_string($p['verifier']??null) || !preg_match('/\A[A-Za-z0-9_-]{43}\z/D',$p['verifier'])) throw new RuntimeException('OAuth authorization expired or invalid.');
        unset($p['state_hash']);
        return $p;
    }
}
