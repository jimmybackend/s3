<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use RuntimeException;

/** Offline OAuth request builder. Client IDs and redirect URI must come from operator configuration. */
final class MailOAuthRequest
{
    public function __construct(
        private readonly string $provider,
        private readonly string $clientId,
        private readonly string $redirectUri
    ) {
        if (!in_array($provider,['gmail','microsoft'],true) || $clientId==='' || strlen($clientId)>512 || preg_match('/[^\x21-\x7e]/',$clientId)) throw new RuntimeException('Invalid OAuth client.');
        $parts=parse_url($redirectUri);
        if (!is_array($parts) || ($parts['scheme']??null)!=='https' || empty($parts['host']) || empty($parts['path'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || isset($parts['port']) || preg_match('/[^\x21-\x7e]/',$redirectUri) || strlen($redirectUri)>2048) throw new RuntimeException('Invalid OAuth redirect.');
    }

    public function provider(): string {return $this->provider;}
    public function clientId(): string {return $this->clientId;}
    public function redirectUri(): string {return $this->redirectUri;}

    public function authorizationUrl(string $state,string $challenge): string
    {
        if (!preg_match('/\A[A-Za-z0-9_-]{43}\z/D',$state) || !preg_match('/\A[A-Za-z0-9_-]{43}\z/D',$challenge)) throw new RuntimeException('Invalid OAuth request material.');
        $params=['client_id'=>$this->clientId,'redirect_uri'=>$this->redirectUri,'response_type'=>'code','state'=>$state,'code_challenge'=>$challenge,'code_challenge_method'=>'S256'];
        if ($this->provider==='gmail') {
            $url='https://accounts.google.com/o/oauth2/v2/auth';
            $params+=['scope'=>'https://mail.google.com/','access_type'=>'offline','prompt'=>'consent select_account'];
        } else {
            $url='https://login.microsoftonline.com/common/oauth2/v2.0/authorize';
            $params+=['scope'=>'https://outlook.office.com/IMAP.AccessAsUser.All https://outlook.office.com/SMTP.Send offline_access','response_mode'=>'query','prompt'=>'select_account'];
        }
        return $url.'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    }

    public function tokenEndpoint(): string
    {
        return $this->provider==='gmail'?'https://oauth2.googleapis.com/token':'https://login.microsoftonline.com/common/oauth2/v2.0/token';
    }
}
