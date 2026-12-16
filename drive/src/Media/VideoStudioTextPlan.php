<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media;
use RuntimeException;

final class VideoStudioTextPlan
{
    public const MAX_LAYERS=20;
    public static function normalize(mixed $layers): array
    {
        if($layers===null) return [];
        if(!is_array($layers)||!array_is_list($layers)||count($layers)>self::MAX_LAYERS) throw new RuntimeException('Capas de texto inválidas (máximo 20).');
        $out=[];
        foreach($layers as $i=>$layer){
            if(!is_array($layer)) throw new RuntimeException('Capa inválida.');
            $text=$layer['text']??null;
            if(!is_string($text)||trim($text)===''||strlen($text)>2000||mb_strlen($text)>500||!preg_match('//u',$text)||preg_match('/[\x00-\x08\x0B-\x1F\x7F]/',$text)) throw new RuntimeException('Texto inválido en capa '.($i+1));
            $number=static function(string $key,float $default,float $min,float $max) use($layer):float{
                $v=$layer[$key]??$default;
                if(!is_numeric($v)||!is_finite((float)$v)||$v<$min||$v>$max) throw new RuntimeException('Valor de texto inválido: '.$key);
                return round((float)$v,3);
            };
            $choice=static function(string $key,string $default,array $allowed) use($layer):string{
                $v=$layer[$key]??$default;
                if(!in_array($v,$allowed,true)) throw new RuntimeException('Opción de texto inválida: '.$key);
                return $v;
            };
            $color=static function(string $key,string $default) use($layer):string{
                $v=$layer[$key]??$default;
                if(!is_string($v)||!preg_match('/\A#[a-fA-F0-9]{6}\z/D',$v)) throw new RuntimeException('Color inválido: '.$key);
                return strtolower($v);
            };
            $start=$number('start',0,0,600);
            $end=$number('end',3,0.1,600);
            if($end-$start<0.1-1e-8) throw new RuntimeException('El texto requiere duración mínima de 0.1 segundos.');
            $fade=$number('animationSeconds',0.5,0.1,2);
            $entry=$choice('entry','fade',['none','fade','left','right','up','down']);
            $exit=$choice('exit','fade',['none','fade','left','right','up','down']);
            if(($entry!=='none'||$exit!=='none')&&$fade*(($entry!=='none'?1:0)+($exit!=='none'?1:0))>$end-$start+1e-8) throw new RuntimeException('Las animaciones exceden la duración de la capa.');
            foreach(['bold','italic'] as $flag) if(isset($layer[$flag])&&!is_bool($layer[$flag])) throw new RuntimeException('Estilo inválido.');
            $out[]=['text'=>$text,'mode'=>$choice('mode','overlay',['overlay','curtain']),'start'=>$start,'end'=>$end,'background'=>$color('background','#101827'),'font'=>$choice('font','sans',['sans','serif','mono']),'size'=>$number('size',6,2,15),'color'=>$color('color','#ffffff'),'outline'=>$color('outline','#000000'),'x'=>$number('x',50,0,100),'y'=>$number('y',50,0,100),'bold'=>$layer['bold']??true,'italic'=>$layer['italic']??false,'entry'=>$entry,'exit'=>$exit,'animationSeconds'=>$fade];
        }
        return $out;
    }
}
