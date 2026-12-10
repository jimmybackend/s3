<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Fixed operator-owned profile. Never select this from an untrusted hostname or port. */
final class InstitutionalImapConnector
{
    public const ADDRESS = '127.0.0.1';
    public const PEER = 'mail.mailit.click';
    public const PORT = 993;

    public function endpoint(): MailEndpoint
    {
        return new MailEndpoint(self::PEER, self::PORT, 'imap', 'implicit_tls', 10);
    }

    /** Call only after server-side authorization of an institutional account. */
    public function connect(): mixed
    {
        $endpoint = $this->endpoint();
        $socket = @stream_socket_client(
            'tls://' . self::ADDRESS . ':' . self::PORT,
            $errno, $error, $endpoint->timeout, STREAM_CLIENT_CONNECT,
            stream_context_create($endpoint->tlsOptions())
        );
        if (!is_resource($socket)) throw new RuntimeException('Institutional IMAPS connection failed.');
        if (!stream_set_timeout($socket, $endpoint->timeout)) {
            fclose($socket);
            throw new RuntimeException('Could not configure institutional IMAPS timeout.');
        }
        return $socket;
    }
}
