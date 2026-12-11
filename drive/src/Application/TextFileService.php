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

    public function read(int $userId, string $key, ?int $page = null, string $expectedEtag = ''): array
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

        $data['paginacion'] = ['bloque' => $page, 'total' => $pageCount, 'etag' => $etag];
        $data['contenido'] = '';
        if ($size > 0) {
            $start = ($page - 1) * self::PAGE_BYTES;
            $end = min($size, $start + self::PAGE_BYTES);
            $data['contenido'] = $this->readPage($request, $etag, $size, $start, $end);
        }
        return $data;
    }

    private function readPage(array $request, string $etag, int $size, int $start, int $end): string
    {
        // Read one preceding byte for CRLF and up to three trailing bytes for UTF-8.
        $rangeStart = max(0, $start - 1);
        $rangeEnd = min($size - 1, $end + 2);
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
        $content = (string)$object['Body'];
        $from = $start - $rangeStart;
        $to = $end - $rangeStart;
        if ($from !== 0) {
            if ($content[0] === "\r" && $content[$from] === "\n") {
                $from++;
            }
            while (isset($content[$from]) && (ord($content[$from]) & 0xC0) === 0x80) {
                $from++;
            }
        }
        if (isset($content[$to]) && $content[$to - 1] === "\r" && $content[$to] === "\n") {
            $to++;
        }
        while (isset($content[$to]) && (ord($content[$to]) & 0xC0) === 0x80) {
            $to++;
        }

        $page = substr($content, $from, $to - $from);
        if (preg_match('//u', $page) !== 1) {
            throw new RuntimeException('El bloque contiene texto que no está codificado en UTF-8.', 422);
        }
        return $page;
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
