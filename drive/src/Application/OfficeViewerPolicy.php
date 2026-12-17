<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Application;

final class OfficeViewerPolicy
{
    public const RELEASE = 'shrimp-0.5.0_pdfium-2.15.1';

    public static function formats(): array
    {
        static $formats;
        return $formats ??= json_decode(
            (string)file_get_contents(dirname(__DIR__, 2) . '/office-viewer/formats.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
    }

    public static function available(): bool
    {
        $path = dirname(__DIR__, 2) . '/office-viewer/dist/' . self::RELEASE;
        static $available;
        return $available ??= is_file($path . '/release.txt');
    }

    public static function allows(string $name): bool
    {
        return array_key_exists(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::formats());
    }

    public static function limits(): array
    {
        return [
            'bytes' => self::limit('MAX_BYTES', 16 * 1024 * 1024, 32 * 1024 * 1024, 1024),
            'expanded' => self::limit('MAX_EXPANDED_BYTES', 96 * 1024 * 1024, 128 * 1024 * 1024, 1024),
            'entries' => self::limit('MAX_ENTRIES', 2048, 4096),
            'pixels' => self::limit('MAX_PIXELS', 24 * 1024 * 1024, 40 * 1024 * 1024),
            'timeout' => self::limit('TIMEOUT_MS', 30000, 120000, 1000),
            'windows' => self::limit('MAX_WINDOWS', 4, 6),
        ];
    }

    private static function limit(string $variable, int $default, int $max, int $min = 1): int
    {
        $configured = filter_var(getenv('ARCADECLOUD_OFFICE_VIEWER_' . $variable), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $min, 'max_range' => $max],
        ]);
        return $configured === false ? $default : $configured;
    }
}
