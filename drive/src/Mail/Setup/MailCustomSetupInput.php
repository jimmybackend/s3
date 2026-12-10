<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use RuntimeException;

/** Strict JSON input contract; only the authenticated server supplies owner and keys. */
final class MailCustomSetupInput
{
    public static function parse(#[\SensitiveParameter] array $data):array
    {
        $fields=['email','imap_host','imap_port','imap_security','imap_login','imap_password','smtp_host','smtp_port','smtp_security','smtp_login','smtp_password'];
        if (count($data)!==count($fields) || array_diff($fields,array_keys($data))) throw new RuntimeException('Invalid setup fields.');
        foreach ($fields as $field) {
            $value=$data[$field];
            if (str_ends_with($field,'_port')) {
                if (!is_int($value)) throw new RuntimeException('Invalid port.');
                continue;
            }
            $max=str_ends_with($field,'_password')?16384:254;
            if (!is_string($value) || $value==='' || strlen($value)>$max || preg_match('/[\x00-\x1f\x7f]/',$value)) throw new RuntimeException('Invalid setup value.');
        }
        if (!filter_var($data['email'],FILTER_VALIDATE_EMAIL) || preg_match('/[^\x21-\x7e]/',$data['email'])) throw new RuntimeException('Invalid email.');
        foreach (['imap_login','smtp_login'] as $field) if (preg_match('/[^\x21-\x7e]/',$data[$field])) throw new RuntimeException('Invalid login.');
        return [
            'email'=>$data['email'],
            'imap'=>new MailEndpoint($data['imap_host'],$data['imap_port'],'imap',$data['imap_security']),
            'smtp'=>new MailEndpoint($data['smtp_host'],$data['smtp_port'],'smtp',$data['smtp_security']),
            'imap_login'=>$data['imap_login'],'smtp_login'=>$data['smtp_login'],
            'imap_password'=>$data['imap_password'],'smtp_password'=>$data['smtp_password']
        ];
    }
}
