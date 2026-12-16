<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\System;

use ArcadeCloud\Drive\Media\ImageEditor\ImageFormatRegistry;

/** Local PHP runtime inventory; registration is not a successful codec round trip. */
final class NodeImageCapabilityService
{
    private const GD_FLAGS = ['JPEG'=>'JPEG Support','PNG'=>'PNG Support','WEBP'=>'WebP Support','GIF'=>'GIF Read Support','BMP'=>'BMP Support','AVIF'=>'AVIF Support'];

    public function snapshot(): array
    {
        $key = 'arcadecloud.node.image-capabilities.v2';
        $found = false;
        $cached = function_exists('apcu_fetch') ? apcu_fetch($key, $found) : null;
        if ($found && is_array($cached)) return $cached;
        $imagick = null;
        $gd = null;
        $hasImagick = extension_loaded('imagick') && class_exists(\Imagick::class, false);
        $hasGd = extension_loaded('gd') && function_exists('gd_info');
        if ($hasImagick) {
            try { $imagick = \Imagick::queryFormats(); } catch (\Throwable) {}
        }
        if ($hasGd) {
            try { $gd = gd_info(); } catch (\Throwable) {}
        }
        $result = [
            'sample_at' => gmdate('c'),
            'scope' => 'local_php_runtime',
            'sapi' => PHP_SAPI,
            'ttl_seconds' => 300,
            'imagick' => $hasImagick ? (is_array($imagick) ? 'registered' : 'unknown') : 'unavailable',
            'gd' => $hasGd ? (is_array($gd) ? 'registered' : 'unknown') : 'unavailable',
            'formats' => self::summarize($imagick, $gd),
        ];
        if (function_exists('apcu_store')) @apcu_store($key, $result, 300);
        return $result;
    }

    public static function summarize(?array $imagick, ?array $gd): array
    {
        $registered = array_fill_keys(array_map('strtoupper', array_filter($imagick ?? [], 'is_string')), true);
        $rows = [];
        foreach (ImageFormatRegistry::ids() as $format) {
            $flag = self::GD_FLAGS[$format] ?? null;
            $rows[] = [
                'format' => $format,
                'imagick' => $imagick === null ? 'unknown' : (isset($registered[$format]) ? 'registered' : 'not_listed'),
                'gd' => $gd === null || $flag === null ? 'unknown' : (($gd[$flag] ?? false) === true ? 'registered' : 'not_listed'),
            ];
        }
        return $rows;
    }
}
