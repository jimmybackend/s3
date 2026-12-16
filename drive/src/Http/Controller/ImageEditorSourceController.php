<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Application\FileAccessService;
use ArcadeCloud\Drive\Http\BinaryResponse;

final class ImageEditorSourceController extends AbstractJsonController
{
    private const MAX_BYTES = 25 * 1024 * 1024;
    private const TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/avif'];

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
            $mime = strtolower(trim((string)$file['mime']));
            if (!in_array($mime, self::TYPES, true)) $response->text(415, 'Formato no disponible en esta fase.');
            header('Content-Type: ' . $mime);
            header('Content-Disposition: inline');
            header('Content-Length: ' . (int)$file['length']);
            $response->streamBody($file['body']);
            exit;
        } catch (\Throwable $error) {
            $response->text((int)$error->getCode() === 413 ? 413 : 404, 'Imagen no disponible.');
        }
    }
}
