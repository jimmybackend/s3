<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use RuntimeException;

/** Fixed-destination OAuth HTTPS transport; never follows redirects or uses environment proxies. */
final class MailOAuthHttpTransport
{
    public function post(MailOAuthRequest $request, #[\SensitiveParameter] array $fields): array
    {
        $url=$request->tokenEndpoint();
        if (!in_array($url,['https://oauth2.googleapis.com/token','https://login.microsoftonline.com/common/oauth2/v2.0/token'],true)) throw new RuntimeException('Invalid token destination.');
        $body=http_build_query($fields,'','&',PHP_QUERY_RFC3986);
        if (strlen($body)>65536) throw new RuntimeException('OAuth request exceeds limit.');
        $ch=curl_init($url);
        if ($ch===false) throw new RuntimeException('OAuth transport unavailable.');
        $response='';
        try {
            if (!curl_setopt_array($ch,[
                CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
                CURLOPT_HTTPHEADER=>['Content-Type: application/x-www-form-urlencoded','Accept: application/json'],
                CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_PROXY=>'',CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,
                CURLOPT_HEADER=>false,CURLOPT_RETURNTRANSFER=>false,
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$response):int {
                    if (strlen($response)+strlen($chunk)>65536) return 0;
                    $response.=$chunk;return strlen($chunk);
                },
            ])) throw new RuntimeException('OAuth transport configuration failed.');
            if (curl_exec($ch)===false) throw new RuntimeException('OAuth token request failed.');
            $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
            // Do not expose provider response bodies or curl diagnostics in exceptions.
            return ['status'=>$status,'body'=>$response];
        } finally {curl_close($ch);}
    }
}
