<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use RuntimeException;

/** Pure HTTP guard; no cross-origin requests, request-supplied identity or query credentials. */
final class MailSetupHttpGuard
{
    public static function authorize(array $server,#[\SensitiveParameter] string $expected):void
    {
        if (($server['REQUEST_METHOD']??'')!=='POST') throw new RuntimeException('POST required.',405);
        if (strtolower(trim(explode(';',(string)($server['CONTENT_TYPE']??''),2)[0]))!=='application/json') throw new RuntimeException('JSON required.',415);
        if (isset($server['HTTP_SEC_FETCH_SITE']) && $server['HTTP_SEC_FETCH_SITE']!=='same-origin') throw new RuntimeException('Origin denied.',403);
        $provided=$server['HTTP_X_MAIL_CSRF']??null;
        if (!preg_match('/\A[a-f0-9]{64}\z/D',$expected) || !is_string($provided) || !hash_equals($expected,$provided)) throw new RuntimeException('Request denied.',403);
    }
}
