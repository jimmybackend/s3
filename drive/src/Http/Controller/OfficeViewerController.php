<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Application\FileAccessService;
use ArcadeCloud\Drive\Application\NativeDriveService;
use ArcadeCloud\Drive\Application\OfficeViewerPolicy;
use ArcadeCloud\Drive\Http\BinaryResponse;
use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\View\FileViewHelper;
use RuntimeException;
use Throwable;

final class OfficeViewerController extends AbstractJsonController
{
    public function handle(): never
    {
        ini_set('display_errors', '0');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: default-src 'none'; sandbox; frame-ancestors 'none'");
        try {
            if ($this->request->method() !== 'GET') {
                throw new RuntimeException('Método no permitido.', 405);
            }
            $site = $this->request->serverString('HTTP_SEC_FETCH_SITE');
            if ($site !== '' && $site !== 'same-origin') {
                throw new RuntimeException('Origen no autorizado.', 403);
            }
            $userId = $this->guardAuthenticated();
            $this->app->session()->closeWrite();
            if (!OfficeViewerPolicy::available()) {
                throw new RuntimeException('Visor no disponible.', 503);
            }

            match ($this->request->queryString('action')) {
                'browse' => $this->browse($userId),
                'source' => $this->source($userId),
                default => throw new RuntimeException('Acción no válida.', 400),
            };
        } catch (Throwable $error) {
            $status = (int)$error->getCode();
            if (!in_array($status, [400, 401, 403, 404, 405, 413, 415, 423, 503], true)) {
                $status = 404;
            }
            (new BinaryResponse())->text($status, 'Documento no disponible.');
        }
    }

    private function browse(int $userId): never
    {
        $route = $this->request->queryString('route');
        $search = $this->request->queryString('search');
        if (strlen($route) > 1024 || strlen($search) > 256) {
            throw new RuntimeException('Consulta no válida.', 400);
        }
        $query = ['route' => $route, 'search' => $search];
        foreach (['page', 'folder_page'] as $key) {
            $query[$key] = min(100000, max(1, (int)$this->request->queryString($key)));
        }
        $result = (new NativeDriveService($this->app))->browse($userId, $query);
        $result['files'] = array_values(array_map(
            static fn(array $file): array => ['id' => (string)$file['id'], 'name' => $file['name']],
            array_filter($result['files'], static fn(array $file): bool =>
                !$file['locked'] && OfficeViewerPolicy::allows($file['name']))
        ));
        JsonResponse::send($result);
    }

    private function source(int $userId): never
    {
        $id = filter_var($this->request->queryString('id'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($id === false) {
            throw new RuntimeException('Identificador no válido.', 400);
        }
        $row = $this->app->fileRecordRepository()->requireByRef($userId, $id, true);
        if (FileViewHelper::isLocked($row)) {
            throw new RuntimeException('Desbloquea el archivo en Mis datos.', 423);
        }
        if (!OfficeViewerPolicy::allows((string)$row['Nombre'])) {
            throw new RuntimeException('Formato no compatible.', 415);
        }
        $access = new FileAccessService($this->app->fileRecordLocator(), $this->app->s3(), $this->app->bucket());
        header('X-Office-Download-Key: ' . rawurlencode((string)$row['_key']));
        $file = $access->downloadStream($userId, (string)$row['_key'], '', OfficeViewerPolicy::limits()['bytes']);
        $body = $file['body'];
        try {
            while (ob_get_level() > 0 && ob_end_clean()) {
                // Send the stream without PHP output buffers.
            }
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment');
            header('Content-Length: ' . $file['length']);
            header('X-Accel-Buffering: no');
            header('X-Office-Name: ' . rawurlencode((string)$row['Nombre']));
            header('X-Office-Mime: ' . rawurlencode((string)$file['mime']));
            while (!$body->eof() && !connection_aborted()) {
                $chunk = $body->read(65536);
                if ($chunk === '') {
                    break;
                }
                echo $chunk;
                flush();
            }
        } catch (Throwable) {
            error_log('[ArcadeCloud Office Viewer] Transferencia interrumpida tras autorizar el documento.');
        } finally {
            $body->close();
        }
        exit;
    }
}
