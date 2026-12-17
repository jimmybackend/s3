<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media;

use RuntimeException;

final class VideoStudioPlan
{
    public const MAX_CLIPS = 40;
    public const MAX_BYTES = 1073741824;
    public const MAX_SECONDS = 600;

    public static function parse(array $input): array
    {
        $keys = json_decode((string)($input['clips'] ?? ''), true);
        if (!is_array($keys) || !array_is_list($keys) || count($keys) < 2 || count($keys) > self::MAX_CLIPS) {
            throw new RuntimeException('Selecciona entre 2 y 40 videos MP4.');
        }
        foreach ($keys as $key) {
            if (!is_string($key) || trim($key) === '' || strlen($key) > 1024) {
                throw new RuntimeException('Clave de video inválida.');
            }
        }
        $effect = (string)($input['transition'] ?? 'none');
        if (!in_array($effect, ['none','fade','fadeblack','wipeleft','slideleft'], true)) {
            throw new RuntimeException('Transición no soportada.');
        }
        $raw = $input['transition_seconds'] ?? 0.5;
        if (!is_numeric($raw) || !is_finite((float)$raw) || (float)$raw < 0.1 || (float)$raw > 2) {
            throw new RuntimeException('La transición debe durar entre 0.1 y 2 segundos.');
        }
        $edits = self::normalizeEdits(isset($input['edits']) ? json_decode((string)$input['edits'], true, 32, JSON_THROW_ON_ERROR) : null, count($keys));
        return ['visuals'=>VideoStudioVisualPlan::normalize(isset($input['visuals']) ? json_decode((string)$input['visuals'],true,32,JSON_THROW_ON_ERROR) : null),'texts'=>VideoStudioTextPlan::normalize(isset($input['texts']) ? json_decode((string)$input['texts'],true,32,JSON_THROW_ON_ERROR) : null),'quality'=>self::quality($input['quality']??'balanced'), 'music' => self::normalizeMusic(isset($input['music']) ? json_decode((string)$input['music'],true,32,JSON_THROW_ON_ERROR) : null), 'edits' => $edits, 'keys' => $keys, 'transition' => $effect, 'seconds' => $effect === 'none' ? 0.0 : round((float)$raw, 3)];
    }

    public static function quality(mixed $value): string
    {
        if (!in_array($value,['preview','original','high','balanced','compact'],true)) throw new RuntimeException('Perfil de calidad inválido.');
        return $value;
    }

    public static function encoderOptions(string $quality): array
    {
        return match(self::quality($quality)){
            'preview'=>['crf'=>'27','audio'=>'128k'],
            'original'=>['crf'=>'16','audio'=>'320k'],
            'high'=>['crf'=>'18','audio'=>'256k'],
            'balanced'=>['crf'=>'23','audio'=>'192k'],
            'compact'=>['crf'=>'28','audio'=>'128k'],
        };
    }

    /** Weighted original video bitrate, excluding audio and container overhead. */
    public static function previewDimensions(int $width,int $height):array
    {
        if($width<2||$height<2)throw new RuntimeException('Resolución inválida.');
        $scale=min(1,640/$width,640/$height);
        return [max(2,(int)floor($width*$scale/2)*2),max(2,(int)floor($height*$scale/2)*2)];
    }

    public static function originalBitrate(array $probes,array $durations): int
    {
        $bits=0.0;$seconds=0.0;
        foreach($probes as $i=>$probe){
            $d=(float)($durations[$i]??0);
            if($d<=0||!is_finite($d))continue;
            $rate=0;$audio=0;
            foreach($probe['streams']??[] as $stream){
                if(($stream['codec_type']??'')==='video'&&$rate===0)$rate=(int)($stream['bit_rate']??0);
                if(($stream['codec_type']??'')==='audio')$audio+=(int)($stream['bit_rate']??0);
            }
            if($rate<=0)$rate=max(0,(int)($probe['format']['bit_rate']??0)-$audio);
            if($rate>0){$bits+=$rate*$d;$seconds+=$d;}
        }
        return $seconds>0?(int)max(100000,min(50000000,round($bits/$seconds))):0;
    }

