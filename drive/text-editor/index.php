<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\Http\Controller\TextEditorController;

ini_set('display_errors', '0');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self' https://unpkg.com/monaco-editor@0.44.0/; style-src 'self' 'unsafe-inline' https://unpkg.com/monaco-editor@0.44.0/; font-src 'self' https://unpkg.com/monaco-editor@0.44.0/; img-src 'self' data:; connect-src 'self' https://unpkg.com/monaco-editor@0.44.0/; worker-src 'self' blob:; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
require_once dirname(__DIR__) . '/app_bootstrap.php';
$session = ApplicationKernel::app()->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId() <= 0) {
    $session->closeWrite();
    http_response_code(401);
    exit('Sesión no disponible. Inicia sesión en ArcadeCloud Drive.');
}
$token = (string)$session->get(TextEditorController::SESSION_TOKEN, '');
if ($token === '') {
    $token = bin2hex(random_bytes(32));
    $session->set(TextEditorController::SESSION_TOKEN, $token);
}
$session->closeWrite();
$parameter = static function (string $key, int $limit): string {
    $value = $_GET[$key] ?? '';
    return is_string($value) && strlen($value) <= $limit ? $value : '';
};
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$asset = static fn(string $name): string => $name . '?v=' . filemtime(__DIR__ . '/' . $name);
$monaco = 'https://unpkg.com/monaco-editor@0.44.0/min/vs';
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,interactive-widget=resizes-content">
<title>Esforzados Text Editor</title>
<link rel="icon" href="../assets/esforzados-favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $asset('css/editor.css') ?>">
<script defer src="<?= $monaco ?>/loader.js"></script>
<script defer src="<?= $asset('../js/editor-range-draft.js') ?>"></script>
<script defer src="<?= $asset('../js/editor-mobile-selection.js') ?>"></script>
<script type="module" src="<?= $asset('js/editor.js') ?>"></script>
</head>
<body data-key="<?= $escape($parameter('archivo', 1024)) ?>" data-route="<?= $escape($parameter('ruta', 1024)) ?>"
      data-window="<?= $escape($parameter('ventana', 96)) ?>" data-csrf="<?= $escape($token) ?>" data-monaco="<?= $monaco ?>">
<header id="title"><strong>Esforzados Text Editor</strong></header>
<nav id="menus" aria-label="Menú del editor"></nav>
<div id="toolbar" role="group" aria-label="Herramientas"></div>
<div id="tabs" role="tablist" aria-label="Documentos"></div>
<main id="workspace">
    <div id="empty">
        <h1>Esforzados Text Editor</h1>
        <div><button data-action="open">Abrir archivo</button><button data-action="new">Nuevo archivo</button></div>
    </div>
    <div id="editor" role="tabpanel" hidden></div>
</main>
<section id="mobileSelectionBar" aria-label="Edición y selección táctil" hidden>
    <details>
        <summary>Selección y portapapeles</summary>
        <div class="row">
            <button data-mobile-edit="start">Marcar inicio</button><button data-mobile-edit="end">Marcar fin</button>
            <button data-mobile-edit="all">Seleccionar bloque</button><button data-mobile-edit="copy">Copiar</button>
            <button data-mobile-edit="cut" data-write>Cortar</button><button data-mobile-edit="paste" data-write>Pegar</button>
        </div>
        <output id="mobileSelectionStatus" aria-live="polite"></output>
    </details>
    <div id="mobilePastePanel" hidden>
        <label for="mobilePasteText">Pega el texto con el menú de tu dispositivo.</label>
        <textarea id="mobilePasteText" rows="2"></textarea>
        <button data-mobile-edit="insert" data-write>Insertar</button><button data-mobile-edit="cancel">Cancelar</button>
    </div>
</section>
<form id="navigation" aria-label="Navegación por bloques" hidden>
    <button type="button" data-action="first" aria-label="Primer bloque">«</button>
    <button type="button" data-action="previous" aria-label="Bloque anterior">‹</button>
    <label>Bloque <input id="block-number" type="number" min="1" step="1" inputmode="numeric" required></label>
    <span id="block-total"></span>
    <button type="submit">Ir</button>
    <button type="button" data-action="next" aria-label="Siguiente bloque">›</button>
    <button type="button" data-action="last" aria-label="Último bloque">»</button>
    <progress aria-label="Posición en el archivo" id="block-progress"></progress>
</form>
<div id="operation" role="status" aria-live="polite">Cargando Monaco…</div>
<footer id="statusbar"><span id="metadata"></span><output id="cursor"></output></footer>
<dialog id="dialog" aria-labelledby="dialog-title">
    <header><h2 id="dialog-title"></h2><button id="dialog-close" aria-label="Cerrar panel">×</button></header>
    <div id="dialog-body"></div>
</dialog>
</body>
</html>
