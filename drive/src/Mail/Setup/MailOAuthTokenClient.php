<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use RuntimeException;

/** Server-only token exchange. No persistence or account readiness side effects. */
final class MailOAuthTokenClient
{
    public function __construct(private readonly MailOAuthRequest $request, #[\SensitiveParameter] private readonly string $clientSecret)
    {
        if ($clientSecret==='' || strlen($clientSecret)>4096 || preg_match('/[\x00-\x20\x7f]/',$clientSecret)) throw new RuntimeException('Invalid OAuth client secret.');
    }

    public function provider():string {return $this->request->provider();}
    public function matches(MailOAuthRequest $request):bool {return $this->provider()===$request->provider() && $this->request->clientId()===$request->clientId() && $this->request->redirectUri()===$request->redirectUri();}

    private function fields():array
    {
        return ['client_id'=>$this->request->clientId(),'client_secret'=>$this->clientSecret];
    }

    public function exchange(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $verifier, int $now):array
    {
        if ($code==='' || strlen($code)>8192 || preg_match('/[\x00-\x20\x7f]/',$code)
            || !preg_match('/\A[A-Za-z0-9_-]{43}\z/D',$verifier)) throw new RuntimeException('Invalid OAuth authorization code.');
        return $this->send($this->fields()+['grant_type'=>'authorization_code','code'=>$code,'code_verifier'=>$verifier,'redirect_uri'=>$this->request->redirectUri()],$now,null);
    }

    public function refresh(#[\SensitiveParameter] string $refreshToken,int $now):array
    {
        self::validateToken($refreshToken);
        return $this->send($this->fields()+['grant_type'=>'refresh_token','refresh_token'=>$refreshToken],$now,$refreshToken);
    }

    private function send(#[\SensitiveParameter] array $fields,int $now,#[\SensitiveParameter] ?string $previous):array
    {
        if ($now<1 || $now>PHP_INT_MAX-86400) throw new RuntimeException('Invalid OAuth clock.');
        $reply=(new MailOAuthHttpTransport())->post($this->request,$fields);
        return self::parseResponse($reply['status'],$reply['body'],$now,$previous);
    }

    private static function validateToken(#[\SensitiveParameter] mixed $token):void
    {
        if (!is_string($token) || $token==='' || strlen($token)>16384 || preg_match('/[^\x21-\x7e]/',$token)) throw new RuntimeException('Invalid OAuth token.');
    }

    /** Pure parser for offline tests. Previous token is retained only if refresh response omits it. */
    public static function parseResponse(int $status,#[\SensitiveParameter] string $body,int $now,#[\SensitiveParameter] ?string $previous=null):array
    {
        if ($status!==200 || strlen($body)>65536 || $now<1 || $now>PHP_INT_MAX-86400) throw new RuntimeException('OAuth token exchange rejected.');
        try {$data=json_decode($body,true,8,JSON_THROW_ON_ERROR);}
        catch (\JsonException $e) {throw new RuntimeException('Invalid OAuth token response.');}
        if (!is_array($data) || isset($data['error']) || !is_string($data['token_type']??null) || strcasecmp($data['token_type'],'Bearer')!==0
            || !is_int($data['expires_in']??null) || $data['expires_in']<1 || $data['expires_in']>86400) throw new RuntimeException('Invalid OAuth token metadata.');
        $access=$data['access_token']??null;
        $refresh=array_key_exists('refresh_token',$data)?$data['refresh_token']:$previous;
        self::validateToken($access);self::validateToken($refresh);
        $scope=$data['scope']??null;
        if ($scope!==null && (!is_string($scope) || strlen($scope)>4096 || preg_match('/[\x00-\x1f\x7f]/',$scope))) throw new RuntimeException('Invalid OAuth scope metadata.');
        return ['access_token'=>$access,'refresh_token'=>$refresh,'expires_at'=>$now+$data['expires_in'],'scope'=>$scope];
    }

    public function __serialize():array {throw new RuntimeException('OAuth client cannot be serialized.');}
    public function __unserialize(array $data):void {throw new RuntimeException('OAuth client cannot be unserialized.');}
    public function __debugInfo():array {return ['provider'=>$this->request->provider()];}
    private function __clone(){}
}
