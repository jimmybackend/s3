<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Application\FileAccessService;
use ArcadeCloud\Drive\Http\BinaryResponse;
use ArcadeCloud\Drive\Media\ImageEditor\ImageFormatRegistry;
use ArcadeCloud\Drive\Media\ImageEditor\ImageContainerPolicy;

final class ImageEditorSourceController extends AbstractJsonController
{
    private const MAX_BYTES = 25 * 1024 * 1024;

    public function view(): never
    {
        ini_set('display_errors', '0');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; sandbox; frame-ancestors 'none'");
        $response = new BinaryResponse();
        try {
            if ($this->request->method() !== 'GET') $response->text(405, 'Método no permitido.');
            $user = $this->guardAuthenticated();
            $this->app->session()->closeWrite();
            $key = $this->request->queryString('key');
            if ($key === '' || strlen($key) > 1024) $response->text(400, 'Archivo no válido.');
            $service = new FileAccessService($this->app->fileRecordLocator(), $this->app->s3(), $this->app->bucket());
            $file = $service->downloadStream($user, $key, '', self::MAX_BYTES);
            $body = $file['body'];
            $prefix = '';
            while (strlen($prefix) < 4096 && !$body->eof()) {
                $chunk = $body->read(4096 - strlen($prefix));
                if ($chunk === '') break;
                $prefix .= $chunk;
            }
            $mime = ImageFormatRegistry::previewMime($prefix);
            if ($mime === null) $response->text(415, 'Formato no disponible en esta fase.');
            $declared = strtolower(trim(explode(';', (string)$file['mime'], 2)[0]));
            if (!in_array($declared, array_merge([$mime, 'application/octet-stream', 'binary/octet-stream'], $mime === 'image/png' ? ['image/apng'] : []), true)) {
                $response->text(415, 'El contenido no coincide con el formato declarado.');
            }
            $policy = ImageContainerPolicy::classify($prefix, $mime);
            header('X-ArcadeCloud-Image-Kind: ' . $policy['kind']);
            foreach (['etag'=>'X-ArcadeCloud-Image-ETag','version_id'=>'X-ArcadeCloud-Image-Version'] as $field=>$header) {
                $value=$file[$field]??null;
                if (is_string($value) && $value!=='' && strlen($value)<=1024 && preg_match('/\A[\x21-\x7e]+\z/D',$value)) header($header.': '.$value);
            }
            header('Content-Type: ' . $mime);
            header('Content-Disposition: inline');
            header('Content-Length: ' . (int)$file['length']);
            echo $prefix;
            while (!$body->eof()) {
                $chunk = $body->read(8192);
                if ($chunk === '') break;
                echo $chunk;
            }
            exit;
        } catch (\Throwable $error) {
            $response->text((int)$error->getCode() === 413 ? 413 : 404, 'Imagen no disponible.');
        }
    }
}
