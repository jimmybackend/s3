<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/Media/VideoStudioPlan.php';
require_once dirname(__DIR__).'/src/Media/VideoStudioTextPlan.php';
require_once dirname(__DIR__).'/src/Media/VideoStudioTextRenderer.php';
use ArcadeCloud\Drive\Media\VideoStudioPlan as Plan;
use ArcadeCloud\Drive\Media\VideoStudioTextRenderer as TextRenderer;
function check(bool $ok,string $message): void { if(!$ok) throw new RuntimeException($message); }
function run(array $args): string {
    $cmd=implode(' ',array_map('escapeshellarg',$args));
    exec($cmd.' 2>&1',$lines,$code);
    check($code===0,implode("\n",$lines));
    return implode("\n",$lines);
}
function probe(string $path): array {
    return json_decode(run(['ffprobe','-v','error','-show_streams','-show_format','-show_data_hash','sha256','-of','json',$path]),true,512,JSON_THROW_ON_ERROR);
}
$dir=sys_get_temp_dir().'/video-studio-'.bin2hex(random_bytes(8));
check(mkdir($dir,0700),'mkdir');
try {
    $files=[];
    for($i=0;$i<3;$i++){
        $path="$dir/clip-$i.mp4";
        run(['ffmpeg','-v','error','-y','-f','lavfi','-i','testsrc2=size=320x240:rate=25','-f','lavfi','-i','sine=frequency='.(440+$i*100).':sample_rate=48000','-t','8','-c:v','libx264','-threads','2','-pix_fmt','yuv420p','-c:a','aac',$path]);
        $files[]=$path;
    }
    $hashes=array_map(static fn(string $p): string => hash_file('sha256',$p),$files);
    $base=Plan::parse(['clips'=>json_encode(['a','b','c'])]);
    check(Plan::canCopy(array_map('probe',$files),$base),'Identical clips must be eligible for copy');
    file_put_contents("$dir/concat.txt","file 'clip-0.mp4'\nfile 'clip-1.mp4'\nfile 'clip-2.mp4'\n");
    run(['ffmpeg','-v','error','-y','-f','concat','-safe','1','-i',"$dir/concat.txt",'-c','copy',"$dir/copy.mp4"]);
    check(abs((float)probe("$dir/copy.mp4")['format']['duration']-24)<0.25,'Copy duration');
    run(['ffmpeg','-v','error','-y','-f','lavfi','-i','sine=frequency=220:sample_rate=48000','-t','3',"$dir/music.wav"]);
    foreach(['none','fade','fadeblack','wipeleft','slideleft'] as $effect){
        $edits=Plan::normalizeEdits([['start'=>1,'end'=>7,'volume'=>50],['muted'=>true],[]],3);
        $plan=Plan::filters([8,8,8],$effect,$effect==='none'?0:0.5,320,240,'25/1',[true,true,true],$edits);
        $graph=$plan['graph'].Plan::musicFilter(3,$plan['duration'],15);
        $args=['ffmpeg','-v','error','-y','-filter_complex_threads','1'];
        foreach($files as $file) array_push($args,'-i',$file);
        array_push($args,'-i',"$dir/music.wav",'-filter_complex',$graph,'-map','[vout]','-map','[mixed]','-c:v','libx264','-threads','2','-pix_fmt','yuv420p','-c:a','aac',"$dir/$effect.mp4");
        run($args);
        $info=probe("$dir/$effect.mp4");
        check(abs((float)$info['format']['duration']-$plan['duration'])<0.25,"Duration $effect");
        check(count($info['streams'])===2,"Streams $effect");
        echo "OK $effect\n";
    }
    $baseRender=Plan::filters([8,8,8],'none',0,320,240,'25/1',[true,true,true]);
    foreach (['overlay','curtain'] as $kind) {
        $layer=['text'=>"Título 100%: {prueba}\nSegunda línea",'mode'=>$kind,'start'=>8,'end'=>12,'entry'=>'fade','exit'=>'left','background'=>'#203040'];
        $result=TextRenderer::apply($baseRender,[$layer],320,240,'25/1',$dir);
        $args=['ffmpeg','-v','error','-y','-filter_complex_threads','1'];
        foreach($files as $file) array_push($args,'-i',$file);
        array_push($args,'-filter_complex',$result['graph'],'-map',$result['videoMap'],'-map',$result['audioMap'],'-c:v','libx264','-threads','2','-pix_fmt','yuv420p','-c:a','aac',"$dir/text-$kind.mp4");
        run($args);
        $info=probe("$dir/text-$kind.mp4");
        $expected=$kind==='curtain'?28:24;
        check(abs((float)$info['format']['duration']-$expected)<0.25,"Text duration $kind");
        check(count($info['streams'])===2,"Text audio/video $kind");
        foreach($info['streams'] as $stream) check(abs((float)$stream['duration']-$expected)<0.25,"Stream sync $kind");
        if($kind==='curtain'){
            $silence=run(['ffmpeg','-hide_banner','-ss','9','-i',"$dir/text-$kind.mp4",'-t','2','-vn','-af','volumedetect','-f','null','-']);
            check(preg_match('/mean_volume:\\s*(-?[\d.]+) dB/',$silence,$m)===1 && (float)$m[1]<-65,'Curtain audio must be silent');
            $sound=run(['ffmpeg','-hide_banner','-ss','13','-i',"$dir/text-$kind.mp4",'-t','2','-vn','-af','volumedetect','-f','null','-']);
            check(preg_match('/mean_volume:\\s*(-?[\d.]+) dB/',$sound,$m)===1 && (float)$m[1]>-40,'Audio must resume after curtain');
        }
        echo "OK text $kind\n";
    }
    check($hashes===array_map(static fn(string $p): string => hash_file('sha256',$p),$files),'Originals unchanged');
    check(Plan::encoderOptions('balanced')['crf']==='23','Balanced profile');
    try { Plan::normalizeEdits([['volume'=>101]],1); throw new LogicException('Accepted invalid volume'); } catch(RuntimeException $e) {}
    echo "Video Studio smoke OK\n";
} finally { foreach(glob($dir.'/*')?:[] as $p) unlink($p); rmdir($dir); }
