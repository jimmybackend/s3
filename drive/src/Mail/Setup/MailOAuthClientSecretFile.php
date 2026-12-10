<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use RuntimeException;

/** Fixed root-owned secret file, separate from public OAuth registration metadata. */
final class MailOAuthClientSecretFile
{
    public static function load(MailOAuthRequest $request):MailOAuthTokenClient
    {
        return self::read('/etc/arcadecloud-drive/mail-oauth-secrets.json',0,$request);
    }
    /** Internal test seam. */
    public static function read(string $path,int $uid,MailOAuthRequest $request):MailOAuthTokenClient
    {
        if ($uid<0 || !str_starts_with($path,'/') || realpath($path)!==$path) throw new RuntimeException('OAuth secret file unavailable.');
        for ($dir=dirname($path);; $dir=dirname($dir)) {
            clearstatcache(true,$dir);
            $d=@lstat($dir);
            if (!$d || ($d['mode']&0170000)!==0040000 || ($d['mode']&0022)!==0 || !in_array($d['uid'],[0,$uid],true)) throw new RuntimeException('Unsafe OAuth secret directory.');
            if ($dir==='/') break;
        }
        clearstatcache(true,$path);
        $before=@lstat($path);
        if (!self::valid($before,$uid)) throw new RuntimeException('Unsafe OAuth secret file.');
        $f=@fopen($path,'rb');
        if (!$f) throw new RuntimeException('OAuth secret unreadable.');
        $raw=null;$data=null;$secret=null;
        try {
            $opened=fstat($f);
            if (!self::valid($opened,$uid) || $before['dev']!==$opened['dev'] || $before['ino']!==$opened['ino']) throw new RuntimeException('OAuth secret file changed.');
            $raw=stream_get_contents($f,16385);
            if (!is_string($raw) || strlen($raw)>16384) throw new RuntimeException('OAuth secret file too large.');
            $data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            $p=$data[$request->provider()]??null;
            if (!is_array($p) || ($p['client_id']??null)!==$request->clientId() || !is_string($p['client_secret']??null)) throw new RuntimeException('OAuth secret profile mismatch.');
            $secret=$p['client_secret'];
            return new MailOAuthTokenClient($request,$secret);
        } catch (\JsonException) {throw new RuntimeException('Invalid OAuth secret file.');}
        finally {
            fclose($f);
            if (function_exists('sodium_memzero')) {
                if (is_string($raw)) sodium_memzero($raw);
                if (is_string($secret)) sodium_memzero($secret);
            }
            unset($data,$p);
        }
    }
    private static function valid(array|false $s,int $uid):bool
    {
        return $s!==false && ($s['mode']&0170000)===0100000 && $s['uid']===$uid
            && in_array($s['mode']&07777,[0400,0440,0600,0640],true)
            && $s['nlink']===1 && $s['size']>0 && $s['size']<=16384;
    }
}