    public const MUSIC_EXTENSIONS = ['mp3','wav','m4a','aac','flac','ogg'];
    public const MAX_MUSIC_BYTES = 52428800;

    public static function normalizeMusic(mixed $music): ?array
    {
        if ($music === null) return null;
        if (!is_array($music) || !is_string($music['key'] ?? null) || trim($music['key']) === '' || strlen($music['key']) > 1024) throw new RuntimeException('Pista musical inválida.');
        $volume = $music['volume'] ?? 15;
        if (!is_numeric($volume) || !is_finite((float)$volume) || $volume < 0 || $volume > 100) throw new RuntimeException('Volumen musical inválido.');
        return ['key'=>$music['key'],'volume'=>round((float)$volume,2)];
    }

    public static function musicFilter(int $index, float $duration, float $volume): string
    {
        $length = number_format($duration,6,'.','');
        $gain = number_format($volume/100,6,'.','');
        return ";[$index:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,asetpts=PTS-STARTPTS,atrim=duration=$length,volume={$gain}[music];[aout][music]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.95:level=false[mixed]";
    }

    public static function normalizeEdits(mixed $edits, int $count): array
    {
        if ($edits === null) $edits = array_fill(0, $count, []);
        if (!is_array($edits) || !array_is_list($edits) || count($edits) !== $count) throw new RuntimeException('Ediciones inválidas.');
        $out = [];
        foreach ($edits as $edit) {
            if (!is_array($edit)) throw new RuntimeException('Edición inválida.');
            $start = $edit['start'] ?? 0;
            $end = $edit['end'] ?? null;
            $volume = $edit['volume'] ?? 100;
            $muted = $edit['muted'] ?? false;
            foreach ([$start, $volume, ...($end === null ? [] : [$end])] as $value) {
                if (!is_numeric($value) || !is_finite((float)$value)) throw new RuntimeException('Valor de edición inválido.');
            }
            $start = round((float)$start,3);
            $end = $end === null ? null : round((float)$end,3);
            $volume = round((float)$volume,2);
            if ($start < 0 || $start > 86400 || ($end !== null && ($end <= $start || $end > 86400)) || $volume < 0 || $volume > 100 || !is_bool($muted)) throw new RuntimeException('Límites de edición inválidos.');
            $out[] = ['start'=>$start,'end'=>$end,'volume'=>$volume,'muted'=>$muted];
        }
        return $out;
    }

    /** Conservative stream-copy eligibility: identical stream descriptions and codec initialization. */
    public static function canCopy(array $probes, array $plan): bool
    {
        if (($plan['quality']??'')==='preview' || ($plan['transition'] ?? '') !== 'none' || !empty($plan['music']) || !empty($plan['texts']) || !empty($plan['visuals'])) return false;
        foreach (self::normalizeEdits($plan['edits'] ?? null, count($probes)) as $edit) {
            if ($edit['start'] != 0 || $edit['end'] !== null || $edit['volume'] != 100 || $edit['muted']) return false;
        }
        $reference = null;
        foreach ($probes as $probe) {
            $streams = $probe['streams'] ?? [];
            if (count($streams) !== 2 || ($streams[0]['codec_type'] ?? '') !== 'video' || ($streams[1]['codec_type'] ?? '') !== 'audio') return false;
            $signature = [];
            foreach ($streams as $stream) {
                if (!in_array($stream['codec_name'] ?? '', ['h264','aac'], true) || empty($stream['extradata_hash']) || !empty($stream['side_data_list']) || abs((float)($stream['start_time'] ?? 1)) > 0.001) return false;
                $fields = ['codec_type','codec_name','codec_tag_string','profile','level','width','height','pix_fmt','sample_aspect_ratio','color_range','color_space','color_transfer','color_primaries','field_order','r_frame_rate','avg_frame_rate','time_base','sample_rate','channels','channel_layout','sample_fmt','extradata_hash'];
                $signature[] = array_intersect_key($stream,array_flip($fields));
            }
            if (abs((float)($streams[0]['duration'] ?? -1)-(float)($streams[1]['duration'] ?? -2)) > 0.05) return false;
            if ($reference !== null && $reference != $signature) return false;
            $reference = $signature;
        }
        return count($probes) >= 2;
    }

