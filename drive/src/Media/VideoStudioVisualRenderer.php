<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media;

use RuntimeException;

/** Compose authorized, locally probed inputs. Input indices are assigned by the worker. */
final class VideoStudioVisualRenderer
{
    private static function n(float $v): string { return number_format($v,6,'.',''); }

    /** With visual layers, equal base start/end identify one shared curtain.
     * Without visual layers the legacy text-only timeline is unchanged.
     */
    public static function timeline(array $texts,array $visuals,float $base): array
    {
        if(!$visuals)return ['texts'=>$texts,'visuals'=>$visuals,'foreground'=>[]];
        $groups=[];$foreground=[];$backgrounds=[];
        foreach(['text'=>$texts,'visual'=>$visuals] as $kind=>$layers){
            foreach($layers as $i=>$layer){
                if($layer['mode']!=='curtain')continue;
                $key=self::n($layer['start']).':'.self::n($layer['end']);
                if(!isset($groups[$key]))$groups[$key]=['start'=>$layer['start'],'end'=>$layer['end'],'background'=>$layer['background'],'members'=>[]];
                if($groups[$key]['background']!==$layer['background'])throw new RuntimeException('Las capas de una cortina compartida deben tener el mismo fondo.');
                $groups[$key]['members'][]=[$kind,$i];
            }
        }
        uasort($groups,static fn(array $a,array $b):int=>$a['start']<=>$b['start']);
        $added=0.0;
        foreach($groups as $g){
            if($g['start']>$base+0.001)throw new RuntimeException('Cortina fuera de la duración base.');
            $length=$g['end']-$g['start'];
            $at=min($base,$g['start'])+$added;
            $backgrounds[]=['text'=>"\u{00A0}",'mode'=>'curtain','start'=>$g['start'],'end'=>$g['end'],'background'=>$g['background'],'entry'=>'none','exit'=>'none'];
            foreach($g['members'] as [$kind,$i]){
                if($kind==='text'){
                    $texts[$i]['mode']='overlay';$texts[$i]['start']=$at;$texts[$i]['end']=$at+$length;
                }else{
                    $visuals[$i]['mode']='overlay';$visuals[$i]['start']=$at;$visuals[$i]['end']=$at+$length;
                }
            }
            $added+=$length;
        }
        if(count($backgrounds)>VideoStudioTextPlan::MAX_LAYERS||$base+$added>VideoStudioPlan::MAX_SECONDS)throw new RuntimeException('Las cortinas superan el límite de duración o cantidad.');
        return ['texts'=>$backgrounds,'visuals'=>$visuals,'foreground'=>$texts];
    }

    public static function apply(array $render,array $layers,array $inputs,int $width,int $height,string $fps):array
    {
        if(!$layers)return $render;
        if(count($layers)!==count($inputs))throw new RuntimeException('Fuentes multimedia incompletas.');
        if(!preg_match('~^[1-9]\d{0,6}/[1-9]\d{0,6}$~D',$fps)||$width<2||$height<2||$width>3840||$height>3840)throw new RuntimeException('Formato de composición inválido.');
        $graph=[$render['graph']];$video=$render['videoMap'];$audio=$render['audioMap'];
        foreach($layers as $i=>$l){
            $source=$inputs[$i];$input=$source['index'];
            if(!is_int($input)||$input<0||$l['mode']!=='overlay'||$l['end']>$render['duration']+0.001)throw new RuntimeException('Capa '.($i+1).' fuera de la línea de tiempo.');
            $length=$l['end']-$l['start'];$from=$l['sourceStart'];$start=self::n($l['start']);$end=self::n($l['end']);$d=self::n($length);$offset=self::n($from);$to=self::n($from+$length);
            if($l['type']==='video'&&($source['duration']??0)+0.001<$from+$length)throw new RuntimeException('Video secundario '.($i+1).' demasiado corto para la capa.');
            $w=max(2,(int)floor($width*$l['width']/200)*2);$h=max(2,(int)floor($height*$l['height']/200)*2);
            $x=(string)(int)round($width*$l['x']/100);$y=(string)(int)round($height*$l['y']/100);
            $scale=match($l['fit']){
                'cover'=>"scale=$w:$h:force_original_aspect_ratio=increase,crop=$w:$h",
                'contain'=>"scale=$w:$h:force_original_aspect_ratio=decrease,format=rgba,pad=$w:$h:(ow-iw)/2:(oh-ih)/2:color=black@0",
                default=>"scale=$w:$h",
            };
            $chain="[$input:v:0]setpts=PTS-STARTPTS,trim=start=$offset:end=$to,setpts=PTS-STARTPTS,fps=$fps,$scale,setsar=1,format=rgba";
            $fade=self::n($l['animationSeconds']);
            if($l['entry']==='fade')$chain.=",fade=t=in:st=0:d=$fade:alpha=1";
            if($l['exit']==='fade')$chain.=",fade=t=out:st=".self::n($length-$l['animationSeconds']).":d=$fade:alpha=1";
            $chain.=',colorchannelmixer=aa='.self::n($l['opacity']/100).",setpts=PTS+$start/TB[visualsrc$i]";
            $graph[]=$chain;
            foreach([[$l['entry'],"clip((t-$start)/$fade,0,1)"],[$l['exit'],"clip(($end-t)/$fade,0,1)"]] as [$effect,$p]){
                if($effect==='left')$x.="-main_w*(1-$p)";
                if($effect==='right')$x.="+main_w*(1-$p)";
                if($effect==='up')$y.="+main_h*(1-$p)";
                if($effect==='down')$y.="-main_h*(1-$p)";
            }
            $next="[visualout$i]";
            $graph[]=$video."[visualsrc$i]overlay=x='$x':y='$y':eof_action=pass:repeatlast=0:enable='gte(t,$start)*lt(t,$end)'".$next;
            $video=$next;
            if($l['type']==='video'&&$l['volume']>0){
                if(empty($source['audio']))throw new RuntimeException('La capa '.($i+1).' solicita audio pero no contiene pista.');
                $delay=(int)round($l['start']*1000);
                $gain=self::n($l['volume']/100);
                $graph[]="[$input:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,asetpts=PTS-STARTPTS,atrim=start=$offset:end=$to,asetpts=PTS-STARTPTS,volume=$gain,adelay=$delay:all=1[visualaudio$i]";
                $next="[visualmix$i]";
                $graph[]=$audio."[visualaudio$i]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.95:level=false:latency=1".$next;
                $audio=$next;
            }
        }
        return ['graph'=>implode(';',$graph),'duration'=>$render['duration'],'videoMap'=>$video,'audioMap'=>$audio];
    }
}
