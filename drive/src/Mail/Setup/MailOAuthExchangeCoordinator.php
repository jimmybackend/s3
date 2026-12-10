<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use ArcadeCloud\Drive\Mail\Accounts\{MailCredentialCipher,MailCredentialKeyring};
use mysqli;
use RuntimeException;

/** Internal setup operation only. Session consumption must be persisted before invocation.
 * No HTTP routes, automatic retries, ready transitions or production authorization.
 */
final class MailOAuthExchangeCoordinator
{
    private MailOAuthTokenRepository $tokens;
    private MailOAuthSetupAuthorization $gate;
    public function __construct(private mysqli $db,private readonly int $ownerId,MailCredentialCipher|MailCredentialKeyring $cipher,MailSetupAvailability $availability)
    {
        $this->tokens=new MailOAuthTokenRepository($db,$ownerId,$cipher);
        $this->gate=new MailOAuthSetupAuthorization($db,$ownerId,$availability);
    }
    public function complete(MailOAuthRequest $request,MailOAuthTokenClient $client,#[\SensitiveParameter] array $context,#[\SensitiveParameter] string $code,int $now):array
    {
        if (!$client->matches($request)) throw new RuntimeException('OAuth client mismatch.');
        return $this->coordinate($request,$context,$now,
            static fn(string $verifier,int $clock):array=>$client->exchange($code,$verifier,$clock),
            static function(string $provider,string $email,#[\SensitiveParameter] string $token):void {
                $profile=(new MailProviderCatalog())->profile($provider);
                $probe=new MailAccessProbe();
                $probe->externalImap($profile['imap'],'oauth2',$email,$token);
                $probe->externalSmtp($profile['smtp'],'oauth2',$email,$token,$email);
            });
    }

    /** Trusted internal test seam; never expose callbacks or context to HTTP callers. */
    public function coordinate(MailOAuthRequest $request,#[\SensitiveParameter] array $context,int $now,callable $exchange,callable $probe):array
    {
        $provider=$request->provider();
        if (($context['owner_id']??null)!==$this->ownerId || ($context['provider']??null)!==$provider
            || ($context['client_id']??null)!==$request->clientId() || ($context['redirect_uri']??null)!==$request->redirectUri()
            || !is_int($context['account_id']??null) || !is_int($context['revision']??null)
            || !is_int($context['generation']??null) || !is_string($context['email']??null)
            || !is_string($context['verifier']??null) || !preg_match('/\A[A-Za-z0-9_-]{43}\z/D',$context['verifier'])
            || !is_int($context['issued_at']??null) || $now<$context['issued_at'] || $now-$context['issued_at']>600) throw new RuntimeException('Invalid OAuth exchange context.');
        $id=$context['account_id'];$revision=$context['revision'];
        $lock=new MailOAuthAccountLock($this->db,$this->ownerId,$id);
        if (!$lock->acquire()) return ['status'=>'busy'];
        $tokens=null;
        try {
            $account=$this->gate->account($id,$provider,$revision);
            if ($account['generation']!==$context['generation'] || $account['email']!==$context['email']) throw new RuntimeException('OAuth setup superseded.');
            $tokens=$exchange($context['verifier'],$now);
            if (!is_array($tokens) || !is_string($tokens['access_token']??null) || !is_string($tokens['refresh_token']??null)) throw new RuntimeException('Invalid OAuth response.');
            self::requireScopes($provider,$tokens['scope']??null);
            $probe($provider,$account['email'],$tokens['access_token']);
            if (!$lock->held()) throw new RuntimeException('OAuth exchange lock lost.');
            $generation=$this->tokens->store($id,$provider,$revision,$account['generation'],$tokens,$now);
            return ['status'=>'verified_pending','generation'=>$generation];
        } finally {
            if (is_array($tokens)) foreach (['access_token','refresh_token'] as $field) {
                if (is_string($tokens[$field]??null)) sodium_memzero($tokens[$field]);
            }
            $lock->release();
        }
    }
    private static function requireScopes(string $provider,mixed $scope):void
    {
        if (!is_string($scope) || strlen($scope)>4096) throw new RuntimeException('OAuth scope evidence unavailable.');
        $granted=preg_split('/ +/',trim($scope),-1,PREG_SPLIT_NO_EMPTY);
        $required=$provider==='gmail'?['https://mail.google.com/']:['https://outlook.office.com/IMAP.AccessAsUser.All','https://outlook.office.com/SMTP.Send'];
        foreach ($required as $value) if (!in_array($value,$granted,true)) throw new RuntimeException('Required OAuth mail scope unavailable.');
    }
}