    public static function filters(array $durations, string $effect, float $seconds, int $width, int $height, string $fps, array $hasAudio, ?array $edits = null): array
    {
        $count = count($durations);
        if ($count < 2 || $count > self::MAX_CLIPS || $width < 2 || $height < 2 || $width > 3840 || $height > 3840
            || $width % 2 || $height % 2 || !preg_match('~^[1-9]\d{0,6}/[1-9]\d{0,6}$~D', $fps)
            || !in_array($effect, ['none','fade','fadeblack','wipeleft','slideleft'], true)) {
            throw new RuntimeException('Formato de video no soportado.');
        }
        [$num,$den] = array_map('intval', explode('/', $fps));
        if ($num / $den > 60 || $num / $den < 1 || !is_finite($seconds) || $seconds < 0 || $seconds > 2
            || ($effect !== 'none' && $seconds < 0.1)) throw new RuntimeException('Configuración de video inválida.');
        $fmt = static fn(float $v): string => number_format($v, 6, '.', '');
        $edits = self::normalizeEdits($edits, $count);
        $filters = [];
        $total = 0.0;
        foreach ($durations as $i => $d) {
            if (!is_numeric($d) || !is_finite((float)$d) || $d <= 0 || ($effect !== 'none' && $d <= 2 * $seconds)) {
                throw new RuntimeException('Una escena es demasiado corta para la transición.');
            }
            $edit = $edits[$i];
            $end = $edit['end'] ?? (float)$d;
            if ($end > $d + 0.001 || $edit['start'] >= $end) throw new RuntimeException('Recorte fuera de la duración real.');
            $end = min($end, (float)$d);
            $d = $end - $edit['start'];
            if ($d <= 0 || ($effect !== 'none' && $d <= 2 * $seconds)) throw new RuntimeException('Recorte demasiado corto.');
            $durations[$i] = $d;
            $startText = $fmt($edit['start']);
            $endText = $fmt($end);
            $gain = $fmt($edit['muted'] ? 0.0 : $edit['volume']/100);
            $total += $d;
            $length = $fmt((float)$d);
            $filters[] = "[$i:v:0]setpts=PTS-STARTPTS,trim=start=$startText:end=$endText,setpts=PTS-STARTPTS,scale=$width:$height:force_original_aspect_ratio=decrease,pad=$width:$height:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=$fps,format=yuv420p,settb=AVTB,setpts=PTS-STARTPTS[v$i]";
            $audio = !empty($hasAudio[$i]) ? "[$i:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,asetpts=PTS-STARTPTS,apad,atrim=start=$startText:end=$endText,asetpts=PTS-STARTPTS,volume=$gain" : 'anullsrc=r=48000:cl=stereo';
            $filters[] = "$audio,atrim=duration=$length,asetpts=PTS-STARTPTS[a$i]";
        }
        if ($total > self::MAX_SECONDS) throw new RuntimeException('El proyecto supera 10 minutos.');
        if ($effect === 'none') {
            $inputs = '';
            for ($i = 0; $i < $count; ++$i) $inputs .= "[v$i][a$i]";
            $filters[] = $inputs . "concat=n=$count:v=1:a=1[vout][aout]";
        } else {
            $elapsed = (float)$durations[0];
            for ($i = 1; $i < $count; ++$i) {
                $v = $i === 1 ? 'v0' : 'vx' . ($i-1);
                $a = $i === 1 ? 'a0' : 'ax' . ($i-1);
                $vo = $i === $count-1 ? 'vout' : "vx$i";
                $ao = $i === $count-1 ? 'aout' : "ax$i";
                $filters[] = "[$v][v$i]xfade=transition=$effect:duration=" . $fmt($seconds) . ':offset=' . $fmt($elapsed-$seconds) . "[$vo]";
                $filters[] = "[$a][a$i]acrossfade=d=" . $fmt($seconds) . "[$ao]";
                $elapsed += $durations[$i] - $seconds;
            }
            $total = $elapsed;
        }
        return ['graph' => implode(';', $filters), 'duration' => $total];
    }
}
