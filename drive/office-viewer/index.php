<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Application\OfficeViewerPolicy;
use ArcadeCloud\Drive\Core\ApplicationKernel;

ini_set('display_errors', '0');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline'; connect-src 'self'; worker-src 'self'; img-src 'self' blob: data:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'; sandbox allow-scripts allow-same-origin allow-downloads");
require_once dirname(__DIR__) . '/app_bootstrap.php';
$session = ApplicationKernel::app()->session();
$session->start();
$authenticated = $session->isAuthenticated() && $session->userId() > 0;
$session->closeWrite();
if (!$authenticated) {
    http_response_code(401);
    exit('Inicia sesión en ArcadeCloud Drive para abrir el visor.');
}
if (!OfficeViewerPolicy::available()) {
    http_response_code(503);
    exit('El visor no está disponible en este nodo.');
}
$fileId = filter_var($_GET['file_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$asset = static fn(string $path): string => $path . '?v=' . filemtime(__DIR__ . '/' . $path);
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Esforzados Office Viewer</title>
<link rel="icon" href="assets/document.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $asset('css/viewer.css') ?>">
<script type="module" src="<?= $asset('js/viewer.js') ?>"></script>
</head>
<body data-file-id="<?= (int)$fileId ?>" data-limits="<?= htmlspecialchars(json_encode(OfficeViewerPolicy::limits(), JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8') ?>" data-release="<?= OfficeViewerPolicy::RELEASE ?>">
<nav aria-label="Herramientas del visor">
    <button id="open" type="button">Abrir</button>
    <details class="tool-menu" id="file-menu" hidden>
        <summary>Archivo</summary>
        <div>
            <a id="download" hidden>Descargar original</a>
            <button id="properties" type="button" hidden>Propiedades</button>
            <button id="close" type="button" hidden>Cerrar documento</button>
        </div>
    </details>
    <details class="tool-menu">
        <summary>Ver</summary>
        <div>
            <button id="zoom-in" type="button" hidden>Aumentar zoom</button>
            <button id="zoom-out" type="button" hidden>Disminuir zoom</button>
            <button id="fit-width" type="button" hidden>Ajustar al ancho</button>
            <button id="reset-zoom" type="button" hidden>Zoom original</button>
            <button id="fullscreen" type="button" hidden>Pantalla completa</button>
            <button id="theme" type="button" aria-pressed="false">Tema claro</button>
        </div>
    </details>
    <form id="navigation" hidden aria-label="Navegación del documento">
        <button id="first-page" type="button" aria-label="Primera">«</button>
        <button id="previous-page" type="button" aria-label="Anterior">‹</button>
        <input id="page-number" type="number" min="1" value="1" aria-label="Número de página o diapositiva">
        <button type="submit">Ir</button>
        <button id="next-page" type="button" aria-label="Siguiente">›</button>
        <button id="last-page" type="button" aria-label="Última">»</button>
    </form>
    <span class="read-only">Solo lectura</span>
</nav>
<p id="status" role="status">Selecciona un archivo de Mis datos.</p>
<main id="workspace">
    <div id="viewer" aria-label="Vista del documento"></div>
</main>
<dialog id="picker" aria-label="Abrir desde Mis datos">
    <header><strong>Mis datos</strong><button id="picker-close" type="button" aria-label="Cerrar selector">×</button></header>
    <div id="breadcrumbs"></div>
    <form id="search">
        <input id="query" type="search" maxlength="256" placeholder="Buscar en esta carpeta" aria-label="Buscar en esta carpeta">
        <button type="submit">Buscar</button>
    </form>
    <div id="entries"></div>
    <footer id="pages"></footer>
</dialog>
<dialog id="details" aria-label="Propiedades del documento">
    <header><strong>Propiedades</strong><button id="details-close" type="button" aria-label="Cerrar propiedades">×</button></header>
    <dl id="metadata"></dl>
</dialog>
<footer class="credit">Powered by Shrimp Doc Viewer</footer>
</body>
</html>
