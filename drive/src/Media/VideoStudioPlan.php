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
        return ['keys' => $keys, 'transition' => $effect, 'seconds' => $effect === 'none' ? 0.0 : round((float)$raw, 3)];
    }

    public static function filters(array $durations, string $effect, float $seconds, int $width, int $height, string $fps, array $hasAudio): array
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
        $filters = [];
        $total = 0.0;
        foreach ($durations as $i => $d) {
            if (!is_numeric($d) || !is_finite((float)$d) || $d <= 0 || ($effect !== 'none' && $d <= 2 * $seconds)) {
                throw new RuntimeException('Una escena es demasiado corta para la transición.');
            }
            $total += $d;
            $length = $fmt((float)$d);
            $filters[] = "[$i:v:0]scale=$width:$height:force_original_aspect_ratio=decrease,pad=$width:$height:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=$fps,format=yuv420p,settb=AVTB,setpts=PTS-STARTPTS[v$i]";
            $audio = !empty($hasAudio[$i]) ? "[$i:a:0]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,apad" : 'anullsrc=r=48000:cl=stereo';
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
