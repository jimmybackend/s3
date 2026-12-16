<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media\ImageEditor;

/** Catalog of targets, not a claim of installed or verified codecs. */
final class ImageFormatRegistry
{
    private const FORMATS = [
        'JPEG'=>['image/jpeg',['jpg','jpeg'],'browser'],
        'PNG'=>['image/png',['png'],'browser'],
        'WEBP'=>['image/webp',['webp'],'browser'],
        'GIF'=>['image/gif',['gif'],'browser'],
        'BMP'=>['image/bmp',['bmp'],'browser'],
        'TIFF'=>['image/tiff',['tif','tiff'],'specialized'],
        'ICO'=>['image/x-icon',['ico'],'specialized'],
        'SVG'=>['image/svg+xml',['svg'],'isolated'],
        'AVIF'=>['image/avif',['avif'],'browser'],
        'HEIC'=>['image/heic',['heic'],'specialized'],
        'HEIF'=>['image/heif',['heif'],'specialized'],
        'JP2'=>['image/jp2',['jp2','j2k'],'specialized'],
        'JXL'=>['image/jxl',['jxl'],'specialized'],
        'APNG'=>['image/apng',['apng'],'specialized'],
        'TGA'=>['image/x-tga',['tga'],'specialized'],
        'PSD'=>['image/vnd.adobe.photoshop',['psd'],'specialized'],
        'DNG'=>['image/x-adobe-dng',['dng'],'raw'],
        'CR2'=>['image/x-canon-cr2',['cr2'],'raw'],
        'CR3'=>['image/x-canon-cr3',['cr3'],'raw'],
        'NEF'=>['image/x-nikon-nef',['nef'],'raw'],
        'ARW'=>['image/x-sony-arw',['arw'],'raw'],
        'PCX'=>['image/x-pcx',['pcx'],'specialized'],
        'PPM'=>['image/x-portable-pixmap',['ppm'],'specialized'],
        'PGM'=>['image/x-portable-graymap',['pgm'],'specialized'],
        'PBM'=>['image/x-portable-bitmap',['pbm'],'specialized'],
    ];

    public static function ids(): array { return array_keys(self::FORMATS); }

    public static function catalog(): array
    {
        $rows = [];
        foreach (self::FORMATS as $id => [$mime,$extensions,$engine]) {
            $rows[$id] = ['mime'=>$mime,'extensions'=>$extensions,'preferred_engine'=>$engine,
                'preview_candidate'=>$engine==='browser','decode_verified'=>false,
                'edit_enabled'=>false,'export_enabled'=>false];
        }
        return $rows;
    }

    /** Only bounded raster header candidates; no full validation or decoding. */
    public static function previewMime(string $prefix): ?string
    {
        if (strlen($prefix)<12) return null;
        if (str_starts_with($prefix, "\xFF\xD8\xFF")) return 'image/jpeg';
        if (str_starts_with($prefix, "\x89PNG\r\n\x1A\n") && substr($prefix,12,4)==='IHDR') return 'image/png';
        if (in_array(substr($prefix,0,6),['GIF87a','GIF89a'],true)) return 'image/gif';
        if (substr($prefix,0,4)==='RIFF' && substr($prefix,8,4)==='WEBP'
            && in_array(substr($prefix,12,4),['VP8 ','VP8L','VP8X'],true)) return 'image/webp';
        if (str_starts_with($prefix,'BM') && strlen($prefix)>=18
            && in_array(unpack('V',substr($prefix,14,4))[1],[12,40,52,56,108,124],true)) return 'image/bmp';
        if (substr($prefix,4,4)==='ftyp') {
            $size=unpack('N',substr($prefix,0,4))[1];
            if ($size>=16 && $size<=strlen($prefix) && $size%4===0) {
                $brands=[substr($prefix,8,4)];
                for($i=16;$i<$size;$i+=4) $brands[]=substr($prefix,$i,4);
                if (in_array('avif',$brands,true)||in_array('avis',$brands,true)) return 'image/avif';
            }
        }
        return null;
    }
}
