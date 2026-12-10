<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Mail\MailInboxController;
use ArcadeCloud\Drive\Mail\Archive\MailArchiveStore;
use ArcadeCloud\Drive\Mail\MailReaderUnavailable;

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';

$attachmentSent = false;
try {
    $app = ApplicationKernel::app();
    $controller = new MailInboxController($app->db(), new MailArchiveStore($app));
    $readBody = static fn() => file_get_contents('php://input', false, null, 0, 4097);
    $sendAttachment = static function (array $attachment) use (&$attachmentSent): void {
        $attachmentSent = true;
        header('Content-Type: application/octet-stream');
        header('Content-Length: '.$attachment['length']);
        header("Content-Disposition: attachment; filename=\"adjunto\"; filename*=UTF-8''".rawurlencode($attachment['filename']));
        fpassthru($attachment['stream']);
    };
    $data = $controller->handle($app->session(), $_SERVER, $readBody, $sendAttachment);
    if ($attachmentSent) return;
    $response = ['ok'=>true, 'data'=>$data];
} catch (Throwable $error) {
    if ($attachmentSent) return;
    $code = $error->getCode();
    $status = $error instanceof RuntimeException && in_array($code, [400,401,403,405,413,415,429,503], true) ? $code : 503;
    http_response_code($status);
    $response = ['ok'=>false, 'message'=>$error instanceof MailReaderUnavailable ? $error->getMessage() : match ($status) {
        400,413,415=>'La solicitud de correo tiene un formato incorrecto.',
        401=>'La sesión ha caducado.',
        403,405=>'La solicitud de correo no está autorizada.',
        429=>'Hay otra consulta de correo en curso. Intenta nuevamente.',
        default=>'No se pudo consultar el buzón. Actualiza la vista o revisa el estado de la cuenta.',
    }];
}
echo json_encode($response, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
