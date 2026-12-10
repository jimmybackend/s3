<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use RuntimeException;

/** Operator-owned assignments, not inferred from domain or user-supplied email. */
final class MailInstitutionalEntitlements
{
    public static function forOwner(array $config,int $owner):array
    {
        if (($config['desktop_setup_enabled'] ?? false) !== true) return [];
        return self::assignedToOwner($config, $owner);
    }

    public static function forRuntime(array $config, int $owner): array
    {
        if (($config['runtime_enabled'] ?? false) !== true) return [];
        return self::assignedToOwner($config, $owner);
    }

    public static function forSubmission(array $config, int $owner): array
    {
        if (($config['submission_enabled'] ?? false) !== true) return [];
        return self::assignedToOwner($config, $owner);
    }

    private static function assignedToOwner(array $config, int $owner): array
    {
        if ($owner<1 || ($config['enabled']??false)!==true || ($config['providers']['institutional']??false)!==true) return [];
        $map=$config['institutional_entitlements']??[];
        if (!is_array($map) || count($map)>1000) throw new RuntimeException('Invalid institutional assignments.');
        $seen=[];$result=[];
        foreach ($map as $id=>$addresses) {
            if (!is_int($id) || $id<1 || $id>2147483647 || !is_array($addresses) || !array_is_list($addresses) || count($addresses)>100) throw new RuntimeException('Invalid institutional assignment.');
            foreach ($addresses as $email) {
                if (!is_string($email) || strlen($email)>254 || preg_match('/[^\x21-\x7e]/',$email) || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Invalid institutional mailbox.');
                $at=strrpos($email,'@');
                $normalized=substr($email,0,$at+1).strtolower(substr($email,$at+1));
                // Conservatively disallow duplicate assignments, including case variants.
                $key=strtolower($normalized);
                if (isset($seen[$key])) throw new RuntimeException('Duplicate institutional assignment.');
                $seen[$key]=true;
                if ($id===$owner) $result[]=$normalized;
            }
        }
        return $result;
    }
}
