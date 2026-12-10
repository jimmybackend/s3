<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Bounded blocking protocol I/O. One absolute deadline per command. */
final class MailWire
{
    public function __construct(private mixed $socket, private int $timeout = 10)
    {
        if (!is_resource($socket) || get_resource_type($socket) !== 'stream' || $timeout < 1 || $timeout > 30) {
            throw new RuntimeException('Invalid mail stream.');
        }
    }

    public function deadline(): int { return hrtime(true) + $this->timeout * 1000000000; }

    private function prepare(int $deadline): void
    {
        $left = $deadline - hrtime(true);
        if ($left <= 0 || !is_resource($this->socket)) throw new RuntimeException('Mail deadline exceeded or stream closed.');
        if (!stream_set_timeout($this->socket, intdiv($left,1000000000), max(1,intdiv($left%1000000000,1000)))) {
            throw new RuntimeException('Mail stream timeout unavailable.');
        }
    }

    public function line(int $deadline, int $limit = 8192): string
    {
        if ($limit < 2 || $limit > 65536) throw new RuntimeException('Invalid line limit.');
        $this->prepare($deadline);
        $line = fgets($this->socket, $limit + 1);
        if ($line === false || !str_ends_with($line, "\r\n") || strlen($line) > $limit || hrtime(true) > $deadline) {
            throw new RuntimeException('Incomplete or oversized mail response.');
        }
        return substr($line,0,-2);
    }

    public function write(#[\SensitiveParameter] string $data, int $deadline): void
    {
        while ($data !== '') {
            $this->prepare($deadline);
            $n = fwrite($this->socket, $data);
            if ($n === false || $n === 0) throw new RuntimeException('Mail write failed.');
            $data = substr($data,$n);
        }
    }

    public function literal(int $length, mixed $destination, int $deadline): void
    {
        if ($length < 0 || !is_resource($destination)) throw new RuntimeException('Invalid literal destination.');
        while ($length > 0) {
            $this->prepare($deadline);
            $data = fread($this->socket,min($length,16384));
            if ($data === false || $data === '') throw new RuntimeException('Incomplete mail literal.');
            $length -= strlen($data);
            while ($data !== '') {
                $n = fwrite($destination,$data);
                if ($n === false || $n === 0) throw new RuntimeException('Mail literal output failed.');
                $data = substr($data,$n);
            }
        }
    }

    public function close(): void { if (is_resource($this->socket)) fclose($this->socket); }
}
