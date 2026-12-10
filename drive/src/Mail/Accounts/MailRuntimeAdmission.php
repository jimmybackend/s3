<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Accounts;

use ArcadeCloud\Drive\Mail\Setup\MailInstitutionalEntitlements;
use RuntimeException;

/** Internal admission policy; not an authentication source or a transport.
 * Account and OAuth metadata must originate from owner-scoped persistence.
 * Configuration must originate from the trusted operator file, never HTTP input.
 */
final class MailRuntimeAdmission
{
    public function __construct(private readonly array $config, private readonly int $ownerId)
    {
        if ($ownerId<1 || $ownerId>2147483647) throw new RuntimeException('Invalid mail owner.');
    }

    public function requireImap(array $account, ?array $oauth, int $now): void
    {
        $this->requireAccount($account, $now);
        $provider = $account['provider'];
        if (in_array($provider, ['gmail', 'microsoft'], true)) {
            $this->requireOAuthScope($oauth, $provider);
            if ($oauth['expires_at'] <= $now + 120) throw new RuntimeException('OAuth reauthorization or refresh required.');
        } elseif ($oauth !== null) {
            throw new RuntimeException('Unexpected OAuth metadata.');
        }
    }

    public function requireOAuthRefresh(array $account, int $now): void
    {
        $this->requireAccount($account, $now);
        $provider = $account['provider'];
        if (!in_array($provider, ['gmail', 'microsoft'], true)) throw new RuntimeException('OAuth provider unavailable.');
        $this->requireOAuthScope($account, $provider);
    }

    private function requireAccount(array $account, int $now): void
    {
        if (($this->config['schema_version']??null)!==1
            || ($this->config['enabled']??null)!==true
            || ($this->config['runtime_enabled']??null)!==true
            || ($account['owner_id']??null)!==$this->ownerId
            || !is_int($account['id']??null) || $account['id']<1
            || !is_int($account['config_revision']??null) || $account['config_revision']<1
            || ($account['status']??null)!=='ready'
            || !is_string($account['email']??null) || !filter_var($account['email'],FILTER_VALIDATE_EMAIL)
            || $now<1 || $now>PHP_INT_MAX-120) throw new RuntimeException('Mail runtime unavailable.');
        $provider=$account['provider']??null;
        $flag=match($provider) {
            'institutional'=>'institutional',
            'custom'=>'custom',
            'gmail'=>'google_oauth',
            'microsoft'=>'microsoft_oauth',
            default=>throw new RuntimeException('Mail provider unavailable.'),
        };
        if (($this->config['providers'][$flag]??null)!==true) throw new RuntimeException('Mail provider unavailable.');
        if ($provider==='institutional') {
            if (!in_array($account['email'],MailInstitutionalEntitlements::forRuntime($this->config,$this->ownerId),true))
                throw new RuntimeException('Institutional entitlement unavailable.');
        }
    }

    private function requireOAuthScope(?array $oauth, string $provider): void
    {
        if (!is_int($oauth['generation'] ?? null) || $oauth['generation'] < 1
            || !is_int($oauth['expires_at'] ?? null) || $oauth['expires_at'] < 1
            || !is_string($oauth['granted_scope'] ?? null) || strlen($oauth['granted_scope']) > 4096) {
            throw new RuntimeException('OAuth metadata unavailable.');
        }
        $required = $provider === 'gmail' ? 'https://mail.google.com/' : 'https://outlook.office.com/IMAP.AccessAsUser.All';
        if (!in_array($required, explode(' ', $oauth['granted_scope']), true)) {
            throw new RuntimeException('OAuth IMAP scope unavailable.');
        }
    }
}
