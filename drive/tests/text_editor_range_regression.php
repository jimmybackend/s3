<?php
declare(strict_types=1);

namespace Aws\S3\Exception {
    class S3Exception extends \RuntimeException {
        public function getStatusCode(): int { return 412; }
    }
}

namespace Aws\S3 {
    class S3Client {
        public array $requests = [];
        public string $content = '';
        public string $etag = '"initial"';
        public bool $race = false;
        public bool $raceOnPut = false;
        public ?array $lastPut = null;
        public function headObject(array $request): array {
            return ['ContentType' => 'application/sql', 'ContentLength' => strlen($this->content), 'ETag' => $this->etag];
        }
        public function getObject(array $request): array {
            $this->requests[] = $request;
            if ($this->race) throw new Exception\S3Exception();
            if (isset($request['SaveAs'])) {
                if ($request['IfMatch'] !== $this->etag) throw new Exception\S3Exception();
                file_put_contents($request['SaveAs'], $this->content);
                return [];
            }
            if (!isset($request['Range'])) return ['Body' => $this->content];
            preg_match('/^bytes=(\d+)-(\d+)$/', $request['Range'], $bounds);
            $body = substr($this->content, (int)$bounds[1], (int)$bounds[2] - (int)$bounds[1] + 1);
            return ['Body' => $body, 'ContentLength' => strlen($body)];
        }
        public function putObject(array $request): void {
            if ($this->raceOnPut || $request['IfMatch'] !== $this->etag) throw new Exception\S3Exception();
            $body = stream_get_contents($request['Body']);
            if ($request['ContentLength'] !== strlen($body) || $request['ChecksumSHA256'] !== base64_encode(hash('sha256', $body, true))) {
                throw new \RuntimeException('Invalid upload checksum');
            }
            $this->content = $body;
            $this->etag = '"updated"';
            $this->lastPut = $request;
        }
    }
}

namespace ArcadeCloud\Drive\Aws {
    class FileRecordLocator {
        public ?int $size = null;
        public function updateSize(int $userId, int $fileId, int $size): void { $this->size = $size; }
        public function requireReadableByKey(int $userId, string $key): array {
            if ($userId !== 3) throw new \RuntimeException('Denied', 403);
            return ['_key' => $key, 'Nombre' => 'test.sql', 'id_' => 42];
        }
    }
}

namespace {
    use ArcadeCloud\Drive\Application\TextFileService;
    use ArcadeCloud\Drive\Aws\FileRecordLocator;
    use Aws\S3\S3Client;

    if (PHP_SAPI !== 'cli') exit;
    require dirname(__DIR__) . '/src/Application/TextBlockDecoder.php';
    require dirname(__DIR__) . '/src/Application/TextFileService.php';

