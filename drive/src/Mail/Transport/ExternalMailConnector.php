<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Resolve then dial a numeric address, retaining the original DNS TLS identity.
 * No authentication or protocol commands are implemented here.
 */
final class ExternalMailConnector
{
    public function __construct(private ExternalMailAddressPolicy $policy) {}

    public function connectImplicitTls(MailEndpoint $endpoint): mixed
    {
        if ($endpoint->security !== 'implicit_tls') {
            throw new RuntimeException('STARTTLS requires a protocol-aware adapter.');
        }
        $records = @dns_get_record($endpoint->host . '.', DNS_A | DNS_AAAA);
        if (!is_array($records)) throw new RuntimeException('Mail DNS lookup failed.');
        $addresses = [];
        foreach ($records as $record) {
            if (($record['type'] ?? '') === 'A') $addresses[] = $record['ip'] ?? null;
            if (($record['type'] ?? '') === 'AAAA') $addresses[] = $record['ipv6'] ?? null;
        }
        $approved = $this->policy->approve($endpoint, $addresses);
        // One dial only: no implicit fallback to a fresh DNS resolution.
        $address = $approved[0];
        $target = str_contains($address, ':') ? '[' . $address . ']' : $address;
        $context = stream_context_create($endpoint->tlsOptions());
        $socket = @stream_socket_client(
            'tls://' . $target . ':' . $endpoint->port,
            $errno, $error, $endpoint->timeout, STREAM_CLIENT_CONNECT, $context
        );
        if (!is_resource($socket)) throw new RuntimeException('Secure mail connection failed.');
        if (!stream_set_timeout($socket, $endpoint->timeout)) {
            fclose($socket);
            throw new RuntimeException('Could not configure mail read timeout.');
        }
        return $socket;
    }
}
