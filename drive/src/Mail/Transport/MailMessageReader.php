<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Builds an inert preview from a bounded, spooled message. */
final class MailMessageReader
{
    public const RAW_LIMIT = 26214400;
    private const BODY_LIMIT = 524288;
    public function __construct(private readonly MimeDecoder $decoder)
    {
    }

    public function preview(mixed $source): array
    {
        $message = $this->decoder->inspect($source, self::RAW_LIMIT, 256);
        $result = ['text'=>null, 'html'=>null, 'attachments'=>[]];
        foreach ($this->visibleParts($message['parts']) as $part) {
            $id = $part['id'];
            $type = strtolower($part['content_type']);
            if ($this->isAttachment($part)) {
                $result['attachments'][] = $this->attachmentMetadata($part);
                continue;
            }
            $format = match ($type) {
                'text/plain'=>'text',
                'text/html'=>'html',
                default=>null,
            };
            if ($format === null || $result[$format] !== null || $part['encoded_bytes'] > self::BODY_LIMIT * 2) continue;
            $body = $this->readPart($source, $id, $part['charset']);
            $result[$format] = $format === 'html' ? MailHtmlSanitizer::sanitize($body, true) : $body;
        }

        $result['headers'] = [];
        foreach (['from','to','cc','subject','date'] as $name) {
            $value = $message['headers'][$name] ?? '';
            $result['headers'][$name] = is_string($value) ? $this->headerText($value) : '';
        }
        $headers = $message['headers'];
        $result['reply'] = [
            'from'=>$this->addresses($headers['reply-to'] ?? $headers['from'] ?? ''),
            'to'=>$this->addresses($headers['to'] ?? ''),
            'cc'=>$this->addresses($headers['cc'] ?? ''),
            'message_id'=>$this->messageIds($headers['message-id'] ?? '')[0] ?? null,
            'references'=>$this->messageIds($headers['references'] ?? ''),
        ];
        return $result;
    }

    public function attachmentPage(mixed $source, int $offset): array
    {
        if ($offset < 0 || $offset > 256) throw new RuntimeException('Invalid attachment cursor.');
        $parts = [];
        foreach ($this->attachmentParts($source) as $part) {
            $parts[] = $part;
        }
        if ($offset > count($parts)) throw new RuntimeException('Attachment cursor no longer matches the message.');
        return ['parts'=>array_slice($parts, $offset, 3), 'total'=>count($parts)];
    }

    public function extractAttachment(mixed $source, string $partId, mixed $destination): array
    {
        foreach ($this->attachmentParts($source) as $part) {
            if ($part['part_id'] !== $partId) continue;
            if (!rewind($source)) throw new RuntimeException('MIME attachment source unavailable.');
            $this->decoder->extract($source, $partId, $destination, self::RAW_LIMIT);
            $length = ftell($destination);
            if ($length === false || !rewind($destination)) throw new RuntimeException('MIME attachment unavailable.');
            return $part + ['length'=>$length];
        }
        throw new RuntimeException('MIME attachment unavailable.');
    }

    private function attachmentParts(mixed $source): iterable
    {
        $message = $this->decoder->inspect($source, self::RAW_LIMIT, 256);
        foreach ($this->visibleParts($message['parts']) as $part) {
            if ($this->isAttachment($part) && !str_starts_with(strtolower($part['content_type']), 'multipart/')) {
                yield $this->attachmentMetadata($part);
            }
        }
    }

    private function visibleParts(array $parts): iterable
    {
        $blocked = [];
        foreach ($parts as $part) {
            $id = $part['id'];
            $parent = str_contains($id, '.') ? substr($id, 0, strrpos($id, '.')) : null;
            if ($parent !== null && isset($blocked[$parent])) {
                $blocked[$id] = true;
                continue;
            }
            if ($this->isAttachment($part)) $blocked[$id] = true;
            yield $part;
        }
    }

    private function isAttachment(array $part): bool
    {
        return strtolower($part['disposition'] ?? '') === 'attachment'
            || !empty($part['filename']) || strtolower($part['content_type']) === 'message/rfc822';
    }

    private function attachmentMetadata(array $part): array
    {
        $type = strtolower($part['content_type']);
        return [
            'part_id'=>$part['id'],
            'filename'=>$this->headerText($part['filename'] ?? '') ?: 'Adjunto '.$part['id'],
            'content_type'=>preg_match('~\A[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+\z~D', $type) ? $type : 'application/octet-stream',
            'encoded_bytes'=>$part['encoded_bytes'],
        ];
    }

    private function readPart(mixed $source, string $partId, ?string $charset): string
    {
        $destination = fopen('php://memory', 'w+b');
        if ($destination === false) throw new RuntimeException('MIME preview buffer unavailable.');
        try {
            if (!rewind($source)) throw new RuntimeException('MIME preview source unavailable.');
            $this->decoder->extract($source, $partId, $destination, self::BODY_LIMIT);
            rewind($destination);
            $body = stream_get_contents($destination);
            if ($body === false) throw new RuntimeException('MIME preview unavailable.');
        } finally {
            fclose($destination);
        }
        $encoding = $charset ?: 'UTF-8';
        try {
            $converted = mb_convert_encoding($body, 'UTF-8', $encoding);
        } catch (\ValueError) {
            $converted = mb_scrub($body, 'UTF-8');
        }
        return mb_strcut($converted, 0, self::BODY_LIMIT, 'UTF-8');
    }

    private function addresses(mixed $header): array
    {
        if (!is_string($header) || strlen($header) > 4096) return [];
        $addresses = [];
        foreach (mailparse_rfc822_parse_addresses($header) as $entry) {
            $address = $entry['address'] ?? null;
            if (($entry['is_group'] ?? false) || !is_string($address) || strlen($address) > 254
                || preg_match('/[^\x21-\x7e]|[<>]/', $address) || !filter_var($address, FILTER_VALIDATE_EMAIL)) continue;
            $at = strrpos($address, '@');
            $addresses[] = substr($address, 0, $at + 1).strtolower(substr($address, $at + 1));
        }
        return array_slice(array_values(array_unique($addresses)), 0, 30);
    }

    private function messageIds(mixed $header): array
    {
        if (!is_string($header) || strlen($header) > 4096) return [];
        preg_match_all('/<[^<>\s@]+@[^<>\s@]+>/', $header, $matches);
        return array_slice(array_values(array_filter(array_unique($matches[0]), static fn(string $id): bool =>
            strlen($id) <= 254 && !preg_match('/[^\x21-\x7e]/', $id))), -19);
    }

    private function headerText(string $value): string
    {
        $value = substr($value, 0, 4096);
        $decoded = function_exists('iconv_mime_decode') ? @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') : false;
        return trim(preg_replace('/[\x00-\x1f\x7f]/', ' ', mb_scrub($decoded === false ? $value : $decoded, 'UTF-8')));
    }
}
