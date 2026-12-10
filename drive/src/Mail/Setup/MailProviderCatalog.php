<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use ArcadeCloud\Drive\Mail\Transport\InstitutionalImapConnector;
use InvalidArgumentException;

/** Fixed candidate profiles, not connection authorization or proof of provider availability. */
final class MailProviderCatalog
{
    public function profile(string $provider,string $variant='default'): array
    {
        return match ([$provider,$variant]) {
            ['institutional','default'] => [
                'provider'=>'institutional','auth'=>'password','connector'=>'institutional',
                'imap'=>(new InstitutionalImapConnector())->endpoint(),
                'smtp'=>null,'smtp_enabled'=>false,'editable'=>false,
            ],
            ['gmail','default'] => [
                'provider'=>'gmail','auth'=>'oauth2','connector'=>'external',
                'imap'=>new MailEndpoint('imap.gmail.com',993,'imap','implicit_tls'),
                'smtp'=>new MailEndpoint('smtp.gmail.com',587,'smtp','starttls'),
                'scopes'=>['https://mail.google.com/'],'editable'=>false,
            ],
            ['microsoft','default'], ['microsoft','work'] => [
                'provider'=>'microsoft','auth'=>'oauth2','connector'=>'external',
                'imap'=>new MailEndpoint('outlook.office365.com',993,'imap','implicit_tls'),
                'smtp'=>new MailEndpoint('smtp.office365.com',587,'smtp','starttls'),
                'scopes'=>['https://outlook.office.com/IMAP.AccessAsUser.All','https://outlook.office.com/SMTP.Send','offline_access'],'editable'=>false,
            ],
            ['custom','default'] => [
                'provider'=>'custom','auth'=>'password','connector'=>'external',
                'imap'=>null,'smtp'=>null,'editable'=>true,
            ],
            default => throw new InvalidArgumentException('Unsupported mail provider profile.'),
        };
    }
}
