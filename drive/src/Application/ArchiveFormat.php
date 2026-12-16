<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;
use RuntimeException;

/** Closed registry; protocol 2 is ZIP-only unless a future engine explicitly advertises formats. */
final class ArchiveFormat
{
    public const FORMATS=['tar.bz2','tar.gz','tar.xz','zip','tar','7z','rar'];
    public static function detect(string $name): string
    {
        $name=strtolower($name);
        foreach (['tgz'=>'tar.gz','tbz2'=>'tar.bz2','txz'=>'tar.xz'] as $alias=>$format)
            if (str_ends_with($name,'.'.$alias)) return $format;
        foreach (self::FORMATS as $format) if (str_ends_with($name,'.'.$format)) return $format;
        throw new RuntimeException('Formato de archivo no reconocido.');
    }
    public static function recognized(string $name): bool
    {
        try {self::detect($name);return true;} catch (RuntimeException) {return false;}
    }
    public static function output(string $name): string
    {
        $format=self::detect($name);
        if ($format==='rar'||!str_ends_with(strtolower($name),'.'.$format)) throw new RuntimeException('Formato de salida no permitido.');
        return $format;
    }
    public static function requireCapability(array $cap,string $operation,string $format): void
    {
        if (!in_array($format,self::FORMATS,true)||!in_array($operation,['compress','extract'],true)||($operation==='compress'&&$format==='rar'))
            throw new RuntimeException('Formato u operación no permitidos.');
        if ($format==='zip') return;
        if (($cap['archive_formats'][$operation]??null)===null||!is_array($cap['archive_formats'][$operation])||!in_array($format,$cap['archive_formats'][$operation],true))
            throw new RuntimeException('El motor Lambda todavía no admite este formato.');
    }
    public static function stagingName(string $format): string
    {
        if (!in_array($format,self::FORMATS,true)||$format==='rar') throw new RuntimeException('Formato de salida inválido.');
        return 'archive.'.$format;
    }
}
