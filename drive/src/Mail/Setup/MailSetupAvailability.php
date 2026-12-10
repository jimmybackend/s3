<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Setup;

use InvalidArgumentException;
use RuntimeException;

/** Fail closed; an enabled provider still requires account authorization and deployment gates. */
final class MailSetupAvailability
{
    public function __construct(private readonly array $config) {}

    public function available(string $provider): bool
    {
        $flag=match ($provider) {
            'institutional'=>null,'custom'=>'custom','gmail'=>'google_oauth','microsoft'=>'microsoft_oauth',
            default=>throw new InvalidArgumentException('Unknown mail provider.'),
        };
        if (($this->config['schema_version']??null)!==1 || ($this->config['enabled']??null)!==true) return false;
        // Institutional adoption and entitlement are independent of this global switch.
        if ($flag===null) return true;
        return ($this->config['providers'][$flag]??null)===true;
    }

    public function requireAvailable(string $provider): void
    {
        if (!$this->available($provider)) throw new RuntimeException('Mail provider disabled.');
    }
}
