<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media\ImageEditor;

/** Conservative policy: uncertain containers are never eligible for in-place raster export. */
final class ImageContainerPolicy
{
    public static function classify(string $prefix, string $mime): array
    {
        $kind = match ($mime) {
            'image/jpeg', 'image/bmp' => 'raster_candidate',
            'image/gif' => 'possible_animation',
            'image/png' => self::pngKind($prefix),
            'image/webp' => self::webpKind($prefix),
            'image/avif' => 'possible_sequence',
            default => 'specialized',
        };
        return ['kind'=>$kind, 'preview_only'=>$kind !== 'raster_candidate',
            'overwrite_allowed'=>false, 'conversion_verified'=>false];
    }

    private static function pngKind(string $prefix): string
    {
        if (ImageFormatRegistry::previewMime($prefix) !== 'image/png') return 'unknown_container';
        $offset=8; $length=strlen($prefix);
        while ($offset+8 <= $length) {
            $size=unpack('N',substr($prefix,$offset,4))[1];
            $type=substr($prefix,$offset+4,4);
            if ($type==='acTL') return 'animation';
            if ($type==='IDAT') return 'raster_candidate';
            if ($size>$length-$offset-12) break;
            $offset+=12+$size;
        }
        return 'unknown_container';
    }

    private static function webpKind(string $prefix): string
    {
        if (ImageFormatRegistry::previewMime($prefix) !== 'image/webp') return 'unknown_container';
        $type=substr($prefix,12,4);
        if ($type==='VP8X') {
            if (strlen($prefix)<30 || unpack('V',substr($prefix,16,4))[1]!==10) return 'unknown_container';
            return (ord($prefix[20]) & 2)!==0 ? 'animation' : 'raster_candidate';
        }
        return in_array($type,['VP8 ','VP8L'],true)?'raster_candidate':'unknown_container';
    }

    public static function route(string $format): array
    {
        $entry=ImageFormatRegistry::catalog()[strtoupper($format)]??null;
        if ($entry===null) return ['engine'=>'none','state'=>'unsupported'];
        return ['engine'=>$entry['preferred_engine']==='browser'?'browser':'isolated_worker_candidate',
            'state'=>$entry['preferred_engine']==='browser'?'preview_candidate':'codec_verification_required',
            'automatic_node_start'=>false,'original_preservation_required'=>true];
    }
}
