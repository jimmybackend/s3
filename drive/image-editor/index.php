<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
require_once dirname(__DIR__) . '/app_bootstrap.php';
$app = \ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session = $app->session();
$session->start();
$authenticated = $session->isAuthenticated() && $session->userId() > 0;
$session->closeWrite();
if (!$authenticated) { http_response_code(401); echo 'Sesión no disponible.'; exit; }
$key = $_GET['key'] ?? '';
if (!is_string($key) || $key === '' || strlen($key) > 1024) { http_response_code(400); echo 'Archivo no válido.'; exit; }
$src = htmlspecialchars('source.php?key=' . rawurlencode($key), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ArcadeCloud Image Editor</title><link rel="stylesheet" href="image-editor.css"><script defer src="image-editor.js"></script></head>
<body><header><strong>ArcadeCloud Image Editor</strong><span>Vista de solo lectura</span></header>
<main><p id="status" role="status" aria-live="polite">Cargando imagen original…</p><div class="workspace"><img id="source-image" data-source="<?= $src ?>" alt="Imagen original"></div></main>
<footer>Las herramientas de edición y guardado se incorporarán en las siguientes fases.</footer></body></html>
