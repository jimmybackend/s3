<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Console;

use ArcadeCloud\Drive\Aws\GeneratedFileRepository;
use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Media\MediaProcessingJobRepository;
use ArcadeCloud\Drive\Media\MediaWorkerNodeService;
use RuntimeException;

final class MediaProcessingWorkerCommand
{
    private string $diagnosticStage = 'Preparación';
    private const MAX_SOURCE_BYTES = 8 * 1024 * 1024 * 1024;
    private const MIN_VCPU = 2;
    private const MIN_VISIBLE_MEMORY_BYTES = 7 * 1024 * 1024 * 1024;
    public function __construct(
        private DriveApplication $app,
        private MediaProcessingJobRepository $jobs,
        private GeneratedFileRepository $generated,
        private MediaWorkerNodeService $node
    ) {
    }

    public function run(bool $loop = false, int $sleepSeconds = 5): int
    {
        if (!$this->mediaWorkerAuthorized()) {
            throw new RuntimeException(
                'Este proceso sólo puede ejecutarse en un nodo autorizado con ARCADECLOUD_MEDIA_WORKER=1/true.'
            );
        }

        $nextExportCleanup = 0;
        do {
            // Un nodo incapaz no debe reclamar un job para fallarlo después.
            // El preflight se ejecuta antes de tocar la cola y se repite dentro
            // de process() como defensa ante cambios de capacidad.
            try {
                $this->assertTools();
                $this->assertWorkerCapacity();
            } catch (\Throwable $e) {
                error_log('[ArcadeCloud media-worker preflight] ' . $e->getMessage());
                if (!$loop) {
                    throw $e;
                }
                sleep(max(30, min(300, $sleepSeconds)));
                continue;
            }

            if (time() >= $nextExportCleanup) {
                $nextExportCleanup = time() + 3600;
                try {
                    $this->purgeExpiredExports();
                } catch (\Throwable $e) {
                    error_log('[ArcadeCloud media-worker] Limpieza de segmentos: ' . $e->getMessage());
                }
            }
            $job = $this->jobs->claimNext($this->workerId());
            if ($job === null) {
                $this->node->handleIdle($this->jobs);
                if (!$loop) return 0;
                sleep(max(1, min(60, $sleepSeconds)));
                continue;
            }

            $this->diagnosticStage = 'Preparación';
            $this->node->markBusy();

            try {
                $outputs = $this->process($job);
                $this->jobs->complete((string)$job['job_id'], $outputs);
            } catch (\Throwable $e) {
                $jobId = (string)$job['job_id'];
                if (str_starts_with($e->getMessage(), '[CANCELLED]')) {
                    $this->jobs->markCancelled($jobId, 'Tarea cancelada por el usuario.');
                } else {
                    $this->jobs->fail($jobId, ($job['operation'] ?? '') === 'join_video' ? \ArcadeCloud\Drive\Media\VideoStudioDiagnostic::format($e,$jobId,$this->diagnosticStage,$this->workerId()) : $e->getMessage());
                }
                error_log('[ArcadeCloud media-worker] ' . $e->getMessage());
            }
        } while ($loop);

        return 0;
    }

