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
            $data = $service->read($userId, $key, $page, $this->request->queryString('etag'));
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
