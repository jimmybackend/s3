<?php
declare(strict_types=1);

namespace Aws\S3\Exception {
    class S3Exception extends \RuntimeException {
        public function getStatusCode(): int { return 412; }
    }
}

namespace Aws\S3 {
    final class FixtureBody {
        private int $offset = 0;
        public function __construct(private string $data) {}
        public function read(int $bytes): string {
            $text = substr($this->data, $this->offset, $bytes);
            $this->offset += strlen($text);
            return $text;
        }
        public function close(): void {}
        public function __toString(): string { return $this->data; }
    }

    class S3Client {
        public array $requests = [];
        public string $content = '';
        public string $etag = '"initial"';
        public string $version = 'v1';
        public string $versioning = 'Enabled';
        public bool $race = false;
        public bool $raceOnPut = false;
        public ?array $lastPut = null;
        public function headObject(array $request): array {
            return ['ContentType' => 'application/sql', 'ContentLength' => strlen($this->content), 'ETag' => $this->etag, 'VersionId' => $this->version];
        }
        public function getObject(array $request): array {
            $this->requests[] = $request;
            if ($this->race) throw new Exception\S3Exception();
            if (!isset($request['Range'])) {
                return ['Body' => new FixtureBody($this->content), 'ContentLength' => strlen($this->content), 'VersionId' => $this->version];
            }
            preg_match('/^bytes=(\d+)-(\d+)$/', $request['Range'], $bounds);
            $body = substr($this->content, (int)$bounds[1], (int)$bounds[2] - (int)$bounds[1] + 1);
            return ['Body' => $body, 'ContentLength' => strlen($body), 'VersionId' => $this->version];
        }
        public function getBucketVersioning(array $request): array { return ['Status' => $this->versioning]; }
        public function getObjectTagging(array $request): array {
            return ['TagSet' => [['Key' => 'fixture', 'Value' => 'tag value']]];
        }
        public function putObject(array $request): array {
            if ($this->raceOnPut || $request['IfMatch'] !== $this->etag) throw new Exception\S3Exception();
            $body = stream_get_contents($request['Body']);
            if ($request['ContentLength'] !== strlen($body) || $request['ChecksumSHA256'] !== base64_encode(hash('sha256', $body, true))) {
                throw new \RuntimeException('Invalid upload checksum');
            }
            $this->content = $body;
            $this->etag = '"updated"';
            $this->version = 'v2';
            $this->lastPut = $request;
            return ['ETag' => $this->etag, 'VersionId' => $this->version, 'ChecksumSHA256' => $request['ChecksumSHA256']];
        }
    }
}

namespace ArcadeCloud\Drive\Aws {
    class FileRecordLocator {
        public ?int $size = null;
        public function updateSize(int $userId, int $fileId, int $size, ?string $hash = null): void { $this->size = $size; }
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
    require dirname(__DIR__) . '/src/Application/TextFileReconstruction.php';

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
    $unit = (int)($argv[1] ?? 10485760);
    $service = new TextFileService($locator, $s3, 'fake', $unit);
    putenv('ARCADECLOUD_NODE_ROLE=web');
    check(TextFileService::blockBytes() === 1048576, 'Web default 1 MiB');
    putenv('ARCADECLOUD_NODE_ROLE=media-worker');
    check(TextFileService::blockBytes() === 10485760, 'Worker default 10 MiB');
    putenv('ARCADECLOUD_TEXT_EDITOR_BLOCK_BYTES=5242880');
    check(TextFileService::blockBytes() === 5242880, 'Explicit profile override');
    putenv('ARCADECLOUD_TEXT_EDITOR_BLOCK_BYTES=1048577');
    check(TextFileService::blockBytes() === 10485760, 'Unaligned block rejected');
    putenv('ARCADECLOUD_TEXT_EDITOR_BLOCK_BYTES');
    putenv('ARCADECLOUD_NODE_ROLE');
    $tail = intdiv($unit * 63, 100);
    $key = 'test.sql';
    $s3->content = str_repeat('x', $unit - 1) . "😃" . str_repeat('y', $unit - 4)
        . "\r\n" . str_repeat('z', $unit - 3) . 'á' . str_repeat('w', $tail);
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
    $s3->content = "\xEF\xBB\xBF" . str_repeat('u', $unit - 4) . "á\r\n" . str_repeat('v', $tail);
    $original = $s3->content;
    $patch = static fn(int $start, int $end, string $text) => ['inicioByte' => $start, 'finByte' => $end, 'texto' => $text];
    $before = $s3->etag;
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch(0, 1, '')]), 422);
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch($unit, $unit, '')]), 422);
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch($unit + 2, $unit + 2, '')]), 422);
    errorCode(fn() => $service->savePatches(3, $key, $before, [$patch(4, 6, ''), $patch(5, 7, '')]), 422);
    errorCode(fn() => $service->savePatches(7, $key, $before, [$patch(4, 6, '')]), 403);
    $changes = [$patch(4, 6, '👋'), $patch($unit - 1, $unit + 3, "ñ\n"), $patch(strlen($original), strlen($original), '!')];
    $s3->versioning = 'Suspended';
    errorCode(fn() => $service->savePatches(3, $key, $before, $changes), 422);
    check($s3->content === $original, 'Suspended versioning prevents overwrite');
    $s3->versioning = 'Enabled';
    $s3->raceOnPut = true;
    errorCode(fn() => $service->savePatches(3, $key, $before, $changes), 409);
    check($s3->content === $original && $locator->size === null, 'Failure retains original and catalog');
    $s3->raceOnPut = false;
    $service->savePatches(3, $key, $before, $changes);
    $expected = substr($original, 0, 4) . '👋' . substr($original, 6, $unit - 7) . "ñ\n" . substr($original, $unit + 3) . '!';
    check(hash('sha256', $s3->content) === hash('sha256', $expected), 'Saved bytes match independent reconstruction');
    check($locator->size === strlen($expected), 'Catalog updated with actual size');
    check($s3->lastPut['Tagging'] === 'fixture=tag%20value', 'Tags retained');
    errorCode(fn() => $service->read(3, $key, 1, $s3->etag, 'auto', 'v1'), 409);
    errorCode(fn() => $service->savePatches(3, $key, $s3->etag, [$patch(strlen($expected), strlen($expected), '!')], 'v1'), 409);
    $copy = $service->savePatches(3, $key, $s3->etag, [], 'v2', static fn(string $path, int $size) =>
        ['size' => $size, 'hash' => hash_file('sha256', $path)]);
    check($copy === ['size' => strlen($expected), 'hash' => hash('sha256', $expected)], 'Copy uses reconstructed bytes');
    $saved = $s3->content;
    $s3->content .= "\xff";
    errorCode(fn() => $service->savePatches(3, $key, $s3->etag, [$patch(4, 4, 'x')]), 422);
    $s3->content = $saved;
    errorCode(fn() => $service->savePatches(3, $key, $before, $changes), 409);
    check($s3->content === $expected, 'Replaying after a lost response never applies twice');
    require dirname(__DIR__) . '/src/Application/PhpLintService.php';
    $lint = new \ArcadeCloud\Drive\Application\PhpLintService();
    check($lint->validate('fixture.php', '<?php throw new RuntimeException("paso de ejecución");')['valido'], 'PHP lint parses without running');
    check(!$lint->validate('fixture.php', "<?php \n echo ;")['valido'], 'PHP lint reports syntax errors');
    errorCode(fn() => $lint->validate('fixture.php', str_repeat(' ', 1048577)), 413);
    echo "Ranges, legacy and mixed encodings, Unicode seams, patches, SHA-256, conflicts and owner checks passed.\n";
}
