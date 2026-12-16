<?php
declare(strict_types=1);
use ArcadeCloud\Drive\View\FileViewHelper;
ini_set('display_errors','0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId()<1) {
    $session->closeWrite();
    http_response_code(401);
    echo '{"ok":false,"error":"Sesión no disponible."}';
    exit;
}
$owner=$session->userId();
$session->closeWrite();
try {
    $service=new \ArcadeCloud\Drive\Media\VideoStudioCatalogService($app);
    echo json_encode($service->list($owner,$_GET),JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
} catch(Throwable $e) {
    error_log('[Video Studio catalog] '.$e->getMessage());
    http_response_code(400);
    echo '{"ok":false,"error":"No se pudo consultar el catálogo."}';
}
