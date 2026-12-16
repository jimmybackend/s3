<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app_bootstrap.php';
use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Application\ZipManagerCatalog;
use ArcadeCloud\Drive\Http\JsonResponse;
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') JsonResponse::error('Método no permitido.', 405);
$app = ApplicationKernel::app();
$session = $app->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId() <= 0) JsonResponse::error('Sesión requerida.', 401);
try {
    $catalog = new ZipManagerCatalog($app);
    $action = $_GET['action'] ?? 'browse';
    if ($action === 'selection') JsonResponse::send(['ok'=>true,'item'=>$catalog->selection($session->userId(), $_GET)]);
    if ($action !== 'browse') JsonResponse::error('Operación desconocida.', 404);
    $data = $catalog->browse($session->userId(), $_GET);
    JsonResponse::send(['ok' => true] + $data);
} catch (Throwable $e) {
    JsonResponse::error('No se pudo consultar la carpeta autorizada.', 400);
}
