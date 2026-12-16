<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media\ImageEditor;

use RuntimeException;

/** Admission for raster copies only. No original replacement. */
final class ImageExportPolicy
{
    public const MAX_BYTES = 25 * 1024 * 1024;
    public static function inspect(string $path): array
    {
        $size = filesize($path);
        if ($size === false || $size < 1 || $size > self::MAX_BYTES) throw new RuntimeException('Tamaño de exportación inválido.');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $ext = ['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$mime] ?? null;
        if ($ext === null) throw new RuntimeException('Exportación no compatible.');
        $info = @getimagesize($path);
        if (!$info || ($info['mime'] ?? '') !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 8192 || $info[1] > 8192 || $info[0]*$info[1] > 12000000) throw new RuntimeException('Dimensiones de exportación inválidas.');
        $prefix = file_get_contents($path, false, null, 0, 4096);
        if (!is_string($prefix) || ImageFormatRegistry::previewMime($prefix) !== $mime || ImageContainerPolicy::classify($prefix,$mime)['kind'] !== 'raster_candidate') throw new RuntimeException('Contenedor de exportación no admitido.');
        // Validate complete container boundaries without decoding large pixel buffers in PHP-FPM.
        if ($mime === 'image/png') self::checkPng($path,$size);
        if ($mime === 'image/webp') self::checkWebp($path,$size);
        return ['mime'=>$mime,'extension'=>$ext,'size'=>$size,'width'=>$info[0],'height'=>$info[1]];
    }
    private static function checkPng(string $path,int $size): void
    {
        $fp=fopen($path,'rb'); if(!$fp)throw new RuntimeException('No se pudo leer PNG.');
        try {
            $offset=8;$idat=false;$chunks=0;
            while($offset+12<=$size && ++$chunks<=100000){
                if(fseek($fp,$offset)!==0)break;
                $header=fread($fp,8);if(strlen($header)!==8)break;
                $length=unpack('N',substr($header,0,4))[1];$type=substr($header,4,4);
                if($length>$size-$offset-12||in_array($type,['acTL','fcTL','fdAT'],true))break;
                if($type==='IDAT')$idat=true;
                $offset+=12+$length;
                if($type==='IEND'&&$length===0&&$offset===$size&&$idat)return;
            }
        } finally {fclose($fp);}
        throw new RuntimeException('PNG incompleto o animado.');
    }
    private static function checkWebp(string $path,int $size): void
    {
        $fp=fopen($path,'rb');if(!$fp)throw new RuntimeException('No se pudo leer WebP.');
        try{
            $header=fread($fp,12);
            if(strlen($header)!==12||unpack('V',substr($header,4,4))[1]+8!==$size)throw new RuntimeException('WebP incompleto.');
            $offset=12;$images=0;$chunks=0;
            while($offset+8<=$size&&++$chunks<=100000){
                if(fseek($fp,$offset)!==0)break;
                $header=fread($fp,8);if(strlen($header)!==8)break;
                $type=substr($header,0,4);$length=unpack('V',substr($header,4,4))[1];
                if($length>$size-$offset-8||in_array($type,['ANIM','ANMF'],true))break;
                if($type==='VP8X'&&($length!==10||((ord(fread($fp,1))&2)!==0)))break;
                if(in_array($type,['VP8 ','VP8L'],true))$images++;
                $offset+=8+$length+($length%2);
            }
            if($offset===$size&&$images===1)return;
        }finally{fclose($fp);}
        throw new RuntimeException('WebP incompleto o animado.');
    }
}
