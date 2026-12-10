<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use InvalidArgumentException;

/** Transport endpoint description, not authorization to connect. */
final class MailEndpoint
{
    public function __construct(
        public readonly string $host,
        public readonly int $port,
        public readonly string $protocol,
        public readonly string $security,
        public readonly int $timeout = 10
    ) {
        if (strlen($host) > 253 || !preg_match('/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+\z/iD', $host)
            || filter_var($host, FILTER_VALIDATE_IP)) {
            throw new InvalidArgumentException('Expected DNS hostname.');
        }
        foreach (explode('.', $host) as $label) {
            if (strlen($label) > 63) throw new InvalidArgumentException('Invalid DNS label.');
        }
        if (!in_array([$protocol, $security, $port], [
            ['imap','implicit_tls',993], ['imap','starttls',143],
            ['smtp','implicit_tls',465], ['smtp','starttls',587],
        ], true)) {
            throw new InvalidArgumentException('Unsupported secure mail endpoint.');
        }
        if ($timeout < 1 || $timeout > 30) throw new InvalidArgumentException('Invalid timeout.');
    }

    public function tlsOptions(): array
    {
        return ['ssl' => [
            'verify_peer' => true, 'verify_peer_name' => true,
            'allow_self_signed' => false, 'peer_name' => $this->host,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
        ]];
    }
}
