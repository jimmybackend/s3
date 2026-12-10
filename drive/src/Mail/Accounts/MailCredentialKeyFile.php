<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use RuntimeException;

/** Production loader accepts no request-controlled path or ownership settings. */
final class MailCredentialKeyFile
{
    public static function load(): MailCredentialKeyring
    {
        return self::read('/etc/arcadecloud-drive/mail-keys.json',0);
    }

    /** Internal seam for offline tests; never expose to HTTP or arbitrary configuration input. */
    public static function read(string $path,int $trustedUid): MailCredentialKeyring
    {
        if (!extension_loaded('sodium')) throw new RuntimeException('Mail encryption unavailable.');
        if ($trustedUid<0 || !str_starts_with($path,'/') || realpath($path)!==$path) throw new RuntimeException('Unsafe mail key path.');
        $dir=dirname($path);
        // All ancestors must be non-writable by untrusted principals and not symlinks.
        while (true) {
            clearstatcache(true,$dir);
            $d=@lstat($dir);
            if (!$d || ($d['mode']&0170000)!==0040000 || ($d['mode']&0022)!==0 || !in_array($d['uid'],[0,$trustedUid],true)) throw new RuntimeException('Unsafe mail key directory.');
            if ($dir==='/') break;
            $dir=dirname($dir);
        }
        clearstatcache(true,$path);
        $before=@lstat($path);
        if (!self::valid($before,$trustedUid)) throw new RuntimeException('Unsafe mail key file.');
        $f=@fopen($path,'rb');
        if (!$f) throw new RuntimeException('Mail key file unavailable.');
        $raw=null;$data=null;$keys=[];
        try {
            $opened=fstat($f);
            if (!self::valid($opened,$trustedUid) || $before['dev']!==$opened['dev'] || $before['ino']!==$opened['ino']) throw new RuntimeException('Mail key file changed.');
            $raw=stream_get_contents($f,4097);
            if (!is_string($raw) || strlen($raw)>4096) throw new RuntimeException('Mail key file exceeds limit.');
            $data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            if (!is_array($data) || count($data)!==2 || !is_string($data['active']??null) || !is_array($data['keys']??null)) throw new RuntimeException('Invalid mail key file.');
            foreach ($data['keys'] as $id=>$encoded) {
                if (!is_string($id) || !is_string($encoded)) throw new RuntimeException('Invalid mail key entry.');
                $key=base64_decode($encoded,true);
                if ($key===false || strlen($key)!==32 || base64_encode($key)!==$encoded) throw new RuntimeException('Invalid mail key encoding.');
                $keys[$id]=$key;
            }
            return new MailCredentialKeyring($data['active'],$keys);
        } catch (\JsonException $e) {
            throw new RuntimeException('Invalid mail key JSON.');
        } finally {
            fclose($f);
            if (is_string($raw)) sodium_memzero($raw);
            foreach ($keys as &$key) sodium_memzero($key);
            unset($key,$data);
        }
    }

    private static function valid(array|false $s,int $uid): bool
    {
        return $s!==false && ($s['mode']&0170000)===0100000 && $s['uid']===$uid
            && in_array($s['mode']&07777,[0400,0440,0600,0640],true)
            && $s['nlink']===1 && $s['size']>0 && $s['size']<=4096;
    }
}
