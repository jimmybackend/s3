<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Application;

use RuntimeException;

final class TextBlockDecoder
{
    private const ENCODINGS = [
        'utf-8' => 'UTF-8',
        'windows-1252' => 'Windows-1252',
        'iso-8859-1' => 'ISO-8859-1',
        'utf-16le' => 'UTF-16LE',
        'utf-16be' => 'UTF-16BE',
        'utf-32le' => 'UTF-32LE',
        'utf-32be' => 'UTF-32BE',
    ];

    private const UTF8_SEQUENCE = '(?:[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE-\xEF][\x80-\xBF]{2}'
        . '|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})';

    public static function resolve(string $requested, ?string $contentType, string $prefix): string
    {
        if ($requested !== '' && $requested !== 'auto') {
            return self::ENCODINGS[strtolower($requested)]
                ?? throw new RuntimeException('La codificación solicitada no está disponible.', 400);
        }
        foreach ([
            "\xFF\xFE\x00\x00" => 'UTF-32LE',
            "\x00\x00\xFE\xFF" => 'UTF-32BE',
            "\xEF\xBB\xBF" => 'UTF-8',
            "\xFF\xFE" => 'UTF-16LE',
            "\xFE\xFF" => 'UTF-16BE',
        ] as $bom => $encoding) {
            if (str_starts_with($prefix, $bom)) return $encoding;
        }
        preg_match('/;\s*charset\s*=\s*["\']?([\w-]+)/i', (string)$contentType, $match);
        return self::ENCODINGS[strtolower($match[1] ?? '')] ?? 'UTF-8';
    }

    public static function slice(string $bytes, int $from, int $to, string $encoding): array
    {
        $from = self::boundary($bytes, $from, $encoding);
        $to = self::boundary($bytes, $to, $encoding);
        $page = substr($bytes, $from, $to - $from);
        if ($encoding !== 'UTF-8') {
            if ($encoding === 'Windows-1252') {
                // Keep the five undefined code positions visible instead of substituting them.
                $page = preg_replace_callback('/[\x81\x8D\x8F\x90\x9D]/', self::escapeByte(...), $page);
            }
            return [mb_convert_encoding($page, 'UTF-8', $encoding), $from, true, $to];
        }
        if (preg_match('//u', $page) === 1) return [$page, $from, false, $to];

        // Leave intact UTF-8 sequences as text and expose each unmatched byte.
        $visible = preg_replace_callback('~' . self::UTF8_SEQUENCE . '(*SKIP)(*F)|[\x80-\xFF]~', self::escapeByte(...), $page);
        if ($visible === null) throw new RuntimeException('No se pudo interpretar el bloque de texto.');
        return [$visible, $from, true, $to];
    }

    private static function escapeByte(array $match): string
    {
        return sprintf('\\x%02X', ord($match[0]));
    }

    private static function boundary(string $bytes, int $offset, string $encoding): int
    {
        if ($offset === 0 || !isset($bytes[$offset])) return $offset;

        $width = str_starts_with($encoding, 'UTF-16') ? 2 : (str_starts_with($encoding, 'UTF-32') ? 4 : 1);
        if ($width > 1) {
            $littleEndian = str_ends_with($encoding, 'LE');
            $zeros = str_repeat("\0", $width - 1);
            $cr = $littleEndian ? "\r" . $zeros : $zeros . "\r";
            $lf = $littleEndian ? "\n" . $zeros : $zeros . "\n";
            if (substr($bytes, $offset - $width, $width * 2) === $cr . $lf) return $offset + $width;
            if ($width === 2 && isset($bytes[$offset + 1])) {
                $highByte = $littleEndian ? 1 : 0;
                $previous = ord($bytes[$offset - 2 + $highByte]);
                $next = ord($bytes[$offset + $highByte]);
                if ($previous >= 0xD8 && $previous <= 0xDB && $next >= 0xDC && $next <= 0xDF) return $offset + 2;
            }
            return $offset;
        }

        if ($bytes[$offset - 1] === "\r" && $bytes[$offset] === "\n") return $offset + 1;
        if ($encoding === 'UTF-8' && (ord($bytes[$offset]) & 0xC0) === 0x80) {
            $start = max(0, $offset - 3);
            for ($i = $offset - 1; $i >= $start; $i--) {
                if ((ord($bytes[$i]) & 0xC0) === 0x80) continue;
                if (preg_match('~^' . self::UTF8_SEQUENCE . '~', substr($bytes, $i, 4), $match) === 1) {
                    return max($offset, $i + strlen($match[0]));
                }
                break;
            }
        }
        return $offset;
    }
}
