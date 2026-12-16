<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use RuntimeException;

/** Accept only user selection identifiers; never accept a plan, receipt or bucket. */
final class ZipJobRequest
{
    public static function normalize(string $operation,array $input): array
    {
        $dest=self::identifier($input['destination']??null,1024);
        if ($operation==='extract') {
            $key=self::identifier($input['source_key']??null,1024);
            // Whole-archive extraction for the first iframe integration.
            return ['destination'=>$dest,'source_key'=>$key];
        }
        if ($operation!=='compress') throw new RuntimeException('Operación inválida.');
        $name=self::identifier($input['name']??null,180);
        $format=ArchiveFormat::output($name);
        if ( trim($name," .")!==$name || strpbrk($name,'\\/:*?"<>|')!==false)
            throw new RuntimeException('Nombre ZIP inválido.');
        $selection=$input['selection']??null;
        if (!is_array($selection)||!array_is_list($selection)||count($selection)<1||count($selection)>200)
            throw new RuntimeException('Selecciona entre 1 y 200 elementos.');
        $items=[];
        foreach ($selection as $item) {
            if (!is_array($item)) throw new RuntimeException('Selección inválida.');
            $kind=$item['kind']??null;
            $field=match($kind){'file'=>'key','folder'=>'route',default=>throw new RuntimeException('Tipo inválido.')};
            $value=self::identifier($item[$field]??null,1024);
            $items[$kind."\0".$value]=['kind'=>$kind,$field=>$value];
        }
        ksort($items,SORT_STRING);
        return ['destination'=>$dest,'name'=>$name,'format'=>$format,'selection'=>array_values($items)];
    }

    private static function identifier(mixed $value,int $max): string
    {
        if (!is_string($value)||$value===''||strlen($value)>$max||!preg_match('//u',$value)||preg_match('/[\x00-\x1f\x7f]/',$value))
            throw new RuntimeException('Identificador inválido.');
        return $value;
    }
}
