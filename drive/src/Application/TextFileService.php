<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Aws\FileRecordLocator;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use RuntimeException;

final class TextFileService
{
    private const PAGE_BYTES = 10 * 1024 * 1024;
    private const MAX_PUT_BYTES = 5_000_000_000;

    private const EDITABLE_EXTENSIONS = [
        'txt','srt','vtt','md','markdown','html','htm','css','js','mjs','php','phtml','py',
        'json','csv','sql','jas','xml','yaml','yml','ini','cfg','conf','log'
    ];

    public function __construct(
        private FileRecordLocator $locator,
        private S3Client $s3,
        private string $bucket
    ) {
    }

    public function read(int $userId, string $key, ?int $page = null, string $expectedEtag = '', string $encoding = 'auto'): array
    {
        $key = $this->validateKey($key);
        $this->assertEditable($key);
        $file = $this->locator->requireReadableByKey($userId, $key);
        $realKey = (string)$file['_key'];
        $name = (string)$file['Nombre'];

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
        if ($page === null) {
            $data['contenido'] = (string)$this->s3->getObject($request)['Body'];
            return $data;
        }

        $size = (int)$head['ContentLength'];
        $pageCount = intdiv(max(0, $size - 1), self::PAGE_BYTES) + 1;
        $etag = (string)$head['ETag'];
        if ($expectedEtag !== '' && $etag !== $expectedEtag) {
            throw new RuntimeException('El archivo cambió. Vuelve a abrirlo para continuar.', 409);
        }
        if ($page < 1 || $page > $pageCount) {
            throw new RuntimeException('El bloque solicitado no existe.', 416);
        }

        [$content, $start, $detected, $readOnly] = $this->readPage($request, $etag, $size, $page, $contentType, $encoding);
        $data['paginacion'] = [
            'bloque' => $page, 'total' => $pageCount, 'etag' => $etag, 'inicioByte' => $start,
            'codificacion' => $detected, 'soloLectura' => $readOnly,
        ];
        $data['contenido'] = $content;
        return $data;
    }

    private function readPage(array $request, string $etag, int $size, int $page, ?string $contentType, string $encoding): array
    {
        if ($size === 0) {
            $detected = TextBlockDecoder::resolve($encoding, $contentType, '');
            return ['', 0, $detected, $detected !== 'UTF-8'];
        }

        $start = ($page - 1) * self::PAGE_BYTES;
        $end = min($size, $start + self::PAGE_BYTES);
        // Include neighboring code units for UTF-8/16/32 and CRLF at the seam.
        $rangeStart = max(0, $start - 4);
        $rangeEnd = min($size - 1, $end + 3);
        $automatic = $encoding === '' || $encoding === 'auto';
        $prefix = $automatic && $page > 1 ? $this->readRange($request, $etag, 0, min(3, $size - 1)) : '';
        $bytes = $this->readRange($request, $etag, $rangeStart, $rangeEnd);
        $detected = TextBlockDecoder::resolve($encoding, $contentType, $page === 1 ? substr($bytes, 0, 4) : $prefix);
        [$content, $offset, $readOnly] = TextBlockDecoder::slice($bytes, $start - $rangeStart, $end - $rangeStart, $detected);
        return [$content, $rangeStart + $offset, $detected, $readOnly];
    }

    private function readRange(array $request, string $etag, int $rangeStart, int $rangeEnd): string
    {
        try {
            $object = $this->s3->getObject($request + [
                'Range' => "bytes={$rangeStart}-{$rangeEnd}",
                'IfMatch' => $etag,
            ]);
        } catch (S3Exception $error) {
            if ($error->getStatusCode() === 412) {
                throw new RuntimeException('El archivo cambió. Vuelve a abrirlo para continuar.', 409, $error);
            }
            throw $error;
        }

        if ((int)$object['ContentLength'] !== $rangeEnd - $rangeStart + 1) {
            throw new RuntimeException('El almacenamiento no devolvió el bloque solicitado.');
        }
        return (string)$object['Body'];
    }

