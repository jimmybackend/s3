<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media;

use RuntimeException;

final class VideoStudioVisualPlan
{
    public const MAX_LAYERS = 10;
    public const MAX_VIDEOS = 3;
    public const MAX_IMAGE_BYTES = 20 * 1024 * 1024;
    public const IMAGE_EXTENSIONS = ['jpg','jpeg','png','webp'];

    public static function normalize(mixed $layers): array
    {
        if ($layers === null) return [];
        if (!is_array($layers) || !array_is_list($layers) || count($layers) > self::MAX_LAYERS)
            throw new RuntimeException('Máximo 10 capas multimedia.');
        $out = [];
        $videos = 0;
        foreach ($layers as $i => $layer) {
            if (!is_array($layer)) throw new RuntimeException('Capa multimedia inválida.');
            $key = $layer['key'] ?? null;
            if (!is_string($key) || trim($key)==='' || strlen($key)>1024 || preg_match('/[\x00-\x1f\x7f]/',$key))
                throw new RuntimeException('Archivo inválido en capa '.($i+1));
            $number = static function(string $field,float $default,float $min,float $max) use($layer):float {
                $v=$layer[$field]??$default;
                if (!is_numeric($v)||!is_finite((float)$v)||$v<$min||$v>$max)
                    throw new RuntimeException('Valor multimedia inválido: '.$field);
                return round((float)$v,3);
            };
            $choice=static function(string $field,string $default,array $allowed) use($layer):string {
                $v=$layer[$field]??$default;
                if (!in_array($v,$allowed,true)) throw new RuntimeException('Opción multimedia inválida: '.$field);
                return $v;
            };
            $type=$choice('type','image',['image','video']);
            if ($type==='video' && ++$videos>self::MAX_VIDEOS) throw new RuntimeException('Máximo 3 videos secundarios.');
            $mode=$choice('mode','overlay',['overlay','curtain']);
            $start=$number('start',0,0,599.9);
            $end=$number('end',3,0.1,600);
            if ($end-$start<0.1-1e-8) throw new RuntimeException('Duración de capa inválida.');
            $width=$number('width',30,5,100);
            $height=$number('height',30,5,100);
            $x=$number('x',0,0,100);
            $y=$number('y',0,0,100);
            if ($x+$width>100.000001 || $y+$height>100.000001) throw new RuntimeException('La región debe quedar dentro de la pantalla.');
            $entry=$choice('entry','none',['none','fade','left','right','up','down']);
            $exit=$choice('exit','none',['none','fade','left','right','up','down']);
            $animation=$number('animationSeconds',0.5,0.1,2);
            if ($animation*(($entry!=='none'?1:0)+($exit!=='none'?1:0))>$end-$start+1e-8)
                throw new RuntimeException('Las animaciones exceden la duración de la capa.');
            $background=$layer['background']??'#101827';
            if (!is_string($background)||!preg_match('/\A#[a-fA-F0-9]{6}\z/D',$background)) throw new RuntimeException('Fondo inválido.');
            $out[]=['key'=>$key,'type'=>$type,'mode'=>$mode,'start'=>$start,'end'=>$end,
                'x'=>$x,'y'=>$y,'width'=>$width,'height'=>$height,'fit'=>$choice('fit','contain',['contain','cover','stretch']),
                'opacity'=>$number('opacity',100,0,100),'entry'=>$entry,'exit'=>$exit,'animationSeconds'=>$animation,
                'sourceStart'=>$type==='video'?$number('sourceStart',0,0,600):0.0,
                'volume'=>$type==='video'?$number('volume',0,0,100):0.0,'background'=>strtolower($background)];
        }
        // Array order defines compositing order; later layers cover earlier ones.
        return $out;
    }

    public static function validateSource(array $layer,array $record): int
    {
        $ext=strtolower(pathinfo((string)($record['Nombre']??''),PATHINFO_EXTENSION));
        $bytes=(int)($record['Tamano']??0);
        $image=$layer['type']==='image';
        if ($bytes<=0 || $bytes>($image?self::MAX_IMAGE_BYTES:VideoStudioPlan::MAX_BYTES) ||
            ($image?!in_array($ext,self::IMAGE_EXTENSIONS,true):$ext!=='mp4')) {
            throw new RuntimeException('Archivo multimedia no admitido o supera el límite de tamaño.');
        }
        return $bytes;
    }
}
