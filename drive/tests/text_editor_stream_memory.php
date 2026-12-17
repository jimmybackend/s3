<?php
declare(strict_types=1);

namespace Aws\S3 {
    final class FixtureBody
    {
        public function __construct(private mixed $stream) {}
        public function read(int $bytes): string { return fread($this->stream, $bytes); }
        public function close(): void { fclose($this->stream); }
    }

    final class S3Client
    {
        public $object;
        public int $gets = 0;
        public string $writtenHash = '';

        public function headObject(array $args): array
        {
            return ['ContentLength' => fstat($this->object)['size'], 'ContentType' => 'text/plain',
                'ETag' => '"original"', 'VersionId' => 'one'];
        }

        public function getObject(array $args): array
        {
            $this->gets++;
            $meta = $this->headObject($args);
            $stream = fopen(stream_get_meta_data($this->object)['uri'], 'rb');
            if (isset($args['Range'])) {
                preg_match('/^bytes=(\d+)-(\d+)$/', $args['Range'], $match);
                fseek($stream, (int)$match[1]);
                $body = fread($stream, (int)$match[2] - (int)$match[1] + 1);
                fclose($stream);
                return array_replace($meta, ['ContentLength' => strlen($body), 'Body' => $body]);
            }
            if (!($args['@http']['stream'] ?? false)) throw new \RuntimeException('Expected a streaming GET');
            return $meta + ['Body' => new FixtureBody($stream)];
        }

        public function getBucketVersioning(array $request): array { return ['Status' => 'Enabled']; }
        public function getObjectTagging(array $args): array { return ['TagSet' => []]; }
        public function putObject(array $args): array
        {
            if ($args['IfMatch'] !== '"original"') throw new \RuntimeException('Missing conditional write');
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $args['Body']);
            $checksum = hash_final($hash, true);
            if ($bytes !== $args['ContentLength'] || base64_encode($checksum) !== $args['ChecksumSHA256']) {
                throw new \RuntimeException('Unverified object');
            }
            $this->writtenHash = bin2hex($checksum);
            return ['ETag' => '"updated"', 'VersionId' => 'two', 'ChecksumSHA256' => base64_encode($checksum)];
        }
    }
}

namespace ArcadeCloud\Drive\Aws {
    final class FileRecordLocator
    {
        public int $writtenSize;
        public function requireReadableByKey(int $userId, string $key): array
        {
            if ($userId !== 3 || $key !== 'Data3/fixture.txt') throw new \RuntimeException('Forbidden', 403);
            return ['id_' => 75, 'Nombre' => 'fixture.txt', 'Ruta' => 'Data3/', '_key' => $key];
        }
        public function updateSize(int $userId, int $id, int $size, ?string $hash = null): void
        {
            $this->writtenSize = $size;
        }
    }
}

namespace {
    use ArcadeCloud\Drive\Application\TextFileService;
    use ArcadeCloud\Drive\Aws\FileRecordLocator;
    use Aws\S3\S3Client;

    if (PHP_SAPI !== 'cli') exit;
    foreach (['TextBlockDecoder', 'TextFileReconstruction', 'TextFileService'] as $dependency) {
        require dirname(__DIR__) . '/src/Application/' . $dependency . '.php';
    }
    $unit = 1048576;
    $profile = (int)($argv[1] ?? $unit);
    $sizes = array_slice($argv, 2) ?: [0, 1024, $unit, 5 * $unit, 10 * $unit, 50 * $unit, 100 * $unit, 500 * $unit];
    $key = 'Data3/fixture.txt';
    $pattern = str_repeat("ArcadeCloud | registro sintetico\r\n", 4096);
    foreach ($sizes as $size) {
        $size = (int)$size;
        $s3 = new S3Client();
        $s3->object = tmpfile();
        $locator = new FileRecordLocator();
        $service = new TextFileService($locator, $s3, 'fake', $profile);
        $expectedOriginal = hash_init('sha256');
        $expectedOutput = hash_init('sha256');
        $insert = "Inicio: á🙂\r\n";
        $suffix = "\nFin";
        hash_update($expectedOutput, $insert);
        for ($written = 0; $written < $size;) {
            $part = substr($pattern, 0, min(strlen($pattern), $size - $written));
            if ($written + strlen($part) === $size && !preg_match('//u', $part)) {
                $part = substr($part, 0, -1) . 'X';
            }
            fwrite($s3->object, $part);
            hash_update($expectedOriginal, $part);
            hash_update($expectedOutput, $part);
            $written += strlen($part);
        }
        hash_update($expectedOutput, $suffix);
        unset($part);
        $reconstructed = hash_init('sha256');
        memory_reset_peak_usage();
        $start = hrtime(true);
        $count = max(1, (int)ceil($size / $profile));
        for ($block = 1; $block <= $count; $block++) {
            $result = $service->read(3, $key, $block, '"original"', 'UTF-8', 'one', $profile);
            if ($result['paginacion']['soloLectura']) throw new RuntimeException('Fixture encoding error.');
            hash_update($reconstructed, $result['contenido']);
            unset($result);
        }
        $readMs = (hrtime(true) - $start) / 1e6;
        $readPeak = memory_get_peak_usage(true);
        $rangeGets = $s3->gets;
        if (hash_final($reconstructed) !== hash_final($expectedOriginal)) throw new RuntimeException('Read hash mismatch');
        memory_reset_peak_usage();
        $start = hrtime(true);
        $patches = [['inicioByte' => 0, 'finByte' => 0, 'texto' => $insert],
            ['inicioByte' => $size, 'finByte' => $size, 'texto' => $suffix]];
        $service->savePatches(3, $key, '"original"', $patches, 'one');
        $saveMs = (hrtime(true) - $start) / 1e6;
        if ($s3->writtenHash !== hash_final($expectedOutput) || $locator->writtenSize !== $size + strlen($insert . $suffix)) {
            throw new RuntimeException('Write hash/length mismatch');
        }
        printf("Bytes=%d Bloque=%d GET_range=%d Lectura_ms=%.1f Pico_PHP_lectura=%d Guardado_ms=%.1f Pico_PHP_guardado=%d\n",
            $size, $profile, $rangeGets, $readMs, $readPeak, $saveMs, memory_get_peak_usage(true));
        fclose($s3->object);
    }
}
