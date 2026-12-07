<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Aws\FileRecordLocator;
use Aws\S3\S3Client;
use ArcadeCloud\Drive\System\LocalDiskAdmission;
use ArcadeCloud\Drive\System\ZipWorkDirectory;
use RuntimeException;
use ZipArchive;

final class ZipDownloadService
{
    public function __construct(
        private FileRecordLocator $locator,
        private S3Client $s3,
        private string $bucket
    ) {
    }

    public function create(int $userId, array $keys): TemporaryZip
    {
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys))));
        if (!$keys) throw new RuntimeException('No hay archivos seleccionados.');
        if (count($keys) > 1000) throw new RuntimeException('Selecciona hasta 1000 archivos por ZIP.', 400);
        $files = []; $sourceBytes = 0;
        foreach ($keys as $requestedKey) {
            $row = $this->locator->requireReadableByKey($userId, $requestedKey);
            $realKey = (string)$row['_key'];
            if ($realKey === '' || str_ends_with($realKey, '/')) continue;
            $head = $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $realKey]);
            $size = filter_var($head['ContentLength'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            $etag = (string)($head['ETag'] ?? '');
            if ($size === false || $etag === '' || $size > PHP_INT_MAX - $sourceBytes) {
                throw new RuntimeException('No se pudo verificar el tamaño de los archivos.', 507);
            }
            $sourceBytes += $size;
            $files[] = [$row, $realKey, $size, $etag];
        }
        if (!$files) throw new RuntimeException('No hay archivos disponibles.', 400);
        $directory = sys_get_temp_dir();
        $lease = LocalDiskAdmission::acquire($directory, LocalDiskAdmission::requiredBytes($sourceBytes, count($files)));
        $workspace = null; $zip = null;
        $temps = []; $seen = []; $opened = false;
        try {
            $workspace = ZipWorkDirectory::create($directory);
            $directory = $workspace->path;
            $zipPath = $directory . DIRECTORY_SEPARATOR . 'drive_zip_' . bin2hex(random_bytes(16)) . '.zip';
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('No se pudo crear el ZIP.');
            }
            $opened = true;
            foreach ($files as [$row, $realKey, $size, $etag]) {
                $entry = $this->uniqueName((string)($row['Nombre'] ?? basename($realKey)), $realKey, $seen);
                $tmp = $directory . DIRECTORY_SEPARATOR . 'drive_s3_' . bin2hex(random_bytes(16));
                $temps[] = $tmp;
                $this->s3->getObject(['Bucket'=>$this->bucket,'Key'=>$realKey,'IfMatch'=>$etag,'SaveAs'=>$tmp]);
                clearstatcache(true, $tmp);
                if (filesize($tmp) !== $size || !$zip->addFile($tmp, $entry)) throw new RuntimeException('No se pudo verificar o agregar un archivo al ZIP.');
            }
            $closed = $zip->close(); $opened = false;
            if (!$closed) throw new RuntimeException('No se pudo finalizar el ZIP.');
            return new TemporaryZip($zipPath, 'archivos_'.date('Ymd_His').'.zip', $temps, $lease, $workspace);
        } catch (\Throwable $error) {
            if ($opened) { try { $zip->close(); } catch (\Throwable) {} }
            $workspace?->cleanup();
            $lease->release();
            throw $error;
        }
    }

    private function uniqueName(string $visible, string $realKey, array &$seen): string
    {
        $ext = strtolower((string)pathinfo($realKey, PATHINFO_EXTENSION));
        $suffix = $ext !== '' ? '.'.$ext : '';
        $base = preg_replace('/\.[^.]+$/', '', $visible) ?: $visible;
        $base = trim((string)preg_replace('/[\/\\\\\x00-\x1F\x7F]/', '-', $base));
        if ($base === '') $base='archivo';
        $candidate=$base.$suffix; $n=2;
        while (isset($seen[strtolower($candidate)])) $candidate=$base.' ('.$n++.')'.$suffix;
        $seen[strtolower($candidate)]=true;
        return $candidate;
    }
}
