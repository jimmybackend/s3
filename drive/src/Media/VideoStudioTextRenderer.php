<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media;

use RuntimeException;

final class VideoStudioTextRenderer
{
    private static function n(float $v): string { return number_format($v,6,'.',''); }

    /** Insert curtains into the already edited base timeline, then overlay text in final time. */
    public static function apply(array $render,array $layers,int $width,int $height,string $fps,string $directory): array
    {
        $layers=VideoStudioTextPlan::normalize($layers);
        if(!$layers) return $render+['videoMap'=>'[vout]','audioMap'=>'[aout]'];
        if(!preg_match('~\A/[a-zA-Z0-9_./-]+\z~D',$directory)||!is_dir($directory)) throw new RuntimeException('Directorio de textos no admitido.');
        $base=(float)$render['duration'];
        $curtains=[];$overlays=[];
        foreach($layers as $i=>$layer){
            if($layer['mode']==='curtain') $curtains[$i]=$layer;
            else $overlays[$i]=$layer;
        }
        uasort($curtains,static fn(array $a,array $b):int=>$a['start']<=>$b['start']);
        $parts=[];$cursor=0.0;$duration=$base;
        foreach($curtains as $i=>$layer){
            $at=$layer['start'];
            if($at>$base+0.001) throw new RuntimeException('Cortina '.($i+1).' comienza fuera del video base.');
            $at=min($at,$base);
            if($at-$cursor>0.000001) $parts[]=['from'=>$cursor,'to'=>$at];
            $length=$layer['end']-$layer['start'];
            $parts[]=['curtain'=>$i,'duration'=>$length];
            $duration+=$length;$cursor=$at;
        }
        if($base-$cursor>0.000001) $parts[]=['from'=>$cursor,'to'=>$base];
        if($duration>VideoStudioPlan::MAX_SECONDS) throw new RuntimeException('El proyecto con cortinas supera 10 minutos.');
        foreach($overlays as $i=>$layer) if($layer['end']>$duration+0.001) throw new RuntimeException('Texto '.($i+1).' termina fuera del resultado final.');
        $graph=[$render['graph']];
        $video='vout';$audio='aout';
        if($curtains){
            $count=count(array_filter($parts,static fn(array $p):bool=>isset($p['from'])));
            if($count<1) throw new RuntimeException('No hay video base.');
            if($count>1){
                $vs='';$as='';
                for($i=0;$i<$count;$i++){ $vs.='[tv'.$i.']';$as.='[ta'.$i.']'; }
                $graph[]='[vout]split='.$count.$vs;$graph[]='[aout]asplit='.$count.$as;
            }
            $source=0;$concat='';
            foreach($parts as $i=>$part){
                $v='[tpv'.$i.']';$a='[tpa'.$i.']';
                if(isset($part['from'])){
                    $vin=$count>1?'[tv'.$source.']':'[vout]';$ain=$count>1?'[ta'.$source.']':'[aout]';$source++;
                    $start=self::n($part['from']);$end=self::n($part['to']);
                    $graph[]=$vin."trim=start=$start:end=$end,setpts=PTS-STARTPTS,setsar=1,format=yuv420p".$v;
                    $graph[]=$ain."atrim=start=$start:end=$end,asetpts=PTS-STARTPTS,aformat=sample_fmts=fltp:sample_rates=48000:channel_layouts=stereo".$a;
                }else{
                    $index=$part['curtain'];$layer=$curtains[$index];$length=self::n($part['duration']);
                    $color='0x'.substr($layer['background'],1);
                    $graph[]='color=c='.$color.':s='.$width.'x'.$height.':r='.$fps.':d='.$length.',setsar=1,format=yuv420p,setpts=PTS-STARTPTS,'.self::draw($layer,$index,0.0,$part['duration'],$height,$directory).$v;
                    $graph[]='anullsrc=r=48000:cl=stereo,atrim=duration='.$length.',asetpts=PTS-STARTPTS,aformat=sample_fmts=fltp:sample_rates=48000:channel_layouts=stereo'.$a;
                }
                $concat.=$v.$a;
            }
            $video='textbasev';$audio='textbasea';
            $graph[]=$concat.'concat=n='.count($parts).':v=1:a=1['.$video.']['.$audio.']';
        }
        foreach($overlays as $index=>$layer){
            $next='textoverlay'.$index;
            $graph[]='['.$video.']'.self::draw($layer,$index,$layer['start'],$layer['end'],$height,$directory).'['.$next.']';
            $video=$next;
        }
        // Stable output labels for the existing music mixer and worker.
        if($video==='vout') throw new RuntimeException('No se aplicaron capas de texto.');
        $graph[]='['.$video.']null[textfinalv]';
        if($audio!=='aout') $graph[]='['.$audio.']anull[textfinala]';
        return ['graph'=>implode(';',$graph),'duration'=>$duration,'videoMap'=>'[textfinalv]','audioMap'=>$audio==='aout'?'[aout]':'[textfinala]'];
    }

    public static function foreground(array $render,array $layers,int $height,string $directory):array
    {
        foreach(VideoStudioTextPlan::normalize($layers) as $i=>$layer){
            if($layer['mode']!=='overlay'||$layer['end']>$render['duration']+0.001)throw new RuntimeException('Texto fuera de la línea de tiempo final.');
            $next='[foreground'.$i.']';
            $render['graph'].=';'.$render['videoMap'].self::draw($layer,$i+100,$layer['start'],$layer['end'],$height,$directory).$next;
            $render['videoMap']=$next;
        }
        return $render;
    }

    private static function draw(array $layer,int $index,float $start,float $end,int $height,string $directory): string
    {
        $path=$directory.'/title-'.$index.'.txt';
        if(file_put_contents($path,$layer['text'],LOCK_EX)!==strlen($layer['text'])) throw new RuntimeException('No se pudo escribir texto temporal.');
        chmod($path,0600);
        $font=match($layer['font']){'serif'=>'DejaVu Serif','mono'=>'DejaVu Sans Mono',default=>'DejaVu Sans'};
        $style=($layer['bold']?'Bold':'').($layer['italic']?($layer['font']==='serif'?' Italic':' Oblique'):'');
        if(trim($style)!=='') $font.='\:style='.trim($style);
        $s=self::n($start);$e=self::n($end);$d=self::n($layer['animationSeconds']);
        $x='w*'.self::n($layer['x']/100).'-tw/2';$y='h*'.self::n($layer['y']/100).'-th/2';
        $in="clip((t-$s)/$d,0,1)";$out="clip(($e-t)/$d,0,1)";
        foreach([[$layer['entry'],$in],[$layer['exit'],$out]] as [$effect,$progress]){
            if($effect==='left') $x.="-w*(1-$progress)";
            if($effect==='right') $x.="+w*(1-$progress)";
            if($effect==='up') $y.="+h*(1-$progress)";
            if($effect==='down') $y.="-h*(1-$progress)";
        }
        $alpha=($layer['entry']==='fade'?$in:'1').'*'.($layer['exit']==='fade'?$out:'1');
        $size=max(8,(int)round($height*$layer['size']/100));
        return "drawtext=font='$font':textfile='$path':expansion=none:fontsize=$size:fontcolor=0x".substr($layer['color'],1)
            .':bordercolor=0x'.substr($layer['outline'],1).':borderw='.max(1,(int)round($size*.04))
            .":x='$x':y='$y':alpha='$alpha':enable='gte(t,$s)*lt(t,$e)'";
    }
}