    function check(bool $condition, string $message): void {
        if (!$condition) throw new \RuntimeException($message);
    }
    function errorCode(callable $read, int $expected): void {
        try { $read(); } catch (\RuntimeException $error) {
            check($error->getCode() === $expected, $error->getMessage());
            return;
        }
        throw new \RuntimeException("Expected HTTP $expected");
    }
    $s3 = new S3Client();
    $locator = new FileRecordLocator();
    $service = new TextFileService($locator, $s3, 'fake');
    $unit = 10 * 1024 * 1024;
    $key = 'test.sql';
    $s3->content = str_repeat('x', $unit - 1) . "😃" . str_repeat('y', $unit - 4)
        . "\r\n" . str_repeat('z', $unit - 3) . 'á' . str_repeat('w', 6616514);
    $rebuilt = hash_init('sha256');
    foreach ([1, 2, 3, 4] as $page) {
        $result = $service->read(3, $key, $page, $s3->etag);
        check($result['paginacion']['total'] === 4 && $result['paginacion']['bloque'] === $page, 'Page metadata');
        check(end($s3->requests)['IfMatch'] === $s3->etag, 'S3 conditional range');
        check(strlen($result['contenido']) <= $unit + 3, 'A single block plus UTF-8 alignment');
        hash_update($rebuilt, $result['contenido']);
        if ($page === 1) check(str_ends_with($result['contenido'], '😃'), 'Emoji stays intact');
        if ($page === 2) check(str_ends_with($result['contenido'], "\r\n"), 'CRLF stays intact');
        if ($page === 3) check(str_ends_with($result['contenido'], 'á'), 'Accent stays intact');
    }
    check(hash_final($rebuilt) === hash('sha256', $s3->content), 'Reconstruction is byte-identical');
    check($service->read(3, $key, 2)['paginacion']['bloque'] === 2, 'Read backwards');
    errorCode(fn() => $service->read(3, $key, 5), 416);
    errorCode(fn() => $service->read(3, $key, 1, '"stale"'), 409);
    errorCode(fn() => $service->read(9, $key, 1), 403);
    $s3->race = true;
    errorCode(fn() => $service->read(3, $key, 1), 409);
    $s3->race = false;
    $s3->content = str_repeat('x', $unit);
    check($service->read(3, $key, 1)['paginacion']['total'] === 1, 'Exact boundary stays editable');
    $s3->content = '';
    $requests = count($s3->requests);
    check($service->read(3, $key, 1)['contenido'] === '' && count($s3->requests) === $requests, 'Empty file skips ranged GET');
    $s3->content = "ínicio\xff válido\xAC";
    $mixed = $service->read(3, $key, 1);
    check($mixed['contenido'] === 'ínicio\\xFF válido\\xAC' && $mixed['paginacion']['soloLectura'], 'Mixed UTF-8 remains readable');
    $s3->content = str_repeat('u', $unit - 1) . "á\xAC\x81 fin";
    $first = $service->read(3, $key, 1);
    $last = $service->read(3, $key, 2, $s3->etag, 'UTF-8');
    check(str_ends_with($first['contenido'], 'á') && !$first['paginacion']['soloLectura']
        && $last['contenido'] === '\\xAC\\x81 fin', 'Cross-block UTF-8 never consumes stray continuation bytes');
    $s3->content = "caf\xE9 \x80\x81";
    check($service->read(3, $key, 1, '', 'Windows-1252')['contenido'] === 'café €\\x81', 'Windows-1252');
    check($service->read(3, $key, 1, '', 'ISO-8859-1')['contenido'] === "café \u{0080}\u{0081}", 'Latin-1');
    errorCode(fn() => $service->read(3, $key, 1, '', 'invalid'), 400);
    foreach (['UTF-16LE', 'UTF-16BE', 'UTF-32LE', 'UTF-32BE'] as $encoding) {
        $utf16 = str_starts_with($encoding, 'UTF-16');
        $width = $utf16 ? 2 : 4;
        $edge = $utf16 ? '🙂' : "\r\n";
        $wide = "\u{FEFF}" . str_repeat('x', intdiv($unit, $width) - 2) . $edge . 'Después';
        $s3->content = mb_convert_encoding($wide, $encoding, 'UTF-8');
        $first = $service->read(3, $key, 1);
        $last = $service->read(3, $key, 2);
        check($first['paginacion']['codificacion'] === $encoding && $first['paginacion']['soloLectura']
            && $last['paginacion']['codificacion'] === $encoding, 'BOM detected for both pages: ' . $encoding);
        check($first['contenido'] . $last['contenido'] === $wide && str_ends_with($first['contenido'], $edge),
            'Wide character or CRLF preserved at block edge: ' . $encoding);
    }
    $s3->content = 'Legacy text';
    check($service->read(3, $key)['contenido'] === 'Legacy text' && !isset(end($s3->requests)['Range']), 'Legacy read');
    $s3->content = "\xEF\xBB\xBF" . str_repeat('u', $unit - 4) . "á\r\n" . str_repeat('v', 6600000);
    $original = $s3->content;
    $patch = static fn(int $start, int $end, string $text) => ['inicioByte' => $start, 'finByte' => $end, 'texto' => $text];
    $before = $s3->etag;
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch(0, 1, '')]), 422);
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch($unit, $unit, '')]), 422);
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch($unit + 2, $unit + 2, '')]), 422);
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch(4, 6, ''), $patch(5, 7, '')]), 422);
    errorCode(fn() => $service->savePatches(7, $key, $before, [$patch(4, 6, '')]), 403);
    $changes = [$patch(4, 6, '👋'), $patch($unit - 1, $unit + 3, "ñ\n"), $patch(strlen($original), strlen($original), '!')];
    $s3->raceOnPut = true;
    errorCode(fn() => $service->savePatches(3, $key, $before, $changes), 409);
    check($s3->content === $original && $locator->size === null, 'Failure retains original and catalog');
    $s3->raceOnPut = false;
    $service->savePatches(3, $key, $before, $changes);
    $expected = substr($original, 0, 4) . '👋' . substr($original, 6, $unit - 7) . "ñ\n" . substr($original, $unit + 3) . '!';
    check(hash('sha256', $s3->content) === hash('sha256', $expected), 'Saved bytes match independent reconstruction');
    check($locator->size === strlen($expected), 'Catalog updated with actual size');
    errorCode(fn() => $service->savePatches(3, $key, $before, $changes), 409);
    check($s3->content === $expected, 'Replaying after a lost response never applies twice');
    echo "Ranges, legacy and mixed encodings, Unicode seams, patches, SHA-256, conflicts and owner checks passed.\n";
}
