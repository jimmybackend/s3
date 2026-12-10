<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use ArcadeCloud\Drive\Mail\Setup\{MailInstitutionalEntitlements, MailProviderCatalog};
use ArcadeCloud\Drive\Mail\Transport\MailEndpoint;
use RuntimeException;

final class MailSmtpAdmission
{
    public function __construct(private readonly array $config, private readonly int $owner)
    {
    }

    public function authorize(#[\SensitiveParameter] array $account, int $now, bool $allowExpiring = false): MailEndpoint
    {
        if (($this->config['schema_version'] ?? null) !== 1 || ($this->config['enabled'] ?? null) !== true
            || ($this->config['submission_enabled'] ?? null) !== true || ($account['owner_id'] ?? null) !== $this->owner
            || ($account['status'] ?? null) !== 'ready' || $now < 1 || $now > PHP_INT_MAX - 120) {
            throw new RuntimeException('SMTP submission is unavailable.');
        }
        $provider = $account['provider'];
        $flag = match ($provider) {
            'gmail'=>'google_oauth',
            'microsoft'=>'microsoft_oauth',
            'custom','institutional'=>$provider,
            default=>throw new RuntimeException('Invalid SMTP provider.'),
        };
        if (($this->config['providers'][$flag] ?? null) !== true) throw new RuntimeException('SMTP provider is unavailable.');
        $sender = MailMimeComposer::address($account['email']);
        if ($provider === 'custom') {
            if (!is_string($account['login_identity']) || MailMimeComposer::address($account['login_identity']) !== $sender
                || $account['purpose'] !== 'smtp_password' || !is_string($account['envelope']) || $account['generation'] !== null
                || !is_string($account['host']) || !is_int($account['port']) || !is_string($account['security'])) {
                throw new RuntimeException('SMTP account does not authorise the sender.');
            }
            return new MailEndpoint($account['host'], $account['port'], 'smtp', $account['security']);
        }
        foreach (['host','port','security','login_identity'] as $field) {
            if ($account[$field] !== null) throw new RuntimeException('Unexpected SMTP endpoint override.');
        }
        if ($provider === 'institutional') {
            $profile = $this->config['institutional_submission'] ?? [];
            if ($account['purpose'] !== null || $account['generation'] !== null
                || !in_array($sender, MailInstitutionalEntitlements::forSubmission($this->config, $this->owner), true)
                || ($profile['provider'] ?? null) !== 'ses' || ($profile['port'] ?? null) !== 587
                || ($profile['starttls_required'] ?? null) !== true || !is_string($profile['host'] ?? null)
                || !preg_match('/\Aemail-smtp\.[a-z]{2}(?:-[a-z]+)+-[0-9]+\.amazonaws\.com\z/D', $profile['host'])) {
                throw new RuntimeException('Institutional SMTP is unavailable.');
            }
            return new MailEndpoint($profile['host'], 587, 'smtp', 'starttls');
        }
        $required = $provider === 'gmail' ? 'https://mail.google.com/' : 'https://outlook.office.com/SMTP.Send';
        if ($account['purpose'] !== 'oauth_access' || !is_string($account['envelope'])
            || !is_int($account['generation']) || $account['generation'] < 1
            || !is_int($account['expires_at']) || $account['expires_at'] < 1 || (!$allowExpiring && $account['expires_at'] <= $now + 120)
            || !is_string($account['granted_scope']) || !in_array($required, explode(' ', $account['granted_scope']), true)) {
            throw new RuntimeException('SMTP OAuth authorization unavailable.');
        }
        return (new MailProviderCatalog())->profile($provider)['smtp'];
    }
}
