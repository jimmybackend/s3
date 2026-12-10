<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Fail-closed external DNS policy. All returned addresses must be globally reachable. */
final class ExternalMailAddressPolicy
{
    public function approve(MailEndpoint $endpoint, array $addresses): array
    {
        if ($addresses === [] || count($addresses) > 32) {
            throw new RuntimeException('Invalid mail DNS response.');
        }
        $approved = [];
        foreach ($addresses as $address) {
            if (!is_string($address) || !self::isPublic($address)) {
                throw new RuntimeException('Mail endpoint resolves to a prohibited address.');
            }
            $normalized = inet_ntop(inet_pton($address));
            $approved[$normalized] = $normalized;
        }
        return array_values($approved);
    }

    public static function isPublic(string $address): bool
    {
        if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return false;
        }
        $packed = inet_pton($address);
        if ($packed === false) return false;
        if (strlen($packed) === 4) {
            // Exclude multicast, reserved and other non-unicast ranges explicitly.
            $first = ord($packed[0]);
            return $first > 0 && $first < 224;
        }
        // Only IPv6 global-unicast space; exclude transition and special ranges.
        if ((ord($packed[0]) & 0xe0) !== 0x20) return false;
        $hex = bin2hex($packed);
        foreach (['2001', '2002', '3fff'] as $prefix) {
            // Conservative exclusion, including Teredo, benchmarking and documentation.
            if (str_starts_with($hex, $prefix)) return false;
        }
        return true;
    }
}
