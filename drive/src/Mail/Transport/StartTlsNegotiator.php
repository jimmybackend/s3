<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Minimal unauthenticated STARTTLS negotiation; owns the stream on failure. */
final class StartTlsNegotiator
{
    public function upgrade(mixed $socket, MailEndpoint $endpoint): void
    {
        if (!is_resource($socket)) throw new RuntimeException('Invalid mail connection.');
        try {
            if ($endpoint->security !== 'starttls') throw new RuntimeException('STARTTLS endpoint required.');
            $deadline = hrtime(true) + $endpoint->timeout * 1000000000;
            if ($endpoint->protocol === 'smtp') {
                $this->smtpReply($socket, 220, $deadline);
                $this->write($socket, "EHLO localhost\r\n", $deadline);
                $caps = $this->smtpReply($socket, 250, $deadline);
                if (!preg_match('/(?:^|\n)250[- ]STARTTLS(?:[ \t]*)(?:\r?\n|$)/i', $caps)) {
                    throw new RuntimeException('SMTP STARTTLS not advertised.');
                }
                $this->write($socket, "STARTTLS\r\n", $deadline);
                $this->smtpReply($socket, 220, $deadline);
            } elseif ($endpoint->protocol === 'imap') {
                if (!preg_match('/^\* OK(?: |\r\n)/i', $this->line($socket, $deadline))) {
                    throw new RuntimeException('Unexpected IMAP greeting.');
                }
                $this->write($socket, "A0001 STARTTLS\r\n", $deadline);
                // Do not permit literals or unsolicited response bodies before TLS.
                if (!preg_match('/^A0001 OK(?: |\r\n)/i', $this->line($socket, $deadline))) {
                    throw new RuntimeException('IMAP STARTTLS refused.');
                }
            } else {
                throw new RuntimeException('Unsupported protocol.');
            }
            $this->timeout($socket, $deadline);
            if (!stream_context_set_option($socket, $endpoint->tlsOptions())
                || @stream_socket_enable_crypto($socket, true,
                    STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT) !== true) {
                throw new RuntimeException('Mail STARTTLS verification failed.');
            }
            if ($endpoint->protocol === 'smtp') {
                $this->write($socket, "EHLO localhost\r\n", $deadline);
                $this->smtpReply($socket, 250, $deadline);
            }
            stream_set_timeout($socket, $endpoint->timeout);
        } catch (\Throwable $e) {
            fclose($socket);
            throw $e;
        }
    }

    private function timeout(mixed $socket, int $deadline): void
    {
        $remaining = $deadline - hrtime(true);
        if ($remaining <= 0) throw new RuntimeException('Mail negotiation deadline exceeded.');
        $seconds = intdiv($remaining, 1000000000);
        $micros = max(1, intdiv($remaining % 1000000000, 1000));
        if (!stream_set_timeout($socket, $seconds, $micros)) throw new RuntimeException('Mail timeout unavailable.');
    }

    private function line(mixed $socket, int $deadline): string
    {
        // Read one byte at a time to avoid buffering bytes beyond the TLS boundary.
        $line = '';
        while (strlen($line) < 4096) {
            $this->timeout($socket, $deadline);
            $byte = fread($socket, 1);
            if ($byte === false || $byte === '') throw new RuntimeException('Incomplete mail reply.');
            $line .= $byte;
            if ($byte === "\n") {
                if (!str_ends_with($line, "\r\n")) throw new RuntimeException('Invalid mail line ending.');
                return $line;
            }
        }
        throw new RuntimeException('Mail reply exceeds line limit.');
    }

    private function write(mixed $socket, string $data, int $deadline): void
    {
        while ($data !== '') {
            $this->timeout($socket, $deadline);
            $n = fwrite($socket, $data);
            if ($n === false || $n === 0) throw new RuntimeException('Mail negotiation write failed.');
            $data = substr($data, $n);
        }
    }

    private function smtpReply(mixed $socket, int $expected, int $deadline): string
    {
        $reply = '';
        for ($i = 0; $i < 32; $i++) {
            $line = $this->line($socket, $deadline);
            if (!preg_match('/^([0-9]{3})([- ])/', $line, $m) || (int)$m[1] !== $expected) {
                throw new RuntimeException('Unexpected SMTP negotiation reply.');
            }
            $reply .= $line;
            if ($m[2] === ' ') return $reply;
        }
        throw new RuntimeException('SMTP reply exceeds line count limit.');
    }
}
