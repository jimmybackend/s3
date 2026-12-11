<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http\Controller;

use ArcadeCloud\Drive\Application\PhpLintService;
use ArcadeCloud\Drive\Application\TextFileService;
use ArcadeCloud\Drive\Http\JsonResponse;

final class TextEditorController extends AbstractJsonController
{
    public function read(): never
    {
        try {
            $userId = $this->guardAuthenticated();
            $key = $this->request->queryString('archivo');
            $page = null;
            if ($this->request->hasQuery('bloque')) {
                $page = filter_var($this->request->queryString('bloque'), FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
                if ($page === false) {
                    throw new \RuntimeException('El bloque solicitado no es válido.', 400);
                }
            }
            $service = new TextFileService(
                $this->app->fileRecordLocator(),
                $this->app->s3(),
                $this->app->bucket()
            );
            $csrf = '';
            if ($page !== null) {
                $session = $this->app->session();
                $csrf = (string)$session->get('text_editor_csrf', '');
                if ($csrf === '') {
                    $csrf = bin2hex(random_bytes(32));
                    $session->set('text_editor_csrf', $csrf);
                }
                $session->closeWrite();
            }
            $data = $service->read(
                $userId,
                $key,
                $page,
                $this->request->queryString('etag'),
                $this->request->queryString('codificacion', 'auto')
            );
            if ($page !== null) $data['csrf'] = $csrf;
            JsonResponse::send(['estado'=>'ok','data'=>$data]);
        } catch (\Throwable $error) {
            $status = in_array($error->getCode(), [400, 409, 416, 422], true) ? $error->getCode() : 500;
            JsonResponse::send(['estado'=>'error','mensaje'=>$error->getMessage()], $status);
        }
    }

    public function save(): never
    {
        try {
            $this->requirePost();
            $userId = $this->guardAuthenticated();
            $key = $this->request->postString('archivo');
            $content = $this->request->postRawString('contenido');
            $service = new TextFileService(
                $this->app->fileRecordLocator(),
                $this->app->s3(),
                $this->app->bucket()
            );
            JsonResponse::send(['estado'=>'ok','data'=>$service->save($userId, $key, $content)]);
        } catch (\Throwable $error) {
            JsonResponse::send(['estado'=>'error','mensaje'=>$error->getMessage()], 500);
        }
    }

    public function savePatches(): never
    {
        try {
            $this->requirePost();
            $userId = $this->guardAuthenticated();
            $session = $this->app->session();
            $csrf = (string)$session->get('text_editor_csrf', '');
            if ($csrf === '' || !hash_equals($csrf, $this->request->serverString('HTTP_X_TEXT_EDITOR_CSRF'))) {
                throw new \RuntimeException('Sesión del editor vencida. Abre el editor de nuevo.', 403);
            }
            $json = $this->request->postRawString('parches');
            if (strlen($json) > 4 * 1024 * 1024) {
                throw new \RuntimeException('El borrador supera 4 MiB.', 413);
            }
            $patches = json_decode($json, true);
            if (!is_array($patches) || !array_is_list($patches) || $patches === []
                || count(array_filter($patches, 'is_array')) !== count($patches)) {
                throw new \RuntimeException('El borrador no contiene cambios válidos.', 422);
            }
            $session->closeWrite();
            $service = new TextFileService($this->app->fileRecordLocator(), $this->app->s3(), $this->app->bucket());
            $data = $service->savePatches($userId, $this->request->postString('archivo'), $this->request->postString('etag'), $patches);
            JsonResponse::send(['estado'=>'ok','data'=>$data]);
        } catch (\Throwable $error) {
            $status = in_array($error->getCode(), [403, 409, 413, 422, 507], true) ? $error->getCode() : 500;
            $this->fail($error, $status, $status === 500 ? 'No se pudo guardar el archivo. Tus cambios siguen en esta pestaña.' : null);
        }
    }

    public function lintPhp(): never
    {
        try {
            $this->requirePost();
            $this->guardAuthenticated();
            $service = new PhpLintService();
            JsonResponse::send($service->validate(
                $this->request->postString('archivo'),
                $this->request->postRawString('contenido')
            ));
        } catch (\Throwable $error) {
            JsonResponse::send(['estado'=>'error','mensaje'=>$error->getMessage()], 400);
        }
    }
}
