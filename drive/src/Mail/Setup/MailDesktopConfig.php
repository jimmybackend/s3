<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use RuntimeException;

/** Read-only nonsecret operator configuration. No request-controlled paths. */
final class MailDesktopConfig
{
    public static function load():array
    {
        return self::read('/etc/arcadecloud-drive/mail-cloud.json',0);
    }
    /** Internal test seam. Missing or unreadable configuration is unavailable, never enabled. */
    public static function read(string $path,int $trustedUid):array
    {
        if ($trustedUid<0 || !str_starts_with($path,'/') || realpath($path)!==$path) throw new RuntimeException('Mail configuration unavailable.');
        for ($dir=dirname($path);; $dir=dirname($dir)) {
            clearstatcache(true,$dir);
            $d=@lstat($dir);
            if (!$d || ($d['mode']&0170000)!==0040000 || ($d['mode']&0022)!==0 || !in_array($d['uid'],[0,$trustedUid],true)) throw new RuntimeException('Mail configuration directory unsafe.');
            if ($dir==='/') break;
        }
        clearstatcache(true,$path);
        $before=@lstat($path);
        if (!self::valid($before,$trustedUid)) throw new RuntimeException('Mail configuration unsafe.');
        $f=@fopen($path,'rb');
        if (!$f) throw new RuntimeException('Mail configuration unreadable.');
        try {
            $opened=fstat($f);
            if (!self::valid($opened,$trustedUid) || $before['dev']!==$opened['dev'] || $before['ino']!==$opened['ino']) throw new RuntimeException('Mail configuration changed.');
            $raw=stream_get_contents($f,16385);
            if (!is_string($raw) || strlen($raw)>16384) throw new RuntimeException('Mail configuration too large.');
            $data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            if (!is_array($data) || ($data['schema_version']??null)!==1 || !is_bool($data['enabled']??null)) throw new RuntimeException('Mail configuration invalid.');
            $result=['schema_version'=>1,'enabled'=>$data['enabled']];
            // Runtime remains independently opt-in; this projection does not authorize connections.
            if (($data['runtime_enabled']??false)===true) {
                $result['runtime_enabled']=true;
            }
            if (($data['submission_enabled'] ?? false) === true) {
                $result['submission_enabled'] = true;
                $smtp = $data['institutional']['smtp'] ?? null;
                if (is_array($smtp) && ($smtp['enabled'] ?? false) === true) {
                    $result['institutional_submission'] = [
                        'host'=>$smtp['host'] ?? null,
                        'provider'=>$smtp['provider'] ?? null,
                        'port'=>$smtp['port'] ?? null,
                        'starttls_required'=>$smtp['starttls_required'] ?? null,
                    ];
                }
            }
            if (($data['archive']['enabled'] ?? false) === true && is_int($data['archive']['quota_bytes'] ?? null)
                && $data['archive']['quota_bytes'] > 0) {
                $result['archive'] = ['enabled'=>true, 'quota_bytes'=>$data['archive']['quota_bytes']];
                if (($data['archive']['automatic_enabled'] ?? false) === true) $result['archive']['automatic_enabled'] = true;
            }
            if (($data['backup']['enabled'] ?? false) === true) $result['backup'] = ['enabled'=>true];
            // An explicit additional write gate, independent of read-only preview.
            if (($data['desktop_setup_enabled']??false)===true) {
                $result['desktop_setup_enabled']=true;
                if (($data['desktop_oauth_enabled']??false)===true) $result['desktop_oauth_enabled']=true;
            }
            if (isset($result['runtime_enabled']) || isset($result['desktop_oauth_enabled']) || isset($result['submission_enabled'])) {
                $result['oauth_clients']=[];
                foreach (['gmail','microsoft'] as $provider) {
                    $p=$data['oauth_clients'][$provider]??null;
                    if (is_array($p)) $result['oauth_clients'][$provider]=['client_id'=>$p['client_id']??null,'redirect_uri'=>$p['redirect_uri']??null];
                }
            }
            if (isset($result['runtime_enabled']) || isset($result['desktop_setup_enabled']) || isset($result['submission_enabled'])) {
                $result['providers']=[];
                foreach (['custom','institutional','google_oauth','microsoft_oauth'] as $provider) {
                    if (($data['providers'][$provider]??false)===true) $result['providers'][$provider]=true;
                }
                if (($result['providers']['institutional'] ?? false) === true) {
                    $result['institutional_entitlements'] = $data['institutional_entitlements'] ?? [];
                }
            }
            return $result;
        } catch (\JsonException $e) {
            throw new RuntimeException('Mail configuration invalid.');
        } finally {fclose($f);}
    }
    private static function valid(array|false $s,int $uid):bool
    {
        return $s!==false && ($s['mode']&0170000)===0100000 && $s['uid']===$uid
            && in_array($s['mode']&07777,[0400,0440,0600,0640],true)
            && $s['nlink']===1 && $s['size']>0 && $s['size']<=16384;
    }
}
