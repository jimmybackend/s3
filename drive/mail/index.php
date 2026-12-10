<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
header('Referrer-Policy: no-referrer');
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId()<1) {
    $session->closeWrite();
    http_response_code(401);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Correo</title><p>Sesión no disponible. Inicia sesión nuevamente en ArcadeCloud.</p></html>';
    exit;
}
$session->closeWrite();
// Phase 5 shell preview only. Do not read accounts, credentials or provider configuration yet.
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Esforzados Mail Cloud</title><link rel="stylesheet" href="css/mail.css"></head>
<body>
<header class="mail-header"><strong>Esforzados Mail Cloud</strong><span>Vista preliminar</span></header>
<main class="mail-layout">
<nav class="mail-folders" aria-label="Carpetas previstas">
<h2>Correo</h2><span>Mis cuentas</span><span>Recibidos</span><span>Enviados</span><span>Borradores</span><span>Archivados</span><span>Papelera</span>
</nav>
<section class="mail-list"><h2>Bandeja de entrada</h2><p>El módulo todavía no está habilitado.</p></section>
<section class="mail-reader"><h2>Bienvenido a Correo</h2><p>La aplicación se carga de forma independiente del escritorio. La configuración de cuentas estará disponible después de integrar y validar los controles de acceso.</p><p>No se han consultado buzones ni enviado mensajes.</p></section>
</main></body></html>