    private function process(array $job): array
    {
        $jobId = (string)$job['job_id'];
        $tmpRoot = rtrim((string)(getenv('ARCADECLOUD_MEDIA_TMP') ?: '/var/lib/arcadecloud-media/tmp'), '/');
        if (!is_dir($tmpRoot) && !mkdir($tmpRoot, 0750, true) && !is_dir($tmpRoot)) {
            throw new RuntimeException('No se pudo crear el directorio temporal multimedia.');
        }

        $workDir = $tmpRoot . '/' . $jobId;
        if (!mkdir($workDir, 0750, true) && !is_dir($workDir)) {
            throw new RuntimeException('No se pudo crear el espacio de trabajo multimedia.');
        }

        $sourceKey = (string)$job['source_key'];
        // El formato pertenece al nombre lógico del archivo, no a la clave física
        // de S3. La clave puede ser opaca y no conservar una extensión multimedia.
        $sourceExt = $this->logicalSourceExtension($job, (string)$job['operation']);
        $sourcePath = $workDir . '/source.' . ($sourceExt !== '' ? $sourceExt : 'bin');

        $lease = null;
        try {
            $this->assertTools();
            $this->assertWorkerCapacity();

            if ($job['operation'] === 'join_video') {
                return $this->joinVideo($job, $workDir, $tmpRoot);
            }

            $head = $this->app->s3()->headObject([
                'Bucket' => $this->app->bucket(),
                'Key' => $sourceKey,
            ]);
            $actualBytes = filter_var($head['ContentLength'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $etag = (string)($head['ETag'] ?? '');
            if ($actualBytes === false || $etag === '') throw new RuntimeException('[CAPACITY_INSUFFICIENT] No se pudo verificar el tamaño de la fuente.');
            if ($actualBytes > self::MAX_SOURCE_BYTES) {
                throw new RuntimeException('[SOURCE_TOO_LARGE] El archivo supera el máximo de 8 GB para procesamiento multimedia.');
            }
            $lease = $this->assertFreeSpace($tmpRoot, $actualBytes);

            $this->app->s3()->getObject([
                'Bucket' => $this->app->bucket(),
                'Key' => $sourceKey,
                'SaveAs' => $sourcePath,
                'IfMatch' => $etag,
            ]);
            if (!is_file($sourcePath) || filesize($sourcePath) !== $actualBytes) {
                throw new RuntimeException('El nodo no pudo descargar el archivo fuente desde S3.');
            }

            $this->jobs->progress($jobId, 10);
            $this->assertNotCancelled($jobId);

            $outputs = match ((string)$job['operation']) {
                'trim_video' => $this->trimVideo($job, $sourcePath, $workDir),
                'extract_mp3' => $this->extractMp3($job, $sourcePath, $workDir),
                'split_video', 'split_audio' => $this->splitMedia($job, $sourcePath, $workDir),
                default => throw new RuntimeException('Operación multimedia desconocida.'),
            };

            return $outputs;
        } finally {
            try { $this->removeTree($workDir); } finally { $lease?->release(); }
        }
    }

    private function joinVideo(array $job, string $workDir, string $tmpRoot): array
    {
        $jobId = (string)$job['job_id'];
        $this->diagnosticStage = 'Validación del proyecto';
        $parameters = $job['parameters'];
        $plan = \ArcadeCloud\Drive\Media\VideoStudioPlan::parse([
            'visuals' => json_encode($parameters['visuals'] ?? [], JSON_THROW_ON_ERROR),
            'texts' => json_encode($parameters['texts'] ?? [], JSON_THROW_ON_ERROR),
            'clips' => json_encode($parameters['keys'] ?? [], JSON_THROW_ON_ERROR),
            'edits' => json_encode($parameters['edits'] ?? null, JSON_THROW_ON_ERROR),
            'music' => json_encode($parameters['music'] ?? null, JSON_THROW_ON_ERROR),
            'quality' => $parameters['quality'] ?? 'balanced',
            'transition' => $parameters['transition'] ?? 'none',
            'transition_seconds' => ($parameters['transition'] ?? 'none') === 'none' ? 0.5 : ($parameters['seconds'] ?? null),
        ]);
        $sources = [];
        $total = 0;
        foreach ($plan['keys'] as $i => $key) {
            $this->diagnosticStage = 'Verificar escena '.($i+1);
            $this->assertNotCancelled($jobId);
            $record = $this->app->fileRecordLocator()->requireReadableByKey((int)$job['user_id'], $key);
            if (strtolower(pathinfo((string)$record['Nombre'], PATHINFO_EXTENSION)) !== 'mp4') {
                throw new RuntimeException('Video Studio requiere fuentes MP4.');
            }
            $head = $this->app->s3()->headObject(['Bucket' => $this->app->bucket(), 'Key' => $record['_key']]);
            $bytes = filter_var($head['ContentLength'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $etag = (string)($head['ETag'] ?? '');
            if ($bytes === false || $etag === '' || $bytes > \ArcadeCloud\Drive\Media\VideoStudioPlan::MAX_BYTES - $total) {
                throw new RuntimeException('[CAPACITY_INSUFFICIENT] No se pudo verificar el tamaño o el proyecto supera 1 GB.');
            }
            $total += $bytes;
            $sources[] = ['key' => $record['_key'], 'bytes' => $bytes, 'etag' => $etag];
        }
        if ($sources[0]['key'] !== $job['source_key']) throw new RuntimeException('Origen de proyecto inválido.');
        $musicSource = null;
        if ($plan['music'] !== null) {
            $this->diagnosticStage = 'Verificar pista musical';
            $record = $this->app->fileRecordLocator()->requireReadableByKey((int)$job['user_id'], $plan['music']['key']);
            $ext = strtolower(pathinfo((string)$record['Nombre'], PATHINFO_EXTENSION));
            if (!in_array($ext, \ArcadeCloud\Drive\Media\VideoStudioPlan::MUSIC_EXTENSIONS,true)) throw new RuntimeException('Formato musical inválido.');
            $head = $this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$record['_key']]);
            $bytes = filter_var($head['ContentLength']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $etag = (string)($head['ETag']??'');
            if ($bytes===false || $etag==='' || $bytes>\ArcadeCloud\Drive\Media\VideoStudioPlan::MAX_MUSIC_BYTES || $bytes>\ArcadeCloud\Drive\Media\VideoStudioPlan::MAX_BYTES-$total) throw new RuntimeException('Pista musical excede la capacidad.');
            $total += $bytes;
            $musicSource=['key'=>$record['_key'],'bytes'=>$bytes,'etag'=>$etag,'ext'=>$ext];
        }
        $visualSources=[];
        foreach($plan['visuals'] as $i=>$layer){
            $this->assertNotCancelled($jobId);
            $this->diagnosticStage='Verificar recurso visual '.($i+1);
            $record=$this->app->fileRecordLocator()->requireReadableByKey((int)$job['user_id'],$layer['key']);
            \ArcadeCloud\Drive\Media\VideoStudioVisualPlan::validateSource($layer,$record);
            $ext=strtolower(pathinfo((string)$record['Nombre'],PATHINFO_EXTENSION));
            $head=$this->app->s3()->headObject(['Bucket'=>$this->app->bucket(),'Key'=>$record['_key']]);
            $bytes=filter_var($head['ContentLength']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $etag=(string)($head['ETag']??'');
            if($bytes===false||$etag===''||$bytes>\ArcadeCloud\Drive\Media\VideoStudioPlan::MAX_BYTES-$total||($layer['type']==='image'&&$bytes>\ArcadeCloud\Drive\Media\VideoStudioVisualPlan::MAX_IMAGE_BYTES))throw new RuntimeException('[CAPACITY_INSUFFICIENT] Recurso visual excede capacidad.');
            $total+=$bytes;
            $visualSources[]=['key'=>$record['_key'],'bytes'=>$bytes,'etag'=>$etag,'ext'=>$ext];
        }
        $this->diagnosticStage = 'Reservar espacio temporal';
        $lease = $this->assertFreeSpace($tmpRoot, $total);
        try {
            $command = ['ffmpeg','-hide_banner','-loglevel','warning','-nostdin','-y','-filter_complex_threads','1'];
            $durations = [];
            $probes = [];
            $audio = [];
            $width = 0;
            $height = 0;
            $fps = '';
            foreach ($sources as $i => $source) {
                $this->assertNotCancelled($jobId);
                $this->diagnosticStage = 'Descargar escena '.($i+1);
                $path = $workDir . '/clip-' . $i . '.mp4';
                $this->app->s3()->getObject([
                    'Bucket' => $this->app->bucket(), 'Key' => $source['key'],
                    'IfMatch' => $source['etag'], 'SaveAs' => $path,
                ]);
                if (!is_file($path) || filesize($path) !== $source['bytes']) throw new RuntimeException('Descarga de escena incompleta.');
                $this->diagnosticStage = 'Analizar escena '.($i+1);
                $info = json_decode($this->runProcess([
                    'ffprobe','-v','error','-show_streams','-show_format','-show_data_hash','sha256','-of','json',$path,
                ], true), true, 512, JSON_THROW_ON_ERROR);
                $probes[] = $info;
                $video = null;
                $hasAudio = false;
                foreach ($info['streams'] ?? [] as $stream) {
                    if (($stream['codec_type'] ?? '') === 'video' && $video === null) $video = $stream;
                    if (($stream['codec_type'] ?? '') === 'audio') $hasAudio = true;
                }
                if (!$video || !empty($video['disposition']['attached_pic'])) throw new RuntimeException('La escena no contiene video válido.');
                $rotation = (int)($video['tags']['rotate'] ?? 0);
                foreach ($video['side_data_list'] ?? [] as $side) {
                    if (isset($side['rotation'])) $rotation = (int)$side['rotation'];
                }
                if ($rotation % 360 !== 0) throw new RuntimeException('Normaliza la rotación del video antes de unirlo.');
                $w = (int)($video['width'] ?? 0);
                $h = (int)($video['height'] ?? 0);
                if ($w < 2 || $h < 2 || $w > 3840 || $h > 3840) throw new RuntimeException('Resolución de escena no soportada.');
                if ($i === 0) {
                    $width = $w;
                    $height = $h;
                    $fps = (string)($video['avg_frame_rate'] ?? '');
                }
                $duration = (float)($video['duration'] ?? $info['format']['duration'] ?? 0);
                if (!is_finite($duration) || $duration <= 0) throw new RuntimeException('Duración de escena inválida.');
                $durations[] = $duration;
                if (array_sum($durations) > \ArcadeCloud\Drive\Media\VideoStudioPlan::MAX_SECONDS) throw new RuntimeException('El proyecto supera 10 minutos.');
                $audio[] = $hasAudio;
                array_push($command, '-threads','2','-i',$path);
            }
            if($plan['quality']==='preview')[$width,$height]=\ArcadeCloud\Drive\Media\VideoStudioPlan::previewDimensions($width,$height);
            $this->diagnosticStage = 'Preparar filtros FFmpeg';
            $render = \ArcadeCloud\Drive\Media\VideoStudioPlan::filters($durations, $plan['transition'], $plan['seconds'], $width, $height, $fps, $audio, $plan['edits']);
            $this->diagnosticStage = 'Preparar cortinas y textos animados';
            $timeline=\ArcadeCloud\Drive\Media\VideoStudioVisualRenderer::timeline($plan['texts'],$plan['visuals'],$render['duration']);
            $render = \ArcadeCloud\Drive\Media\VideoStudioTextRenderer::apply($render,$timeline['texts'],$width,$height,$fps,$workDir);
            $visualInputs=[];
            foreach($visualSources as $i=>$source){
                $this->assertNotCancelled($jobId);
                $this->diagnosticStage='Descargar recurso visual '.($i+1);
                $path=$workDir.'/visual-'.$i.'.'.$source['ext'];
                $this->app->s3()->getObject(['Bucket'=>$this->app->bucket(),'Key'=>$source['key'],'IfMatch'=>$source['etag'],'SaveAs'=>$path]);
                if(!is_file($path)||filesize($path)!==$source['bytes'])throw new RuntimeException('Descarga visual incompleta.');
                $this->diagnosticStage='Analizar recurso visual '.($i+1);
                $layer=$timeline['visuals'][$i];
                // Force local demuxers; do not accept playlists or network references.
                $demuxer=match($source['ext']){'mp4'=>'mov','png'=>'png_pipe','jpg','jpeg'=>'jpeg_pipe','webp'=>'webp_pipe'};
                $info=json_decode($this->runProcess(['ffprobe','-v','error','-protocol_whitelist','file','-f',$demuxer,'-show_streams','-show_format','-of','json',$path],true),true,32,JSON_THROW_ON_ERROR);
                $video=null;$hasAudio=false;
                foreach($info['streams']??[] as $stream){
                    if(($stream['codec_type']??'')==='video'&&$video===null)$video=$stream;
                    if(($stream['codec_type']??'')==='audio')$hasAudio=true;
                }
                if(!$video||!empty($video['disposition']['attached_pic'])||($video['width']??0)<2||($video['height']??0)<2||$video['width']>3840||$video['height']>3840)throw new RuntimeException('Resolución o formato visual inválido.');
                $rotation=(int)($video['tags']['rotate']??0);
                foreach($video['side_data_list']??[] as $side)if(isset($side['rotation']))$rotation=(int)$side['rotation'];
                if($rotation%360!==0)throw new RuntimeException('Normaliza la rotación del recurso secundario.');
                $duration=(float)($video['duration']??$info['format']['duration']??0);
                if($layer['type']==='video'&&(!is_finite($duration)||$duration<=0||$duration+0.001<$layer['sourceStart']+$layer['end']-$layer['start']))throw new RuntimeException('Duración real insuficiente del video secundario.');
                $visualInputs[]=['index'=>count($sources)+$i,'duration'=>$duration,'audio'=>$hasAudio];
                if($layer['type']==='image'){
                    array_push($command,'-threads','2','-protocol_whitelist','file','-f','image2','-loop','1','-framerate',$fps,'-t',number_format($layer['end']-$layer['start'],6,'.',''),'-i',$path);
                }else{
                    array_push($command,'-threads','2','-protocol_whitelist','file','-f','mov','-i',$path);
                }
            }
            $this->diagnosticStage='Composición multimedia';
            $render=\ArcadeCloud\Drive\Media\VideoStudioVisualRenderer::apply($render,$timeline['visuals'],$visualInputs,$width,$height,$fps);
            $render=\ArcadeCloud\Drive\Media\VideoStudioTextRenderer::foreground($render,$timeline['foreground'],$height,$workDir);
            $out = $workDir . '/joined.mp4';
            $mode = 'transcode';
            $this->jobs->progress($jobId, 10);
            if (\ArcadeCloud\Drive\Media\VideoStudioPlan::canCopy($probes,$plan)) {
                $this->diagnosticStage = 'Unión directa FFmpeg';
                $manifest = '';
                foreach ($sources as $i => $_) $manifest .= "file 'clip-$i.mp4'\n";
                $list = $workDir . '/concat.txt';
                if (file_put_contents($list,$manifest)!==strlen($manifest)) throw new RuntimeException('No se pudo escribir la lista de escenas.');
                // Only generated relative filenames; safe mode remains enabled.
                $this->runProcess(['ffmpeg','-hide_banner','-loglevel','error','-nostdin','-y','-f','concat','-safe','1','-i',$list,'-map','0:v:0','-map','0:a:0','-c','copy','-movflags','+faststart','-fs',(string)($total*2),'-nostats','-progress','pipe:1',$out],false,$jobId,$render['duration']);
                $mode = 'copy';
            } else {
                $audioMap = $render['audioMap'];
                if ($musicSource !== null) {
                    $this->assertNotCancelled($jobId);
                    $this->diagnosticStage = 'Descargar pista musical';
                    $musicPath = $workDir . '/music.' . $musicSource['ext'];
                    $this->app->s3()->getObject(['Bucket'=>$this->app->bucket(),'Key'=>$musicSource['key'],'IfMatch'=>$musicSource['etag'],'SaveAs'=>$musicPath]);
                    if (!is_file($musicPath) || filesize($musicPath)!==$musicSource['bytes']) throw new RuntimeException('Descarga musical incompleta.');
                    $this->diagnosticStage = 'Analizar pista musical';
                    $musicProbe = json_decode($this->runProcess(['ffprobe','-v','error','-select_streams','a:0','-show_streams','-of','json',$musicPath],true),true,32,JSON_THROW_ON_ERROR);
                    if (($musicProbe['streams'][0]['codec_type']??'')!=='audio') throw new RuntimeException('La pista no contiene audio válido.');
                    array_push($command,'-threads','2','-i',$musicPath);
                    $render['graph'] .= str_replace('[aout]',$audioMap,\ArcadeCloud\Drive\Media\VideoStudioPlan::musicFilter(count($sources)+count($visualSources),$render['duration'],$plan['music']['volume']));
                    $audioMap = '[mixed]';
                }
                $this->diagnosticStage = 'Renderizado FFmpeg';
                $profile = \ArcadeCloud\Drive\Media\VideoStudioPlan::encoderOptions($plan['quality']);
                if (!$this->ffmpegHasEncoder('libx264')) throw new RuntimeException('[DEPENDENCY_MISSING] Video Studio requiere libx264.');
                $encoder = ['-c:v','libx264','-preset','fast','-crf',$profile['crf']];
                if($plan['quality']==='original'){
                    $rate=\ArcadeCloud\Drive\Media\VideoStudioPlan::originalBitrate($probes,$durations);
                    if($rate>0){
                        $encoder=['-c:v','libx264','-preset','fast','-b:v',(string)$rate,'-maxrate',(string)($rate*2),'-bufsize',(string)($rate*4)];
                    }
                }
                if (!$this->ffmpegHasEncoder($encoder[1]) || !$this->ffmpegHasEncoder('aac')) throw new RuntimeException('[DEPENDENCY_MISSING] Faltan codificadores de video o AAC.');
                array_push($command, '-filter_complex',$render['graph'],'-map',$render['videoMap'],'-map',$audioMap, ...$encoder);
                array_push($command, '-threads','2','-pix_fmt','yuv420p','-c:a','aac','-b:a',$profile['audio'],'-movflags','+faststart',
                    '-fs',(string)($total * 2),'-nostats','-progress','pipe:1',$out);
                $this->runProcess($command, false, $jobId, $render['duration']);
            }
            $this->diagnosticStage = 'Verificar MP4 resultante';
            $this->assertMediaOutput($out, 1);
            if (abs($this->probeDuration($out) - $render['duration']) > 0.25 || filesize($out) >= $total * 2) {
                throw new RuntimeException('El render excede el presupuesto de salida o su duración no coincide.');
            }
            $this->assertNotCancelled($jobId);
            $this->jobs->progress($jobId, 75);
            $this->diagnosticStage = 'Publicar resultado en S3';
            $directory = dirname((string)$job['source_key']);
            $prefix = $directory === '.' ? '' : rtrim($directory, '/') . '/';
            $key = $prefix . $jobId . '.mp4';
            $this->assertDestinationAvailable($key);
            return [$this->publish($job, [
                'route' => $prefix, 'key' => $key, 'name' => ($plan['quality']==='preview'?'VistaPrevia-':'VideoStudio-') . $jobId . '.mp4',
                'catalog_key' => basename($key),
            ], $out, 'video/mp4', ['clip-count' => (string)count($sources), 'transition' => $plan['transition'], 'render-mode'=>$mode])];
        } finally {
            // Release only after the temporary files have been removed.
            try { $this->removeTree($workDir); } finally { $lease->release(); }
        }
    }

    private function trimVideo(array $job, string $sourcePath, string $workDir): array
    {
        $jobId = (string)$job['job_id'];
        $parameters = $job['parameters'];
        $start = (float)$parameters['start'];
        $duration = $this->probeDuration($sourcePath);
        $end = (float)($parameters['end'] ?? $duration);
        if ($start < 0 || $end <= $start || $end > $duration + 0.001) {
            throw new RuntimeException('El segmento queda fuera de la duración del video.');
        }

        $end = min($end, $duration);
        $bounds = $this->segmentClock($start) . '_a_' . $this->segmentClock($end);
        $name = 'segmento(' . $bounds . ')-' . $job['source_name'];
        if (mb_strlen($name) > 255) {
            $name = mb_substr($name, 0, 251) . '.mp4';
        }
        $out = $workDir . '/segment.mp4';
        $length = $end - $start;
        $this->transcodeVideoSegment($sourcePath, $out, 'mp4', $start, $length, 1, $jobId);
        $this->assertMediaOutput($out, 1);
        $this->assertNotCancelled($jobId);
        $this->jobs->progress($jobId, 75);

        $download = $parameters['destination'] === 'download';
        $directory = dirname((string)$job['source_key']);
        $prefix = $directory === '.' ? '' : rtrim($directory, '/') . '/';
        $key = $download
            ? MediaProcessingJobRepository::EXPORT_PREFIX . $jobId . '.mp4'
            : $prefix . $jobId . '.mp4';

        // Match the catalog layout used by uploads and synchronization.
        $route = $prefix;
        $output = $this->publish(
            $job,
            ['route' => $route, 'key' => $key, 'name' => $name, 'catalog_key' => basename($key)],
            $out,
            'video/mp4',
            ['segment_start_seconds' => (string)$start, 'segment_end_seconds' => (string)$end],
            !$download
        );
        return [$output];
    }

    private function segmentClock(float $seconds): string
    {
        $ms = (int)round($seconds * 1000);
        $whole = intdiv($ms, 1000);
        $clock = sprintf('%02d-%02d-%02d', intdiv($whole, 3600), intdiv($whole % 3600, 60), $whole % 60);
        return $ms % 1000 ? $clock . sprintf('.%03d', $ms % 1000) : $clock;
    }

    private function purgeExpiredExports(): void
    {
        $s3 = $this->app->s3();
        $bucket = $this->app->bucket();
        $prefix = MediaProcessingJobRepository::EXPORT_PREFIX;
        $cutoff = time() - MediaProcessingJobRepository::EXPORT_TTL;
        foreach ($s3->getPaginator('ListObjectsV2', ['Bucket' => $bucket, 'Prefix' => $prefix]) as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                $key = (string)$object['Key'];
                if (preg_match('~^[a-f0-9]{32}\.mp4$~D', substr($key, strlen($prefix)))
                    && $object['LastModified']->getTimestamp() < $cutoff) {
                    $s3->deleteObject(['Bucket' => $bucket, 'Key' => $key]);
                }
            }
        }
    }

    private function extractMp3(array $job, string $sourcePath, string $workDir): array
    {
        $jobId = (string)$job['job_id'];
        $this->assertNotCancelled($jobId);
        $dest = $this->destination($job, 1, 'mp3', false);
        $this->assertDestinationAvailable($dest['key']);

        $out = $workDir . '/audio.mp3';
        if ($this->ffmpegHasEncoder('libmp3lame')) {
            $this->runProcess([
                'ffmpeg','-hide_banner','-loglevel','error','-y',
                '-i',$sourcePath,'-vn','-map','0:a:0',
                '-c:a','libmp3lame','-b:a','128k',$out,
            ]);
        } else {
            $lame = $this->findExecutable('lame');
            if ($lame === null) {
                throw new RuntimeException(
                    '[DEPENDENCY_MISSING] El nodo necesita libmp3lame en FFmpeg o el ejecutable lame para crear MP3.'
                );
            }

            $wav = $workDir . '/audio-for-mp3.wav';
            $this->runProcess([
                'ffmpeg','-hide_banner','-loglevel','error','-y',
                '-i',$sourcePath,'-vn','-map','0:a:0',
                '-ac','2','-ar','44100','-c:a','pcm_s16le',$wav,
            ]);
            $this->runProcess([$lame, '-b', '128', '--quiet', $wav, $out]);
            @unlink($wav);
        }
        $this->assertNotCancelled($jobId);
        $this->jobs->progress($jobId, 75);

        return [$this->publish($job, $dest, $out, 'audio/mpeg', [
            'media_operation' => 'extract_mp3',
        ])];
    }

    private function splitMedia(array $job, string $sourcePath, string $workDir): array
    {
        $parts = max(2, (int)$job['parts']);
        $before = max(0, (int)$job['overlap_before']);
        $after = max(0, (int)$job['overlap_after']);
        $duration = $this->probeDuration($sourcePath);
        if ($duration <= 0.0) {
            throw new RuntimeException('FFprobe no pudo determinar la duración del archivo.');
        }

        $segment = $duration / $parts;
        $sourceExt = $this->logicalSourceExtension($job, (string)$job['operation']);

        $destinations = [];
        for ($i = 1; $i <= $parts; $i++) {
            $destinations[$i] = $this->destination($job, $i, $sourceExt, true);
            $this->assertDestinationAvailable($destinations[$i]['key']);
        }

        $localFiles = [];
        for ($i = 1; $i <= $parts; $i++) {
            $this->assertNotCancelled((string)$job['job_id']);
            $coreStart = ($i - 1) * $segment;
            $coreEnd = $i === $parts ? $duration : $i * $segment;
            $start = max(0.0, $coreStart - ($i > 1 ? $before : 0));
            $end = min($duration, $coreEnd + ($i < $parts ? $after : 0));
            $length = max(0.1, $end - $start);
            $out = $workDir . '/part-' . $i . '.' . $sourceExt;

            $this->createSplitSegment(
                (string)$job['operation'],
                $sourcePath,
                $out,
                $sourceExt,
                $start,
                $length,
                $i
            );
            $localFiles[$i] = [
                'path' => $out,
                'start_seconds' => round($start, 3),
                'end_seconds' => round($end, 3),
            ];
            $this->jobs->progress(
                (string)$job['job_id'],
                10 + (int)floor(($i / $parts) * 60)
            );
        }

        // Antes de publicar comprobamos una última vez la cancelación. A partir
        // de aquí publicamos el conjunto completo para no dejar sólo algunas partes.
        $this->assertNotCancelled((string)$job['job_id']);
        $outputs = [];
        foreach ($localFiles as $i => $local) {
            $mime = (string)$job['operation'] === 'split_video'
                ? $this->videoMime($sourceExt)
                : $this->audioMime($sourceExt);
            $outputs[] = $this->publish(
                $job,
                $destinations[$i],
                $local['path'],
                $mime,
                [
                    'media_operation' => (string)$job['operation'],
                    'part' => (string)$i,
                    'parts_total' => (string)$parts,
                    'overlap_before_seconds' => (string)$before,
                    'overlap_after_seconds' => (string)$after,
                    'segment_start_seconds' => (string)$local['start_seconds'],
                    'segment_end_seconds' => (string)$local['end_seconds'],
                ]
            );
            $this->jobs->progress(
                (string)$job['job_id'],
                70 + (int)floor(($i / $parts) * 29)
            );
        }

        return $outputs;
    }

    /**
     * Divide un segmento con una estrategia de dos niveles:
     * 1) stream-copy sólo de video/audio para conservar calidad y velocidad;
     * 2) si el contenedor/timestamps no permiten copiar, recodifica el segmento.
     *
     * Nunca se mapean streams de datos, adjuntos o subtítulos de forma genérica:
     * son una causa frecuente de fallos al remuxear MP4 reales.
     */
    private function createSplitSegment(
        string $operation,
        string $sourcePath,
        string $out,
        string $sourceExt,
        float $start,
        float $length,
        int $part
    ): void {
        $isVideo = $operation === 'split_video';

        $command = [
            'ffmpeg','-hide_banner','-loglevel','warning','-nostdin','-y',
            '-fflags','+genpts',
            '-ss',sprintf('%.3f',$start),
            '-i',$sourcePath,
            '-t',sprintf('%.3f',$length),
        ];

        if ($isVideo) {
            $command = array_merge($command, [
                '-map','0:v:0',
                '-map','0:a:0?',
                '-sn','-dn',
                '-map_metadata','-1',
                '-map_chapters','-1',
                '-c','copy',
            ]);
        } else {
            $command = array_merge($command, [
                '-map','0:a:0',
                '-vn','-sn','-dn',
                '-map_metadata','-1',
                '-map_chapters','-1',
                '-c','copy',
            ]);
        }

        $command[] = '-avoid_negative_ts';
        $command[] = 'make_zero';
        if ($isVideo && in_array($sourceExt, ['mp4','m4v','mov'], true)) {
            $command[] = '-movflags';
            $command[] = '+faststart';
        }
        $muxer = $this->outputMuxer($sourceExt, $isVideo);
        if ($muxer !== '') {
            $command[] = '-f';
            $command[] = $muxer;
        }
        $command[] = $out;

        try {
            $this->runProcess($command);
            $this->assertMediaOutput($out, $part);
            return;
        } catch (\Throwable $copyError) {
            @unlink($out);

            // El fallback de recodificación se usa para contenedores de video
            // compatibles. Para audio u otros contenedores conservamos el error
            // preciso del intento seguro, sin producir un archivo engañoso.
            if (!$isVideo || !in_array($sourceExt, ['mp4','m4v','mov','mkv'], true)) {
                throw new RuntimeException(
                    'No se pudo dividir la parte ' . $part . ' mediante copia segura: '
                    . $copyError->getMessage(),
                    0,
                    $copyError
                );
            }

            error_log(
                '[ArcadeCloud media-worker] stream-copy falló en parte ' . $part
                . '; se reintentará recodificando: ' . $copyError->getMessage()
            );

            try {
                $this->transcodeVideoSegment($sourcePath, $out, $sourceExt, $start, $length, $part);
                $this->assertMediaOutput($out, $part);
            } catch (\Throwable $transcodeError) {
                @unlink($out);
                throw new RuntimeException(
                    'Parte ' . $part . ': fallaron copia directa y recodificación. '
                    . 'Recodificación: ' . $transcodeError->getMessage()
                    . ' | Copia directa: ' . $copyError->getMessage(),
                    0,
                    $transcodeError
                );
            }
        }
    }

    private function transcodeVideoSegment(
        string $sourcePath,
        string $out,
        string $sourceExt,
        float $start,
        float $length,
        int $part,
        ?string $trimJobId = null
    ): void {
        $encoders = [];
        if ($this->ffmpegHasEncoder('libx264')) $encoders[] = 'libx264';
        if ($this->ffmpegHasEncoder('mpeg4')) $encoders[] = 'mpeg4';

        if ($encoders === []) {
            throw new RuntimeException(
                '[DEPENDENCY_MISSING] La copia directa falló y FFmpeg no ofrece libx264 ni mpeg4 '
                . 'para recodificar la parte ' . $part . '.'
            );
        }

        $errors = [];
        foreach ($encoders as $videoEncoder) {
            @unlink($out);
            $command = [
                'ffmpeg','-hide_banner','-loglevel','warning','-nostdin','-y',
                '-fflags','+genpts',
                ...($trimJobId !== null ? ['-ss', sprintf('%.3f', $start)] : []),
                '-i',$sourcePath,
                ...($trimJobId === null ? ['-ss', sprintf('%.3f', $start)] : []),
                '-t',sprintf('%.3f',$length),
                '-map',$trimJobId === null ? '0:v:0' : '0:V:0',
                '-map',$trimJobId === null ? '0:a:0?' : '0:a?',
                '-sn','-dn',
                '-map_metadata','-1',
                '-map_chapters','-1',
                '-c:v',$videoEncoder,
            ];

            if ($videoEncoder === 'libx264') {
                $command = array_merge($command, [
                    '-preset','veryfast',
                    '-crf','18',
                    '-vf','scale=trunc(iw/2)*2:trunc(ih/2)*2,format=yuv420p',
                ]);
            } else {
                $command = array_merge($command, [
                    '-q:v','2',
                    '-vf','scale=trunc(iw/2)*2:trunc(ih/2)*2,format=yuv420p',
                ]);
            }

            if ($this->ffmpegHasEncoder('aac')) {
                $command = array_merge($command, ['-c:a','aac','-b:a','160k']);
            } else {
                $command = array_merge($command, ['-c:a','copy']);
            }

            $command = array_merge($command, [
                '-max_muxing_queue_size','4096',
                '-avoid_negative_ts',$trimJobId === null ? 'make_zero' : 'disabled',
            ]);
            if (in_array($sourceExt, ['mp4','m4v','mov'], true)) {
                $command = array_merge($command, ['-movflags','+faststart']);
            }
            $muxer = $this->outputMuxer($sourceExt, true);
            if ($muxer !== '') {
                $command = array_merge($command, ['-f',$muxer]);
            }
            if ($trimJobId !== null) {
                array_push($command, '-nostats', '-progress', 'pipe:1');
            }
            $command[] = $out;

            try {
                $this->runProcess($command, false, $trimJobId, $length);
                return;
            } catch (\Throwable $e) {
                if (str_starts_with($e->getMessage(), '[CANCELLED]')) {
                    throw $e;
                }
                $errors[] = $videoEncoder . ': ' . $e->getMessage();
                error_log(
                    '[ArcadeCloud media-worker] recodificación ' . $videoEncoder
                    . ' falló en parte ' . $part . ': ' . $e->getMessage()
                );
            }
        }

        throw new RuntimeException(
            'No se pudo recodificar la parte ' . $part . '. ' . implode(' | ', $errors)
        );
    }

    private function assertMediaOutput(string $path, int $part): void
    {
        if (!is_file($path) || (int)filesize($path) <= 0) {
            throw new RuntimeException('FFmpeg no produjo correctamente la parte ' . $part . '.');
        }

        $duration = $this->probeDuration($path);
        if (!is_finite($duration) || $duration <= 0.05) {
            throw new RuntimeException(
                'La parte ' . $part . ' fue creada pero FFprobe no la considera reproducible.'
            );
        }
    }

    private function publish(
        array $job,
        array $dest,
        string $localPath,
        string $contentType,
        array $extraMeta,
        bool $catalog = true
    ): array {
        $size = (int)filesize($localPath);
        $metadata = array_merge([
            'origin' => (string)$job['source_key'],
            'service' => 'arcadecloud-media-worker',
            'job-id' => (string)$job['job_id'],
        ], $extraMeta);

        $s3 = $this->app->s3();
        $bucket = $this->app->bucket();
        if ($job['operation'] === 'trim_video' && $size > 5 * 1024 * 1024 * 1024) {
            $body = fopen($localPath, 'rb');
            if (!$body) throw new RuntimeException('No se pudo leer el MP4 para enviarlo a S3.');
            try {
                $s3->upload($bucket, $dest['key'], $body, 'private', [
                    'params' => ['ContentType' => $contentType, 'Metadata' => $metadata],
                ]);
            } catch (\Aws\Exception\MultipartUploadException $e) {
                $upload = $e->getState()->getId();
                if (!empty($upload['UploadId'])) {
                    try {
                        $s3->abortMultipartUpload($upload);
                    } catch (\Throwable $cleanupError) {
                        error_log('[ArcadeCloud media-worker] ' . $cleanupError->getMessage());
                    }
                }
                throw $e;
            } finally {
                if (is_resource($body)) fclose($body);
            }
        } else {
            $s3->putObject([
                'Bucket' => $bucket,
                'Key' => $dest['key'],
                'SourceFile' => $localPath,
                'ACL' => 'private',
                'ContentType' => $contentType,
                'Metadata' => $metadata,
            ]);
        }

        $dbMeta = [
            'tipo' => $contentType,
            'servicio' => 'ArcadeCloud Media Worker',
            'job_id' => (string)$job['job_id'],
            'operacion' => (string)$job['operation'],
            'origen_nombre' => (string)$job['source_name'],
            'origen_encriptado' => (string)$job['source_key'],
            'destino_nombre' => $dest['name'],
            'destino_encriptado' => $dest['key'],
            'ruta' => $dest['route'],
            'tamano_bytes' => $size,
            'original_conservado' => true,
            'fecha' => date('Y-m-d'),
            'hora' => date('H:i:s'),
        ];

        $status = 'temporary';
        if ($catalog) {
            $status = isset($dest['catalog_key'])
                ? $this->generated->upsertInFolder((int)$job['user_id'], $dest['name'], $dest['catalog_key'], $size, $dbMeta, $dest['route'])
                : $this->generated->upsert((int)$job['user_id'], $dest['name'], $dest['key'], $size, $dbMeta, $dest['route']);
        }

        return [
            'name' => $dest['name'],
            'key' => $dest['key'],
            'route' => $dest['route'],
            'bytes' => $size,
            'db_status' => $status,
        ];
    }

    private function destination(array $job, int $part, string $ext, bool $withPart): array
    {
        $sourceKey = (string)$job['source_key'];
        $route = dirname($sourceKey);
        $route = $route === '.' ? '' : rtrim($route, '/') . '/';
        $physicalBase = pathinfo(basename($sourceKey), PATHINFO_FILENAME);
        $visibleBase = pathinfo((string)$job['source_name'], PATHINFO_FILENAME);
        $suffix = $withPart ? '-parte' . $part : '';

        return [
            'route' => $route,
            'key' => $route . $physicalBase . $suffix . '.' . $ext,
            'name' => $visibleBase . $suffix . '.' . $ext,
        ];
    }

    private function assertDestinationAvailable(string $key): void
    {
        try {
            $this->app->s3()->headObject([
                'Bucket' => $this->app->bucket(),
                'Key' => $key,
            ]);
            throw new RuntimeException(
                'Ya existe un archivo de salida con el mismo nombre. No se sobrescribió nada: ' . basename($key)
            );
        } catch (\Aws\Exception\AwsException $e) {
            $code = (string)$e->getAwsErrorCode();
            if ($e->getStatusCode() === 404 || in_array($code, ['NotFound','NoSuchKey'], true)) {
                return;
            }
            throw $e;
        }
    }

    private function probeDuration(string $path): float
    {
        $errors = [];

        try {
            $result = $this->runProcess([
                'ffprobe','-v','error',
                '-show_entries','format=duration',
                '-of','default=noprint_wrappers=1:nokey=1',
                $path,
            ], true);
            $duration = $this->parseDurationNumber($result);
            if ($duration > 0.0) {
                return $duration;
            }
            $errors[] = 'ffprobe devolvió duración vacía o cero';
        } catch (\Throwable $e) {
            $errors[] = 'ffprobe: ' . $e->getMessage();
        }

        try {
            $duration = $this->probeDurationWithFfmpeg($path);
            if ($duration > 0.0) {
                error_log('[ArcadeCloud media-worker] duración obtenida mediante fallback FFmpeg.');
                return $duration;
            }
            $errors[] = 'fallback FFmpeg devolvió duración cero';
        } catch (\Throwable $e) {
            $errors[] = 'fallback FFmpeg: ' . $e->getMessage();
        }

        throw new RuntimeException(
            'No se pudo determinar la duración del archivo. ' . implode(' | ', $errors)
        );
    }

    private function probeDurationWithFfmpeg(string $path): float
    {
        $result = $this->runProcess([
            'ffmpeg','-hide_banner','-loglevel','error','-nostdin','-y',
            '-fflags','+genpts',
            '-i',$path,
            '-map','0:v:0?',
            '-map','0:a:0?',
            '-c','copy',
            '-f','null','/dev/null',
            '-progress','pipe:1',
            '-nostats',
        ], true);

        $best = 0.0;
        foreach (preg_split('/\R/', $result) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') continue;

            if (str_starts_with($line, 'out_time_us=')) {
                $micros = (int)substr($line, strlen('out_time_us='));
                if ($micros > 0) {
                    $best = max($best, $micros / 1000000);
                }
                continue;
            }

            if (str_starts_with($line, 'out_time=')) {
                $seconds = $this->parseClockDuration(substr($line, strlen('out_time=')));
                if ($seconds > 0.0) {
                    $best = max($best, $seconds);
                }
            }
        }

        return $best;
    }

    private function parseDurationNumber(string $value): float
    {
        $value = trim($value);
        if ($value === '' || !is_numeric($value)) return 0.0;
        $duration = (float)$value;
        return is_finite($duration) && $duration > 0.0 ? $duration : 0.0;
    }

    private function parseClockDuration(string $value): float
    {
        $parts = explode(':', trim($value));
        if (count($parts) !== 3) return 0.0;
        if (!is_numeric($parts[0]) || !is_numeric($parts[1]) || !is_numeric($parts[2])) {
            return 0.0;
        }

        $seconds = ((float)$parts[0] * 3600)
            + ((float)$parts[1] * 60)
            + (float)$parts[2];

        return is_finite($seconds) && $seconds > 0.0 ? $seconds : 0.0;
    }

    private function runProcess(
        array $command,
        bool $capture = false,
        ?string $jobId = null,
        float $duration = 0.0
    ): string
    {
        $binary = (string)($command[0] ?? '');
        if ($binary === '') {
            throw new RuntimeException('Comando multimedia vacío.');
        }
        if (!str_contains($binary, DIRECTORY_SEPARATOR)) {
            $resolved = $this->findExecutable($binary);
            if ($resolved === null) {
                throw new RuntimeException('[DEPENDENCY_MISSING] No se encontró el ejecutable multimedia: ' . $binary . '.');
            }
            $command[0] = $resolved;
        }

        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('No se pudo iniciar FFmpeg/FFprobe.');
        }

        $stdout = '';
        $stderr = '';
        $lastStatus = null;
        $limit = 256 * 1024;
        $progressBuffer = '';
        $reported = 10;
        $nextCancellationCheck = 0;

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        try {
            while (true) {
                if ($jobId !== null && time() >= $nextCancellationCheck) {
                    $nextCancellationCheck = time() + 2;
                    $this->assertNotCancelled($jobId);
                }
                $read = [];
                if (!feof($pipes[1])) $read[] = $pipes[1];
                if (!feof($pipes[2])) $read[] = $pipes[2];

                if ($read !== []) {
                    $write = null;
                    $except = null;
                    $selected = @stream_select($read, $write, $except, 0, 200000);
                    if ($selected !== false && $selected > 0) {
                        foreach ($read as $stream) {
                            $chunk = (string)fread($stream, 8192);
                            if ($chunk === '') continue;
                            if ($stream === $pipes[1] && $jobId !== null) {
                                $lines = explode("\n", $progressBuffer . $chunk);
                                $progressBuffer = array_pop($lines);
                                foreach ($lines as $line) {
                                    if (!preg_match('/^out_time_us=(\d+)$/', trim($line), $match)) continue;
                                    $progress = 10 + (int)min(60, 60 * (int)$match[1] / 1000000 / $duration);
                                    if ($progress > $reported) {
                                        $this->jobs->progress($jobId, $progress);
                                        $reported = $progress;
                                    }
                                }
                            } elseif ($stream === $pipes[1] && strlen($stdout) < $limit) {
                                $stdout .= substr($chunk, 0, $limit - strlen($stdout));
                            } elseif ($stream === $pipes[2] && strlen($stderr) < $limit) {
                                $stderr .= substr($chunk, 0, $limit - strlen($stderr));
                            }
                        }
                    }
                } else {
                    usleep(20000);
                }

                $status = proc_get_status($process);
                $lastStatus = $status;
                if (!$status['running']) {
                    break;
                }
            }

            $tail = stream_get_contents($pipes[1]);
            if (is_string($tail) && $tail !== '' && strlen($stdout) < $limit) {
                $stdout .= substr($tail, 0, $limit - strlen($stdout));
            }
            $tail = stream_get_contents($pipes[2]);
            if (is_string($tail) && $tail !== '' && strlen($stderr) < $limit) {
                $stderr .= substr($tail, 0, $limit - strlen($stderr));
            }
        } catch (\Throwable $e) {
            proc_terminate($process, 9);
            throw $e;
        } finally {
            fclose($pipes[1]);
            fclose($pipes[2]);
            $code = proc_close($process);
        }
        if ($code === -1 && is_array($lastStatus)) {
            $observed = (int)($lastStatus['exitcode'] ?? -1);
            if ($observed >= 0) {
                $code = $observed;
            }
        }

        if ($code !== 0) {
            $detail = trim($stderr);
            if ($detail === '') {
                $detail = trim($stdout);
            }
            if ($detail === '') {
                $signaled = is_array($lastStatus) && !empty($lastStatus['signaled']);
                $signal = is_array($lastStatus) ? (int)($lastStatus['termsig'] ?? 0) : 0;
                $detail = 'sin texto de diagnóstico'
                    . ($signaled ? ' · señal=' . $signal : '')
                    . ' · stdout=' . strlen($stdout)
                    . ' bytes · stderr=' . strlen($stderr) . ' bytes';
            }
            $detail = mb_substr($detail, 0, 3200);

            if (stripos($detail, 'libmp3lame') !== false && stripos($detail, 'encoder') !== false) {
                throw new RuntimeException(
                    '[DEPENDENCY_MISSING] El FFmpeg del nodo multimedia no incluye el codificador libmp3lame requerido para crear MP3.'
                );
            }

            throw new RuntimeException(
                'FFmpeg/FFprobe falló (código ' . $code . '): ' . $detail
            );
        }

        return $capture ? $stdout : '';
    }

    private function ffmpegHasEncoder(string $encoder): bool
    {
        $output = $this->runProcess(
            ['ffmpeg','-hide_banner','-encoders'],
            true
        );
        return preg_match('/(?:^|\s)' . preg_quote($encoder, '/') . '(?:\s|$)/m', $output) === 1;
    }

    private function assertTools(): void
    {
        $missing = [];
        foreach (['ffmpeg', 'ffprobe'] as $tool) {
            if ($this->findExecutable($tool) === null) {
                $missing[] = $tool;
            }
        }

        if ($missing !== []) {
            throw new RuntimeException(
                '[DEPENDENCY_MISSING] El nodo multimedia ' . (gethostname() ?: 'worker')
                . ' necesita instalar FFmpeg/FFprobe. Faltan: ' . implode(', ', $missing)
                . '. Instala las dependencias y reinicia arcadecloud-media-worker.service.'
            );
        }
    }

    private function assertWorkerCapacity(): void
    {
        $cpu = 0;
        $cpuInfo = @file_get_contents('/proc/cpuinfo');
        if (is_string($cpuInfo) && $cpuInfo !== '') {
            preg_match_all('/^processor\s*:/m', $cpuInfo, $matches);
            $cpu = count($matches[0] ?? []);
        }

        $memoryBytes = 0;
        $memInfo = @file_get_contents('/proc/meminfo');
        if (is_string($memInfo) && preg_match('/^MemTotal:\s+(\d+)\s+kB/im', $memInfo, $match) === 1) {
            $memoryBytes = (int)$match[1] * 1024;
        }

        if ($cpu < self::MIN_VCPU || $memoryBytes < self::MIN_VISIBLE_MEMORY_BYTES) {
            $memoryGiB = $memoryBytes > 0 ? round($memoryBytes / (1024 ** 3), 1) : 0;
            throw new RuntimeException(
                '[CAPACITY_INSUFFICIENT] El nodo multimedia no cumple el mínimo soportado: '
                . self::MIN_VCPU . ' vCPU y una instancia de 8 GiB de RAM. '
                . 'Detectado: ' . $cpu . ' vCPU, ' . $memoryGiB . ' GiB visibles. '
                . 'Configura un media worker con capacidad suficiente; un nodo web pequeño no debe ejecutar este trabajo.'
            );
        }
    }

    private function logicalSourceExtension(array $job, string $operation): string
    {
        $logical = strtolower((string)pathinfo((string)($job['source_name'] ?? ''), PATHINFO_EXTENSION));
        $physical = strtolower((string)pathinfo((string)($job['source_key'] ?? ''), PATHINFO_EXTENSION));
        $ext = $logical !== '' ? $logical : $physical;

        if ($operation === 'split_video') {
            return in_array($ext, ['mp4','m4v','mov','mkv','webm','ogv','ogg'], true) ? $ext : 'mp4';
        }
        if ($operation === 'split_audio') {
            return in_array($ext, ['mp3','wav','ogg','opus','m4a','aac','flac','webm'], true) ? $ext : 'mp3';
        }
        return $ext !== '' ? $ext : 'bin';
    }

    private function outputMuxer(string $ext, bool $video): string
    {
        return match ($ext) {
            'mp4','m4v','mov' => 'mp4',
            'mkv' => 'matroska',
            'webm' => 'webm',
            'ogv','ogg' => 'ogg',
            'mp3' => 'mp3',
            'wav' => 'wav',
            'flac' => 'flac',
            'm4a' => 'mp4',
            'aac' => 'adts',
            default => '',
        };
    }

    private function assertNotCancelled(string $jobId): void
    {
        if ($jobId !== '' && $this->jobs->isCancellationRequested($jobId)) {
            throw new RuntimeException('[CANCELLED] Detención solicitada por el usuario.');
        }
    }

    private function mediaWorkerAuthorized(): bool
    {
        $value = strtolower(trim((string)(getenv('ARCADECLOUD_MEDIA_WORKER') ?: '')));
        return in_array($value, ['1','true','yes','on'], true);
    }

    private function findExecutable(string $binary): ?string
    {
        $paths = explode(PATH_SEPARATOR, (string)(getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'));
        foreach ($paths as $path) {
            $candidate = rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $binary;
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    private function assertFreeSpace(string $path, int $sourceBytes): \ArcadeCloud\Drive\System\LocalDiskAdmission
    {
        try {
            return \ArcadeCloud\Drive\System\LocalDiskAdmission::acquire(
                $path,
                \ArcadeCloud\Drive\System\LocalDiskAdmission::mediaBytes($sourceBytes)
            );
        } catch (\RuntimeException $error) {
            throw new RuntimeException('[CAPACITY_INSUFFICIENT] El nodo no tiene espacio temporal suficiente o está ocupado.', 507, $error);
        }
    }

    private function workerId(): string
    {
        $host = gethostname() ?: 'worker';
        return substr($host . '-' . getmypid(), 0, 190);
    }

    private function videoMime(string $ext): string
    {
        return match ($ext) {
            'mp4','m4v','mov' => 'video/mp4',
            'webm','mkv' => 'video/webm',
            'ogv','ogg' => 'video/ogg',
            default => 'application/octet-stream',
        };
    }

    private function audioMime(string $ext): string
    {
        return match ($ext) {
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'ogg','opus' => 'audio/ogg',
            'm4a','aac' => 'audio/aac',
            'flac' => 'audio/flac',
            'webm' => 'audio/webm',
            default => 'application/octet-stream',
        };
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) return;
        $items = scandir($dir);
        if (!is_array($items)) return;
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            if (is_dir($path)) $this->removeTree($path);
            else @unlink($path);
        }
        @rmdir($dir);
    }
}
