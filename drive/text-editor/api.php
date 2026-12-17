<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app_bootstrap.php';
$request = \ArcadeCloud\Drive\Http\Request::fromGlobals();
$controller = new \ArcadeCloud\Drive\Http\Controller\TextEditorController(
    \ArcadeCloud\Drive\Core\ApplicationKernel::app(), $request
);
match ($request->queryString('accion')) {
    'archivos' => $controller->browse(),
    'versiones' => $controller->versions(),
    'comparar' => $controller->versionText(),
    default => \ArcadeCloud\Drive\Http\JsonResponse::error('Operación desconocida.', 404),
};