    public function savePatches(int $userId, string $key, string $etag, array $patches): array
    {
        $key = $this->validateKey($key);
        $this->assertEditable($key);
        $file = $this->locator->requireReadableByKey($userId, $key);
        $request = ['Bucket' => $this->bucket, 'Key' => (string)$file['_key']];
        $head = $this->s3->headObject($request);
        if ($etag === '' || $etag !== (string)$head['ETag']) {
            throw new RuntimeException('El archivo cambió. Se conservaron tus cambios en esta pestaña.', 409);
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
        if ($free === false || $free < $size + $resultSize) {
            throw new RuntimeException('El servidor no tiene espacio temporal suficiente para guardar el archivo.', 507);
        }

        $source = tmpfile();
        $output = tmpfile();
        try {
            if ($source === false || $output === false) {
                throw new RuntimeException('No se pudo preparar el guardado temporal.');
            }
            $this->s3->getObject($request + ['IfMatch' => $etag, 'SaveAs' => stream_get_meta_data($source)['uri']]);
            if (fstat($source)['size'] !== $size) {
                throw new RuntimeException('No se pudo verificar el tamaño del original.');
            }
            $bom = fread($source, 3) === "\xEF\xBB\xBF";
            $cursor = 0;
            foreach ($patches as $patch) {
                $start = $patch['inicioByte'];
                $end = $patch['finByte'];
                if (($bom && $start < 3) || !$this->isTextBoundary($source, $start, $size)
                    || !$this->isTextBoundary($source, $end, $size)) {
                    throw new RuntimeException('Un cambio divide un carácter, un salto de línea o la marca UTF-8.', 422);
                }
                $this->copyRange($source, $output, $cursor, $start);
                if (fwrite($output, $patch['texto']) !== strlen($patch['texto'])) {
                    throw new RuntimeException('No se pudo escribir el cambio en el archivo temporal.');
                }
                $cursor = $end;
            }
            $this->copyRange($source, $output, $cursor, $size);
            if (ftell($output) !== $resultSize || !rewind($output)) {
                throw new RuntimeException('El archivo reconstruido tiene un tamaño inesperado.');
            }
            $hash = hash_init('sha256');
            if (hash_update_stream($hash, $output) !== $resultSize || !rewind($output)) {
                throw new RuntimeException('No se pudo verificar el archivo reconstruido.');
            }
            $upload = $request + [
                'IfMatch' => $etag,
                'Body' => $output,
                'ContentLength' => $resultSize,
                'ChecksumSHA256' => base64_encode(hash_final($hash, true)),
                'ContentType' => $head['ContentType'] ?? $this->contentTypeForName((string)$file['Nombre']),
            ];
            foreach (['Metadata', 'CacheControl', 'ContentDisposition', 'ContentEncoding', 'ContentLanguage',
                'Expires', 'StorageClass', 'ServerSideEncryption', 'SSEKMSKeyId', 'BucketKeyEnabled'] as $property) {
                if (isset($head[$property])) $upload[$property] = $head[$property];
            }
            $this->s3->putObject($upload);
        } catch (S3Exception $error) {
            if (in_array($error->getStatusCode(), [409, 412], true)) {
                throw new RuntimeException('El archivo cambió. Se conservaron tus cambios en esta pestaña.', 409, $error);
            }
            throw $error;
        } finally {
            if (is_resource($source)) fclose($source);
            if (is_resource($output)) fclose($output);
        }

        $result = ['estado' => 'actualizado'];
        try {
            $this->locator->updateSize($userId, (int)$file['id_'], $resultSize);
        } catch (\Throwable $error) {
            error_log('Text editor: no se pudo actualizar el tamaño del archivo ' . (int)$file['id_']);
            $result['aviso'] = 'Archivo guardado. El tamaño del catálogo está pendiente de sincronizar.';
        }
        return $result;
    }

    private function isTextBoundary($source, int $position, int $size): bool
    {
        if ($position === 0 || $position === $size) return true;
        if (fseek($source, $position - 1) !== 0) return false;
        $bytes = fread($source, 2);
        return strlen($bytes) === 2 && $bytes !== "\r\n" && (ord($bytes[1]) & 0xC0) !== 0x80;
    }

    private function copyRange($source, $output, int $start, int $end): void
    {
        $length = $end - $start;
        if ($length > 0 && (fseek($source, $start) !== 0 || stream_copy_to_stream($source, $output, $length) !== $length)) {
            throw new RuntimeException('No se pudo copiar un rango del archivo original.');
        }
    }

    public function save(int $userId, string $key, string $content): array
    {
        $key = $this->validateKey($key);
        $this->assertEditable($key);
        $file = $this->locator->requireReadableByKey($userId, $key);
        $realKey = (string)$file['_key'];
        $name = (string)$file['Nombre'];

        $head = $this->s3->headObject(['Bucket' => $this->bucket, 'Key' => $realKey]);
        $currentType = isset($head['ContentType']) ? (string)$head['ContentType'] : null;
        if (!$this->isTextLikeByName($name) && !$this->isTextLikeContentType($currentType)) {
            throw new RuntimeException('Este archivo no parece ser de texto editable.');
        }

        $saveType = $this->contentTypeForName($name);
        if ($saveType === 'text/plain; charset=utf-8' && $this->isTextLikeContentType($currentType)) {
            $saveType = (string)$currentType;
        }

        $this->s3->putObject([
            'Bucket' => $this->bucket,
            'Key' => $realKey,
            'Body' => $content,
            'ACL' => 'private',
            'ContentType' => $saveType,
        ]);

        return ['id' => (int)$file['id_'], 'key_s3' => $realKey, 'estado' => 'actualizado'];
    }

    private function validateKey(string $key): string
    {
        $key = trim(str_replace('\\', '/', $key));
        if ($key === '' || str_contains($key, '../') || str_starts_with($key, '/')) {
            throw new RuntimeException('Clave de archivo inválida.');
        }
        return $key;
    }

    private function assertEditable(string $key): void
    {
        $extension = strtolower((string)pathinfo($key, PATHINFO_EXTENSION));
        if (!in_array($extension, self::EDITABLE_EXTENSIONS, true)) {
            throw new RuntimeException('El tipo de archivo no es editable como texto.');
        }
    }

    private function contentTypeForName(string $name): string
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
