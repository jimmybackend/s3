<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use InvalidArgumentException;
use RuntimeException;

/** Builds SASL initial responses; no credentials are retained on the object. */
final class MailSasl
{
    public function initialResponse(string $mechanism, string $identity, #[\SensitiveParameter] string $secret): string
    {
        if ($identity === '' || strlen($identity) > 320 || preg_match('/[\x00-\x20\x7f]/', $identity)
            || $secret === '' || strlen($secret) > 16384 || preg_match('/[\x00-\x1f\x7f]/', $secret)) {
            throw new InvalidArgumentException('Invalid mail authentication input.');
        }
        return match ($mechanism) {
            'PLAIN' => base64_encode("\0" . $identity . "\0" . $secret),
            'XOAUTH2' => base64_encode('user=' . $identity . "\x01auth=Bearer " . $secret . "\x01\x01"),
            default => throw new InvalidArgumentException('Unsupported authentication mechanism.'),
        };
    }

    /** Select only the account-authorized mechanism, never downgrade OAuth to password. */
    public function select(string $mode, array $advertised): string
    {
        $required = match ($mode) {
            'password' => 'PLAIN',
            'oauth2' => 'XOAUTH2',
            default => throw new InvalidArgumentException('Unsupported account authentication mode.'),
        };
        foreach ($advertised as $mechanism) {
            if (is_string($mechanism) && strtoupper($mechanism) === $required) return $required;
        }
        throw new RuntimeException('Required authentication mechanism unavailable.');
    }
}
