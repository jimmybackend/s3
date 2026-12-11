<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Mail\MailAccountRemovalController;

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__) . '/app_bootstrap.php';

try {
    (new MailAccountRemovalController(ApplicationKernel::app()))->remove(
        $_SERVER, static fn() => file_get_contents('php://input', false, null, 0, 257)
    );
    $response = ['ok'=>true];
} catch (Throwable $error) {
    $code = $error->getCode();
    $status = $error instanceof RuntimeException && in_array($code, [400,401,403,404,405,415,429], true) ? $code : 503;
    http_response_code($status);
    $response = ['ok'=>false, 'message'=>match ($status) {
        400, 415 => 'Confirma que aceptas las consecuencias antes de eliminar la cuenta. Si el aviso no aparece, recarga Correo.',
        401 => 'Inicia sesión nuevamente en ArcadeCloud.',
        403, 405 => 'La solicitud no está autorizada. Recarga Correo.',
        404 => 'La cuenta ya no está disponible.',
        429 => 'Hay una operación de correo en curso. Espera unos segundos y reintenta.',
        default => 'No se pudo eliminar la cuenta. Reintenta en unos segundos.',
    }];
}
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
