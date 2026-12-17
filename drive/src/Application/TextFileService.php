<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Aws\FileRecordLocator;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use RuntimeException;

final class TextFileService
{
    private const SMALL_BLOCK_BYTES = 1048576;
    private const LEGACY_BLOCK_BYTES = 10485760;
    private const MAX_PUT_BYTES = 5_000_000_000;

    private const EDITABLE_EXTENSIONS = [
        'txt','srt','vtt','md','markdown','html','htm','css','js','mjs','php','phtml','py',
        'json','csv','sql','jas','xml','yaml','yml','ini','cfg','conf','log','text','ts','tsx','jsx',
        'cjs','sh','bash','zsh','inc','toml','jsonl','tsv','rb','go','rs','c','h','cpp','hpp','scss','less','vue'
    ];

    public function __construct(
        private FileRecordLocator $locator,
        private S3Client $s3,
        private string $bucket,
        private ?int $configuredBlockBytes = null
    ) {
    }

    public static function supports(string $name): bool
    {
        $base = strtolower(basename($name));
        return in_array($base, ['dockerfile', 'makefile', '.gitignore'], true)
            || in_array(pathinfo($base, PATHINFO_EXTENSION), self::EDITABLE_EXTENSIONS, true);
    }

    public static function blockBytes(): int
    {
        $explicit = filter_var(getenv('ARCADECLOUD_TEXT_EDITOR_BLOCK_BYTES'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => self::SMALL_BLOCK_BYTES, 'max_range' => self::LEGACY_BLOCK_BYTES],
        ]);
        if ($explicit !== false && $explicit % 4 === 0) return $explicit;
        $role = strtolower(trim((string)(getenv('ARCADECLOUD_NODE_ROLE') ?: 'web')));
        return $role === 'web' ? self::SMALL_BLOCK_BYTES : self::LEGACY_BLOCK_BYTES;
    }

    public function read(int $userId, string $key, ?int $page = null, string $expectedEtag = '', string $encoding = 'auto', ?string $expectedVersion = null, ?int $expectedBlockBytes = null): array
    {
        $key = $this->validateKey($key);
        $file = $this->locator->requireReadableByKey($userId, $key);
        $realKey = (string)$file['_key'];
        $name = (string)$file['Nombre'];
        $this->assertEditable($name);

        $head = $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $realKey]);
        $contentType = isset($head['ContentType']) ? (string)$head['ContentType'] : null;
        if (!$this->isTextLikeByName($name) && !$this->isTextLikeContentType($contentType)) {
            throw new RuntimeException('Este archivo no parece ser de texto editable.');
        }

        $data = [
            'id' => (int)$file['id_'],
            'nombre' => $name,
            'key_s3' => $realKey,
            'contentType' => $contentType,
            'lenguaje' => $this->detectLanguage($name),
        ];

        $request = ['Bucket' => $this->bucket, 'Key' => $realKey];
        $size = (int)$head['ContentLength'];
        $version = (string)($head['VersionId'] ?? '');
        $blockBytes = $this->configuredBlockBytes ?? self::blockBytes();
        if ($page === null) {
            if ($size > $blockBytes) {
                throw new RuntimeException('Usa la lectura por bloques para este archivo.', 413);
            }
            $object = $this->s3->getObject($request + ['IfMatch' => (string)$head['ETag'], '@http' => ['decode_content' => false]]);
            if ((int)$object['ContentLength'] !== $size || (string)($object['VersionId'] ?? '') !== $version) {
                throw new RuntimeException('La versión del archivo cambió durante la lectura.', 409);
            }
            $data['contenido'] = (string)$object['Body'];
            return $data;
        }

        $pageCount = intdiv(max(0, $size - 1), $blockBytes) + 1;
        $etag = (string)$head['ETag'];
        if (($expectedEtag !== '' && $etag !== $expectedEtag)
            || ($expectedVersion !== null && $expectedVersion !== $version)
            || ($expectedBlockBytes !== null && $expectedBlockBytes !== $blockBytes)) {
            throw new RuntimeException('El archivo cambió. Vuelve a abrirlo para continuar.', 409);
        }
        if ($page < 1 || $page > $pageCount) {
            throw new RuntimeException('El bloque solicitado no existe.', 416);
        }

        [$content, $start, $end, $detected, $readOnly] = $this->readPage($request, $etag, $size, $page, $blockBytes, $contentType, $encoding, $version);
        $data['ruta'] = (string)($file['Ruta'] ?? '');
        $data['paginacion'] = [
            'bloque' => $page, 'total' => $pageCount, 'etag' => $etag, 'inicioByte' => $start,
            'finByte' => $end, 'bytes' => $size, 'bytesBloque' => $blockBytes, 'versionId' => $version,
            'codificacion' => $detected, 'soloLectura' => $readOnly || !empty($head['ContentEncoding']),
        ];
        $data['contenido'] = $content;
        return $data;
    }

    private function readPage(array $request, string $etag, int $size, int $page, int $blockBytes, ?string $contentType, string $encoding, ?string $version = null): array
    {
        if ($size === 0) {
            $detected = TextBlockDecoder::resolve($encoding, $contentType, '');
            return ['', 0, 0, $detected, $detected !== 'UTF-8'];
        }

        $start = ($page - 1) * $blockBytes;
        $end = min($size, $start + $blockBytes);
        // Include neighboring code units for UTF-8/16/32 and CRLF at the seam.
        $rangeStart = max(0, $start - 4);
        $rangeEnd = min($size - 1, $end + 3);
        $automatic = $encoding === '' || $encoding === 'auto';
        $prefix = $automatic && $page > 1 ? $this->readRange($request, $etag, 0, min(3, $size - 1), $version) : '';
        $bytes = $this->readRange($request, $etag, $rangeStart, $rangeEnd, $version);
        $detected = TextBlockDecoder::resolve($encoding, $contentType, $page === 1 ? substr($bytes, 0, 4) : $prefix);
        [$content, $offset, $readOnly, $endOffset] = TextBlockDecoder::slice($bytes, $start - $rangeStart, $end - $rangeStart, $detected);
        return [$content, $rangeStart + $offset, $rangeStart + $endOffset, $detected, $readOnly];
    }

    private function readRange(array $request, string $etag, int $rangeStart, int $rangeEnd, ?string $version = null): string
    {
        try {
            $object = $this->s3->getObject($request + [
                'Range' => "bytes={$rangeStart}-{$rangeEnd}",
                'IfMatch' => $etag,
                '@http' => ['decode_content' => false],
            ]);
        } catch (S3Exception $error) {
            if (in_array($error->getStatusCode(), [404, 412], true)) {
                throw new RuntimeException('El archivo cambió. Vuelve a abrirlo para continuar.', 409, $error);
            }
            throw $error;
        }

        if ($version !== null && $version !== (string)($object['VersionId'] ?? '')) {
            throw new RuntimeException('La versión del archivo cambió durante la lectura.', 409);
        }
        if ((int)$object['ContentLength'] !== $rangeEnd - $rangeStart + 1) {
            throw new RuntimeException('El almacenamiento no devolvió el bloque solicitado.');
        }
        return (string)$object['Body'];
    }

    public function savePatches(
        int $userId, string $key, string $etag, array $patches, ?string $expectedVersion = null, ?callable $publishCopy = null, ?callable $assertUpload = null
    ): array
    {
        $key = $this->validateKey($key);
        $file = $this->locator->requireReadableByKey($userId, $key);
        $this->assertEditable((string)$file['Nombre']);
        $request = ['Bucket' => $this->bucket, 'Key' => (string)$file['_key']];
        $head = $this->s3->headObject($request);
        $matches = $etag !== '' && $etag === (string)$head['ETag']
            && ($expectedVersion === null || $expectedVersion === (string)($head['VersionId'] ?? ''));
        if (!$matches && $publishCopy !== null && $expectedVersion !== null
            && $expectedVersion !== '' && $expectedVersion !== 'null') {
            // The catalog authorized this particular key before accepting a version of it.
            if (strlen($expectedVersion) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $expectedVersion)) {
                throw new RuntimeException('Identificador de versión inválido.', 422);
            }
            $request['VersionId'] = $expectedVersion;
            $head = $this->s3->headObject($request);
            $matches = $etag !== '' && $etag === (string)$head['ETag'] && $expectedVersion === (string)($head['VersionId'] ?? '');
        }
        if (!$matches) {
            throw new RuntimeException('El archivo cambió. Se conservaron tus cambios en esta pestaña.', 409);
        }

        if ($publishCopy === null && ($this->s3->getBucketVersioning(['Bucket' => $this->bucket])['Status'] ?? '') !== 'Enabled') {
            throw new RuntimeException('El bucket requiere versionado activo para guardar sobre el original. Usa Guardar como.', 422);
        }
        if (!empty($head['ContentEncoding'])) {
            throw new RuntimeException('El objeto tiene una codificación de transporte. Está disponible para solo lectura.', 422);
        }
        $size = (int)$head['ContentLength'];
        $resultSize = $size;
        $previousEnd = 0;
        foreach ($patches as $patch) {
            $start = $patch['inicioByte'] ?? null;
            $end = $patch['finByte'] ?? null;
            $text = $patch['texto'] ?? null;
            if (!is_int($start) || !is_int($end) || $start < $previousEnd || $end < $start || $end > $size
                || !is_string($text) || preg_match('//u', $text) !== 1) {
                throw new RuntimeException('Los cambios contienen un rango inválido.', 422);
            }
            $previousEnd = $end;
            $resultSize += strlen($text) - ($end - $start);
        }
        if ($resultSize > self::MAX_PUT_BYTES || $size > self::MAX_PUT_BYTES) {
            throw new RuntimeException('El guardado por rangos admite archivos de hasta 5 GB.', 413);
        }
        $free = disk_free_space(sys_get_temp_dir());
        if ($free === false || $free < $resultSize + 64 * 1024 * 1024) {
            throw new RuntimeException('El servidor no tiene espacio temporal suficiente para guardar el archivo.', 507);
        }

        $output = tmpfile();
        $source = null;
        try {
            if ($output === false) {
                throw new RuntimeException('No se pudo preparar el guardado temporal.');
            }
            $object = $this->s3->getObject($request + [
                'IfMatch' => $etag,
                '@http' => ['stream' => true, 'decode_content' => false, 'timeout' => 90, 'read_timeout' => 15],
            ]);
            $source = $object['Body'];
            if ((int)$object['ContentLength'] !== $size
                || (string)($object['VersionId'] ?? '') !== (string)($head['VersionId'] ?? '')) {
                throw new RuntimeException('La versión del original cambió durante el guardado.', 409);
            }
            TextFileReconstruction::write($source, $output, $size, $head['ContentType'] ?? null, $patches);
            if (ftell($output) !== $resultSize || !rewind($output)) {
                throw new RuntimeException('El archivo reconstruido tiene un tamaño inesperado.');
            }
            if ($publishCopy !== null) {
                return $publishCopy(stream_get_meta_data($output)['uri'], $resultSize);
            }
            $hash = hash_init('sha256');
            if (hash_update_stream($hash, $output) !== $resultSize || !rewind($output)) {
                throw new RuntimeException('No se pudo verificar el archivo reconstruido.');
            }
            $sha256 = hash_final($hash, true);
            if ($assertUpload !== null) $assertUpload(bin2hex($sha256));
            $tagsRequest = $request;
            if (!empty($head['VersionId']) && $head['VersionId'] !== 'null') $tagsRequest['VersionId'] = $head['VersionId'];
            $tags = [];
            foreach ($this->s3->getObjectTagging($tagsRequest)['TagSet'] ?? [] as $tag) {
                $tags[$tag['Key']] = $tag['Value'];
            }
            $upload = $request + [
                'IfMatch' => $etag,
                'Body' => $output,
                'ContentLength' => $resultSize,
                'ChecksumSHA256' => base64_encode($sha256),
                '@retries' => 0,
                '@http' => ['timeout' => 120],
                'ContentType' => $head['ContentType'] ?? self::contentTypeForName((string)$file['Nombre']),
            ];
            foreach (['Metadata', 'CacheControl', 'ContentDisposition', 'ContentEncoding', 'ContentLanguage',
                'Expires', 'StorageClass', 'ServerSideEncryption', 'SSEKMSKeyId', 'BucketKeyEnabled'] as $property) {
                if (isset($head[$property])) $upload[$property] = $head[$property];
            }
            if (isset($upload['Metadata']['arcadecloud-sha256'])) {
                $upload['Metadata']['arcadecloud-sha256'] = bin2hex($sha256);
            }
            if ($tags !== []) $upload['Tagging'] = http_build_query($tags, '', '&', PHP_QUERY_RFC3986);
            $written = $this->s3->putObject($upload);
            if (empty($written['ETag']) || empty($written['VersionId']) || $written['VersionId'] === 'null'
                || ($written['ChecksumSHA256'] ?? null) !== $upload['ChecksumSHA256']) {
                throw new RuntimeException('S3 no confirmó la huella y la nueva versión. Revisa la versión actual antes de reintentar.');
            }
        } catch (S3Exception $error) {
            if (in_array($error->getStatusCode(), [404, 409, 412], true)) {
                throw new RuntimeException('El archivo cambió. Se conservaron tus cambios en esta pestaña.', 409, $error);
            }
            throw $error;
        } finally {
            if ($source !== null) $source->close();
            if (is_resource($output)) fclose($output);
        }

        $result = ['estado' => 'actualizado', 'id' => (int)$file['id_'], 'key_s3' => (string)$file['_key'],
            'ruta' => (string)($file['Ruta'] ?? ''), 'bytes' => $resultSize,
            'etag' => (string)$written['ETag'], 'versionId' => (string)($written['VersionId'] ?? '')];
        try {
            $this->locator->updateSize($userId, (int)$file['id_'], $resultSize, bin2hex($sha256));
        } catch (\Throwable $error) {
            error_log('Text editor: no se pudo actualizar el tamaño del archivo ' . (int)$file['id_']);
            $result['aviso'] = 'Archivo guardado. El tamaño del catálogo está pendiente de sincronizar.';
        }
        return $result;
    }

    public function versions(int $userId, string $key): array
    {
        $file = $this->locator->requireReadableByKey($userId, $this->validateKey($key));
        $this->assertEditable((string)$file['Nombre']);
        $key = (string)$file['_key'];
        $result = $this->s3->listObjectVersions(['Bucket' => $this->bucket, 'Prefix' => $key, 'MaxKeys' => 50]);
        $versions = [];
        foreach ($result['Versions'] ?? [] as $entry) {
            if ($entry['Key'] !== $key) continue;
            $versions[] = ['fecha' => $entry['LastModified']->format(DATE_ATOM), 'bytes' => (int)$entry['Size'],
                'etag' => (string)$entry['ETag'], 'version' => (string)$entry['VersionId'], 'actual' => (bool)$entry['IsLatest']];
        }
        return ['versiones' => $versions, 'truncado' => (bool)($result['IsTruncated'] ?? false)];
    }

    public function versionText(int $userId, string $key, string $version): string
    {
        $file = $this->locator->requireReadableByKey($userId, $this->validateKey($key));
        $this->assertEditable((string)$file['Nombre']);
        if ($version === '' || strlen($version) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $version)) {
            throw new RuntimeException('Identificador de versión inválido.', 422);
        }
        $request = ['Bucket' => $this->bucket, 'Key' => (string)$file['_key'], 'VersionId' => $version];
        $head = $this->s3->headObject($request);
        $size = (int)$head['ContentLength'];
        if ($size > 262144 || !empty($head['ContentEncoding'])) {
            throw new RuntimeException('El visor de diferencias admite versiones de texto de hasta 256 KiB.', 413);
        }
        [$content, , , , $readOnly] = $this->readPage(
            $request, (string)$head['ETag'], $size, 1, 262144, $head['ContentType'] ?? null, 'auto', $version
        );
        if ($readOnly) throw new RuntimeException('La versión usa una codificación incompatible con el visor de diferencias.', 422);
        return $content;
    }

    public function save(int $userId, string $key, string $content, string $etag, ?callable $assertUpload = null): array
    {
        if (strlen($content) > self::SMALL_BLOCK_BYTES || preg_match('//u', $content) !== 1) {
            throw new RuntimeException('Usa el guardado por bloques para este archivo.', 413);
        }
        $original = $this->read($userId, $key, 1, $etag);
        $page = $original['paginacion'];
        if ($page['soloLectura'] || $page['total'] !== 1) {
            throw new RuntimeException('Usa el guardado por bloques para este archivo.', 422);
        }
        $bom = "\xEF\xBB\xBF";
        $start = str_starts_with($original['contenido'], $bom) ? 3 : 0;
        if ($start && str_starts_with($content, $bom)) $content = substr($content, 3);
        return $this->savePatches($userId, $key, $etag, [
            ['inicioByte' => $start, 'finByte' => $page['bytes'], 'texto' => $content],
        ], $page['versionId'], assertUpload: $assertUpload);
    }

    private function validateKey(string $key): string
    {
        if ($key === '' || strlen($key) > 1024 || str_starts_with($key, '/')
            || str_contains($key, '\\') || str_contains($key, '//') || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f\x7f]~', $key)) {
            throw new RuntimeException('Clave de archivo inválida.', 400);
        }
        return $key;
    }

    private function assertEditable(string $name): void
    {
        if (!self::supports($name)) {
            throw new RuntimeException('El tipo de archivo no es editable como texto.', 422);
        }
    }

    public static function contentTypeForName(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'json' => 'application/json; charset=utf-8',
            'html', 'htm' => 'text/html; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'js', 'mjs', 'cjs', 'jas' => 'application/javascript; charset=utf-8',
            'md' => 'text/markdown; charset=utf-8',
            'csv' => 'text/csv; charset=utf-8',
            'xml' => 'application/xml; charset=utf-8',
            'yml', 'yaml' => 'text/yaml; charset=utf-8',
            default => 'text/plain; charset=utf-8',
        };
    }

    private function isTextLikeContentType(?string $type): bool
    {
        $type = strtolower(trim((string)$type));
        if ($type === '') return false;
        return str_starts_with($type, 'text/')
            || str_starts_with($type, 'application/json')
            || str_starts_with($type, 'application/xml')
            || str_starts_with($type, 'application/javascript')
            || str_starts_with($type, 'application/x-javascript')
            || str_starts_with($type, 'application/sql')
            || str_starts_with($type, 'application/x-httpd-php')
            || str_starts_with($type, 'application/x-sh')
            || str_starts_with($type, 'application/x-yaml');
    }

    private function isTextLikeByName(string $name): bool
    {
        $base = strtolower(basename(str_replace('\\', '/', trim($name))));
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        if (in_array($base, ['dockerfile','makefile','.env','.gitignore','.htaccess','readme','readme.md','readme.txt'], true)) return true;
        return in_array($ext, [
            'txt','text','log','md','markdown','rst','ini','conf','config','cfg','env','csv','tsv','json','jsonl','xml','yaml','yml','toml','properties','sql',
            'html','htm','css','scss','sass','less','js','mjs','cjs','jas','ts','tsx','jsx','php','phtml','inc','phar','py','rb','java','kt','kts','groovy',
            'scala','lua','pl','pm','r','dart','go','rs','swift','c','h','cpp','hpp','cc','hh','cxx','hxx','cs','vb','sh','bash','zsh','fish','bat','cmd','ps1',
            'srt','vtt','ass','ssa','vue','astro','twig','blade','latte','mustache'
        ], true);
    }

    private function detectLanguage(string $name): string
    {
        $base = strtolower(basename(str_replace('\\', '/', trim($name))));
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        $map = [
            'txt'=>'plaintext','text'=>'plaintext','log'=>'plaintext','md'=>'markdown','markdown'=>'markdown','html'=>'html','htm'=>'html','css'=>'css','scss'=>'scss',
            'less'=>'less','js'=>'javascript','mjs'=>'javascript','cjs'=>'javascript','jas'=>'javascript','jsx'=>'javascript','ts'=>'typescript','tsx'=>'typescript',
            'json'=>'json','jsonl'=>'json','xml'=>'xml','yaml'=>'yaml','yml'=>'yaml','toml'=>'ini','ini'=>'ini','conf'=>'ini','cfg'=>'ini','php'=>'php','phtml'=>'php',
            'inc'=>'php','py'=>'python','rb'=>'ruby','java'=>'java','c'=>'c','h'=>'c','cpp'=>'cpp','hpp'=>'cpp','cs'=>'csharp','go'=>'go','rs'=>'rust','swift'=>'swift',
            'kt'=>'kotlin','kts'=>'kotlin','sh'=>'shell','bash'=>'shell','zsh'=>'shell','bat'=>'bat','cmd'=>'bat','ps1'=>'powershell','sql'=>'sql','csv'=>'plaintext',
            'tsv'=>'plaintext','srt'=>'plaintext','vtt'=>'plaintext','vue'=>'html'
        ];
        if ($base === 'dockerfile') return 'dockerfile';
        if ($base === 'makefile') return 'makefile';
        if (in_array($base, ['.env','.gitignore','.htaccess'], true)) return 'shell';
        return $map[$ext] ?? 'plaintext';
    }
}
