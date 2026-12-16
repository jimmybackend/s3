<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Media;

use ArcadeCloud\Drive\Aws\FileRecordLocator;
use RuntimeException;

final class MediaProcessingService
{
    private const VIDEO = ['mp4','webm','mov','avi','mkv','m4v','ogv','ogg'];
    private const AUDIO = ['mp3','wav','ogg','opus','m4a','aac','flac','amr','webm'];
    public const MAX_SOURCE_BYTES = 8 * 1024 * 1024 * 1024;

    public function __construct(
        private FileRecordLocator $locator,
        private MediaProcessingJobRepository $jobs,
        private MediaWorkerNodeService $node
    ) {
    }

    public function enqueue(int $userId, array $input): array
    {
        $key = trim((string)($input['archivo'] ?? ''));
        $operation = strtolower(trim((string)($input['operation'] ?? '')));
        if ($operation === 'join_video') {
            return $this->enqueueVideoStudio($userId, $input);
        }
        if ($key === '') throw new RuntimeException('Falta el archivo a procesar.');

        $source = $this->locator->requireReadableByKey($userId, $key);
        $ext = strtolower((string)pathinfo((string)($source['Nombre'] ?? $key), PATHINFO_EXTENSION));
        $sourceBytes = max(0, (int)($source['Tamano'] ?? 0));
        if ($sourceBytes > self::MAX_SOURCE_BYTES) {
            throw new RuntimeException('El procesamiento multimedia admite archivos de hasta 8 GB.');
        }

        $parts = max(1, (int)($input['parts'] ?? 1));
        $before = max(0, min(60, (int)($input['overlap_before'] ?? 3)));
        $after = max(0, min(60, (int)($input['overlap_after'] ?? 3)));

        $parameters = [];
        if ($operation === 'trim_video') {
            if ($ext !== 'mp4') {
                throw new RuntimeException('La exportación de segmentos requiere un MP4.');
            }
            $start = $this->segmentTime($input['start'] ?? null);
            $end = isset($input['end']) && $input['end'] !== '' ? $this->segmentTime($input['end']) : null;
            if ($end !== null && $end <= $start) {
                throw new RuntimeException('El fin debe ser posterior al inicio.');
            }
            $parameters = ['start' => $start, 'end' => $end, 'destination' => 'folder'];
            $parts = 1;
            $before = 0;
            $after = 0;
        } elseif ($operation === 'split_video') {
            if (!in_array($ext, self::VIDEO, true)) {
                throw new RuntimeException('Este archivo no es un video soportado para división.');
            }
            $this->assertParts($parts);
        } elseif ($operation === 'split_audio') {
            if (!in_array($ext, self::AUDIO, true)) {
                throw new RuntimeException('Este archivo no es un audio soportado para división.');
            }
            $this->assertParts($parts);
        } elseif ($operation === 'extract_mp3') {
            if (!in_array($ext, self::VIDEO, true)) {
                throw new RuntimeException('La extracción MP3 requiere un video soportado.');
            }
            $parts = 1;
            $before = 0;
            $after = 0;
        } else {
            throw new RuntimeException('Operación multimedia no soportada.');
        }

        $authorizedStart = $this->boolValue($input['authorize_node_start'] ?? false);
        $admitted = $this->node->admitWork(
            $userId,
            $authorizedStart,
            $sourceBytes,
            fn(): array => $this->jobs->enqueue(
                $userId,
                $source,
                $operation,
                $parts,
                $before,
                $after,
                $parameters
            )
        );
        $node = (array)$admitted['node'];
        $job = (array)$admitted['result'];

        return [
            'ok' => true,
            'job' => $job,
            'message' => 'Tarea multimedia enviada al nodo de procesamiento. El archivo original se conservará intacto.',
            'max_source_bytes' => self::MAX_SOURCE_BYTES,
            'node' => $node,
        ];
    }

    private function enqueueVideoStudio(int $userId, array $input): array
    {
        if (isset($input['visuals']) && json_decode((string)$input['visuals'],true,32,JSON_THROW_ON_ERROR)!==[]) throw new RuntimeException('El renderizado de capas multimedia aún no está habilitado.');
        $plan = VideoStudioPlan::parse($input);
        $total = 0;
        $source = null;
        $keys = [];
        foreach ($plan['keys'] as $key) {
            $record = $this->locator->requireReadableByKey($userId, $key);
            if (strtolower(pathinfo((string)$record['Nombre'], PATHINFO_EXTENSION)) !== 'mp4') {
                throw new RuntimeException('Video Studio requiere archivos MP4.');
            }
            $bytes = (int)($record['Tamano'] ?? 0);
            if ($bytes <= 0 || $bytes > VideoStudioPlan::MAX_BYTES - $total) {
                throw new RuntimeException('El proyecto admite hasta 1 GB de videos con tamaño conocido.');
            }
            $total += $bytes;
            $source ??= $record;
            $keys[] = (string)$record['_key'];
        }
        $music = $plan['music'];
        if ($music !== null) {
            $record = $this->locator->requireReadableByKey($userId,$music['key']);
            $bytes = (int)($record['Tamano'] ?? 0);
            if (!in_array(strtolower(pathinfo((string)$record['Nombre'],PATHINFO_EXTENSION)),VideoStudioPlan::MUSIC_EXTENSIONS,true) || $bytes <= 0 || $bytes > VideoStudioPlan::MAX_MUSIC_BYTES || $bytes > VideoStudioPlan::MAX_BYTES - $total) throw new RuntimeException('Pista musical no admitida.');
            $total += $bytes;
            $music['key'] = (string)$record['_key'];
        }
        $visuals=$plan['visuals'];
        foreach($visuals as &$layer){
            $record=$this->locator->requireReadableByKey($userId,$layer['key']);
            $bytes=VideoStudioVisualPlan::validateSource($layer,$record);
            if($bytes>VideoStudioPlan::MAX_BYTES-$total)throw new RuntimeException('El proyecto con capas supera 1 GB.');
            $total+=$bytes;
            $layer['key']=(string)$record['_key'];
        }
        unset($layer);
        $parameters = ['visuals'=>$visuals,'texts'=>$plan['texts'],'quality'=>$plan['quality'],'music'=>$music,'keys' => $keys, 'edits' => $plan['edits'], 'transition' => $plan['transition'], 'seconds' => $plan['seconds']];
        $admitted = $this->node->admitWork(
            $userId,
            $this->boolValue($input['authorize_node_start'] ?? false),
            $total,
            fn(): array => $this->jobs->enqueue($userId, $source, 'join_video', 1, 0, 0, $parameters)
        );
        return [
            'ok' => true,
            'job' => $admitted['result'],
            'node' => $admitted['node'],
            'message' => 'Proyecto enviado al nodo multimedia. Los originales se conservarán intactos.',
        ];
    }

    public function recent(int $userId): array
    {
        return ['ok' => true, 'jobs' => $this->jobs->recentForUser($userId)];
    }

    private function segmentTime(mixed $value): float
    {
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || (float)$value > 100000000) {
            throw new RuntimeException('Indica un tiempo válido para el segmento.');
        }
        return round((float)$value, 3);
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) return $value;
        return in_array(strtolower(trim((string)$value)), ['1','true','yes','on','si','sí'], true);
    }

    private function assertParts(int $parts): void
    {
        if ($parts < 2 || $parts > 50) {
            throw new RuntimeException('La cantidad de partes debe estar entre 2 y 50.');
        }
    }
}
