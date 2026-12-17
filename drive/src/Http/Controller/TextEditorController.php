<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Application\NativeDrivePolicy;
use ArcadeCloud\Drive\Application\NativeDriveService;
use ArcadeCloud\Drive\Application\PhpLintService;
use ArcadeCloud\Drive\Application\TextFileService;
use ArcadeCloud\Drive\Http\JsonResponse;
use ArcadeCloud\Drive\Http\Request;
use RuntimeException;
use Throwable;

final class TextEditorController extends AbstractJsonController
{
    public const SESSION_TOKEN = 'text_editor_csrf';

    public static function redirect(Request $request): never
    {
        $query = [];
        foreach (['archivo', 'ventana', 'ruta'] as $parameter) {
            $value = $request->queryString($parameter);
            if ($value !== '' && strlen($value) <= 1024) $query[$parameter] = $value;
        }
        header('Cache-Control: private, no-store');
        header('Location: text-editor/index.php' . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : ''), true, 302);
        exit;
    }

    public function read(): never
    {
        $this->privateResponse();
        try {
            $userId = $this->guardAuthenticated();
            $key = $this->request->queryString('archivo');
            $page = $this->queryInt('bloque');
            $session = $this->app->session();
            $csrf = (string)$session->get(self::SESSION_TOKEN, '');
            if ($page !== null && $csrf === '') {
                $csrf = bin2hex(random_bytes(32));
                $session->set(self::SESSION_TOKEN, $csrf);
            }
            $session->closeWrite();
            $data = $this->service()->read(
                $userId, $key, $page, $this->request->queryString('etag'),
                $this->request->queryString('codificacion', 'auto'),
                $this->request->hasQuery('version') ? $this->request->queryString('version') : null,
                $this->queryInt('bytesBloque')
            );
            if ($page !== null) $data['csrf'] = $csrf;
            $this->ok($data);
        } catch (Throwable $error) {
            $this->report($error);
        }
    }

    public function save(): never
    {
        $this->privateResponse();
        try {
            $userId = $this->requireEditorWrite();
            $key = $this->request->postString('archivo');
            $etag = $this->request->postString('etag');
            if ($etag === '') throw new RuntimeException('Se requiere la versión del archivo para guardar.', 428);
            $this->ok($this->lockNode(fn() => $this->service()->save(
                $userId, $key, $this->request->postRawString('contenido'), $etag, $this->assertUpload(...)
            )));
        } catch (Throwable $error) {
            $this->report($error);
        }
    }

    public function savePatches(): never
    {
        $this->privateResponse();
        try {
            $userId = $this->requireEditorWrite();
            $this->ok($this->lockNode(fn() => $this->saveDocument($userId)));
        } catch (Throwable $error) {
            $this->report($error);
        }
    }

    public function browse(): never
    {
        $this->privateResponse();
        try {
            $userId = $this->guardAuthenticated();
            $this->app->session()->closeWrite();
            $query = ['route' => $this->request->queryString('route'), 'search' => $this->request->queryString('search'),
                'page' => $this->queryInt('page') ?? 1, 'folder_page' => $this->queryInt('folder_page') ?? 1];
            if (max($query['page'], $query['folder_page']) > 100000 || strlen($query['search']) > 256) {
                throw new RuntimeException('La consulta del explorador supera el límite.', 400);
            }
            $result = (new NativeDriveService($this->app))->browse($userId, $query);
            $result['files'] = array_values(array_filter($result['files'], static fn(array $file): bool =>
                !$file['locked'] && TextFileService::supports($file['name'])));
            foreach ($result['files'] as &$file) {
                unset($file['hint'], $file['metadata']);
            }
            unset($file);
            $this->ok($result);
        } catch (Throwable $error) {
            $this->report($error);
        }
    }

    public function versions(): never
    {
        $this->privateResponse();
        try {
            $userId = $this->guardAuthenticated();
            $this->app->session()->closeWrite();
            $this->ok($this->service()->versions($userId, $this->request->queryString('archivo')));
        } catch (Throwable $error) {
            $this->report($error);
        }
    }

    public function versionText(): never
    {
        $this->privateResponse();
        try {
            $userId = $this->guardAuthenticated();
            $this->app->session()->closeWrite();
            $this->ok(['contenido' => $this->service()->versionText(
                $userId, $this->request->queryString('archivo'), $this->request->queryString('version')
            )]);
        } catch (Throwable $error) {
            $this->report($error);
        }
    }

    public function lintPhp(): never
    {
        $this->privateResponse();
        try {
            $userId = $this->requireEditorWrite();
            $key = $this->request->postString('archivo');
            $name = (string)$this->app->fileRecordLocator()->requireReadableByKey($userId, $key)['Nombre'];
            JsonResponse::send($this->lockNode(fn() => (new PhpLintService())->validate(
                $name, $this->request->postRawString('contenido')
            )));
        } catch (Throwable $error) {
            $this->report($error);
        }
    }

    private function saveDocument(int $userId): array
    {
        $key = $this->request->postString('archivo');
        $mode = $this->request->postString('modo', 'original');
        if (!in_array($mode, ['original', 'copia', 'nuevo'], true)) {
            throw new RuntimeException('Operación de guardado desconocida.', 400);
        }
        $json = $this->request->postRawString('parches');
        if (strlen($json) > 4 * 1024 * 1024) {
            throw new RuntimeException('El borrador supera 4 MiB.', 413);
        }
        $patches = json_decode($json ?: '[]', true, 8);
        if (!is_array($patches) || !array_is_list($patches) || count($patches) > 10000
            || count(array_filter($patches, 'is_array')) !== count($patches)
            || ($mode === 'original' && $patches === [])) {
            throw new RuntimeException('El borrador no contiene cambios válidos.', 422);
        }

        $etag = $this->request->postString('etag');
        $version = $this->request->hasPost('version') ? $this->request->postString('version') : null;
        if ($mode === 'original') {
            return $this->app->fileRecordLocator()->withEditorLock('file:' . $key, fn() =>
                $this->service()->savePatches($userId, $key, $etag, $patches, $version, assertUpload: $this->assertUpload(...)));
        }
        $publish = $this->copyPublisher($userId);
        if ($mode === 'copia') {
            return $this->service()->savePatches($userId, $key, $etag, $patches, $version, $publish);
        }
        if ($patches !== []) throw new RuntimeException('El archivo nuevo debe comenzar vacío.', 422);
        $empty = tmpfile();
        if ($empty === false) throw new RuntimeException('No se pudo preparar el documento.', 507);
        try {
            return $publish(stream_get_meta_data($empty)['uri'], 0);
        } finally {
            fclose($empty);
        }
    }

    private function copyPublisher(int $userId): callable
    {
        $route = NativeDrivePolicy::route($this->app->userStoragePath(), $userId, $this->request->postString('route'));
        $route = $this->app->uploadDestinationService()->resolve($userId, $route);
        $name = $this->request->postString('nombre');
        $nonce = $this->request->postString('operacion');
        if (strlen($name) > 180 || !TextFileService::supports($name) || preg_match('//u', $name) !== 1
            || strpbrk($name, "\\/:*?\"<>|") !== false || preg_match('/[\x00-\x1f\x7f]/', $name) || !preg_match('/\\A[a-f0-9]{32}\\z/', $nonce)) {
            throw new RuntimeException('Indica un nombre y extensión de texto válidos.', 422);
        }
        $codec = $this->app->storageObjectNameCodec();
        $reserved = $codec->createReservedFileObjectName($name, $userId . '|' . $route . '|' . $nonce);
        $locator = $this->app->fileRecordLocator();
        return function (string $path, int $bytes) use ($route, $name, $reserved, $locator, $userId): array {
            return $locator->withEditorLock('name:' . $userId . ':' . $route, function () use (
                $route, $name, $reserved, $path, $bytes, $locator, $userId
            ): array {
                $locator->assertEditorNameAvailable($userId, $route, $name, $reserved);
                return $this->app->singleUploadService()->upload(
                    $path, $name, $route, $userId, TextFileService::contentTypeForName($name), $bytes,
                    $this->request->serverString('REMOTE_ADDR'), $this->request->serverString('HTTP_USER_AGENT'), $reserved, verifyChecksum: true
                );
            });
        };
    }

    private function assertUpload(string $sha256): void
    {
        if ($this->app->uploadCatalogRepository()->isContentBlocked($sha256)) {
            throw new RuntimeException('Este contenido está bloqueado por moderación.', 403);
        }
    }

    private function queryInt(string $name): ?int
    {
        if (!$this->request->hasQuery($name)) return null;
        $number = filter_var($this->request->queryString($name), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($number === false) throw new RuntimeException('El parámetro solicitado no es válido.', 400);
        return $number;
    }

    private function requireEditorWrite(): int
    {
        $this->requirePost();
        $userId = $this->guardAuthenticated();
        $session = $this->app->session();
        $csrf = (string)$session->get(self::SESSION_TOKEN, '');
        if ($csrf === '' || !hash_equals($csrf, $this->request->serverString('HTTP_X_TEXT_EDITOR_CSRF'))) {
            throw new RuntimeException('Sesión del editor vencida. Abre el editor de nuevo.', 403);
        }
        $session->closeWrite();
        return $userId;
    }

    private function lockNode(callable $operation): mixed
    {
        return $this->app->fileRecordLocator()->withEditorLock('node:' . gethostname(), $operation);
    }

    private function service(): TextFileService
    {
        return new TextFileService($this->app->fileRecordLocator(), $this->app->s3(), $this->app->bucket());
    }

    private function ok(array $data): never
    {
        JsonResponse::send(['estado' => 'ok', 'data' => $data]);
    }

    private function privateResponse(): void
    {
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
    }

    private function report(Throwable $error): never
    {
        $status = in_array($error->getCode(), [400, 403, 409, 413, 416, 422, 428, 429, 507], true) ? $error->getCode() : 500;
        $this->fail($error, $status);
    }
}
