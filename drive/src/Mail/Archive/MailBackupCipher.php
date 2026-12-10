<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Archive;

use RuntimeException;

/** Authenticated streaming backup for one RFC message. No mailbox credentials in the payload. */
final class MailBackupCipher
{
    private const MAGIC = "ACMAIL\x01";
    private const CHUNK = 65536;
    private const MAX_BYTES = 26214400;

    public function encodedSize(int $bytes): int
    {
        if ($bytes < 0 || $bytes > self::MAX_BYTES) throw new RuntimeException('Backup source exceeds bounds.');
        $frames = intdiv($bytes + self::CHUNK - 1, self::CHUNK) + 1;
        return strlen(self::MAGIC) + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES + $bytes
            + $frames * (4 + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES);
    }

    public function encrypt(mixed $source, mixed $destination, string $identity, #[\SensitiveParameter] string $key): int
    {
        $this->validate($source, $destination, $identity, $key);
        [$state,$header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $bytes = 0;
        try {
            $this->write($destination, self::MAGIC.$header);
            while (!feof($source)) {
                $chunk = fread($source, self::CHUNK);
                if ($chunk === false || ($chunk === '' && !feof($source))) throw new RuntimeException('Backup source read failed.');
                if ($chunk === '') break;
                $bytes += strlen($chunk);
                if ($bytes > self::MAX_BYTES) throw new RuntimeException('Backup source exceeds bounds.');
                $this->writeFrame($destination,
                    sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, $identity));
            }
            $this->writeFrame($destination, sodium_crypto_secretstream_xchacha20poly1305_push(
                $state, '', $identity, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
            ));
            return $bytes;
        } finally {
            sodium_memzero($state);
        }
    }

    public function restore(mixed $source, mixed $destination, string $identity, #[\SensitiveParameter] string $key): int
    {
        $this->validate($source, $destination, $identity, $key);
        $magic = $this->read($source, strlen(self::MAGIC));
        if (!hash_equals(self::MAGIC, $magic)) throw new RuntimeException('Unknown mail backup format.');
        $header = $this->read($source, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
        $stage = tmpfile();
        if ($stage === false) {
            sodium_memzero($state);
            throw new RuntimeException('Backup restore spool unavailable.');
        }
        $bytes = 0;
        try {
            $overhead = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
            while (true) {
                $length = unpack('Nframe', $this->read($source, 4))['frame'];
                if ($length < $overhead || $length > self::CHUNK + $overhead) throw new RuntimeException('Invalid backup frame length.');
                $frame = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $this->read($source, $length), $identity);
                if ($frame === false) throw new RuntimeException('Backup authentication failed.');
                [$plain,$tag] = $frame;
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    if ($plain !== '' || fread($source, 1) !== '' || !feof($source)) {
                        throw new RuntimeException('Invalid final backup frame.');
                    }
                    break;
                }
                if ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE || $plain === '') {
                    throw new RuntimeException('Invalid backup frame.');
                }
                $bytes += strlen($plain);
                if ($bytes > self::MAX_BYTES) throw new RuntimeException('Restored message exceeds bounds.');
                $this->write($stage, $plain);
                sodium_memzero($plain);
            }
            rewind($stage);
            if (stream_copy_to_stream($stage, $destination) !== $bytes) throw new RuntimeException('Backup restore output failed.');
            return $bytes;
        } finally {
            fclose($stage);
            sodium_memzero($state);
        }
    }

    private function validate(mixed $source, mixed $destination, string $identity, #[\SensitiveParameter] string $key): void
    {
        if (!extension_loaded('sodium') || !is_resource($source) || !is_resource($destination) || $source === $destination
            || get_resource_type($source) !== 'stream' || get_resource_type($destination) !== 'stream'
            || strlen($identity) !== 32 || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new RuntimeException('Invalid mail backup context.');
        }
    }

    private function writeFrame(mixed $stream, string $frame): void
    {
        $this->write($stream, pack('N', strlen($frame)).$frame);
    }

    private function read(mixed $stream, int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($stream, $length - strlen($data));
            if ($chunk === false || $chunk === '') throw new RuntimeException('Incomplete mail backup.');
            $data .= $chunk;
        }
        return $data;
    }

    private function write(mixed $stream, #[\SensitiveParameter] string $data): void
    {
        while ($data !== '') {
            $written = fwrite($stream, $data);
            if ($written === false || $written === 0) throw new RuntimeException('Mail backup write failed.');
            $data = substr($data, $written);
        }
    }
}
