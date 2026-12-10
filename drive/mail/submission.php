<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Mail\Archive\MailArchiveStore;
use ArcadeCloud\Drive\Mail\Submission\{MailDriveAttachments, MailSubmissionController};

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';

try {
    $app = ApplicationKernel::app();
    $controller = new MailSubmissionController($app->db(), new MailDriveAttachments($app), new MailArchiveStore($app));
    $data = $controller->handle($app->session(), $_SERVER, $_POST, $_FILES,
        static fn() => file_get_contents('php://input', false, null, 0, 1100001));
    $response = ['ok'=>true, 'data'=>$data];
} catch (Throwable $error) {
    $code = $error->getCode();
    $status = $error instanceof RuntimeException && in_array($code, [400,401,403,405,409,413,415,429,503], true) ? $code : 503;
    http_response_code($status);
    $response = ['ok'=>false, 'message'=>match ($status) {
        400,415=>'Revisa el formato de los destinatarios y del mensaje.',
        401=>'La sesión ha caducado.',
        403,405=>'No se autorizó la solicitud.',
        409=>'El borrador se modificó en otra ventana o el mensaje ya se envió.',
        413=>'El tamaño del mensaje o de los adjuntos excede el límite.',
        429=>'Hay otra operación en curso. Espera antes de volver a consultar.',
        default=>'No se pudo procesar el envío. Consulta su estado antes de preparar otro intento.',
    }];
}
echo json_encode($response, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
