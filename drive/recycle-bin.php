<?php
declare(strict_types=1);

use ArcadeCloud\Drive\Core\ApplicationKernel;
use ArcadeCloud\Drive\RecycleBin\RecycleBinService;

require_once __DIR__ . '/app_bootstrap.php';

$session = ApplicationKernel::app()->session();
$session->start();
$session->requireAuthenticated();
if ($session->userId() <= 0 || !RecycleBinService::enabled()) {
    http_response_code(404);
    exit;
}

$token = (string)$session->get('upload_csrf', '');
if ($token === '') {
    $token = bin2hex(random_bytes(32));
    $session->set('upload_csrf', $token);
}
$session->closeWrite();
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; connect-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Papelera de reciclaje</title>
    <link rel="stylesheet" href="css/recycle-bin.css">
    <script src="js/recycle-bin.js" defer></script>
</head>
<body data-csrf="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
<main>
    <header class="heading">
        <h1>Papelera de reciclaje</h1>
        <button id="refresh" type="button">Actualizar</button>
    </header>
    <p id="totals"></p>
    <div class="filters">
        <label>Buscar por nombre <input id="query" type="search" maxlength="160"></label>
        <label>Tipo <select id="kind">
            <option value="">Todos</option><option value="file">Archivos</option>
            <option value="folder">Carpetas</option><option value="selection">Selecciones</option>
        </select></label>
        <label>Eliminado <select id="period">
            <option value="">Cualquier fecha</option><option value="today">Hoy</option>
            <option value="yesterday">Ayer</option><option value="week">Últimos 7 días</option>
            <option value="fortnight">De 8 a 15 días</option><option value="month">De 16 a 30 días</option>
        </select></label>
        <label>Ordenar por <select id="sort">
            <option value="date">Fecha</option><option value="name">Nombre</option><option value="size">Tamaño</option>
        </select></label>
    </div>
    <div class="actions">
        <label><input id="select-page" type="checkbox"> Seleccionar página</label>
        <button id="restore-selected" type="button" disabled>Restaurar selección</button>
    </div>
    <p id="status" role="status" aria-live="polite"></p>
    <div id="items" aria-label="Elementos eliminados"></div>
    <nav class="actions" aria-label="Páginas">
        <button id="previous" type="button" disabled>Anterior</button>
        <span id="page"></span>
        <button id="next" type="button" disabled>Siguiente</button>
    </nav>
    <a class="return-link" href="so.php" target="_top">Volver al escritorio</a>
</main>
<dialog id="selection-dialog">
    <h2>Archivos de la selección</h2>
    <div id="selection-items"></div>
    <div class="actions">
        <button id="selection-prev" type="button">Anterior</button>
        <button id="selection-next" type="button">Siguiente</button>
        <button id="selection-close" type="button">Cerrar</button>
    </div>
</dialog>
<dialog id="restore-dialog">
    <h2>Restaurar elemento</h2>
    <p id="restore-message"></p>
    <label>Nuevo nombre <input id="restore-name" maxlength="255"></label>
    <fieldset id="destination-picker" hidden>
        <legend>Carpetas de destino</legend>
        <p id="destination-label"></p>
        <button id="destination-up" type="button">Subir un nivel</button>
        <div id="destination-options"></div>
        <div class="actions">
            <button id="destination-prev" type="button">Anterior</button>
            <button id="destination-next" type="button">Siguiente</button>
        </div>
        <button id="destination-use" type="button">Restaurar aquí</button>
    </fieldset>
    <div class="actions">
        <button id="rename-restore" type="button">Restaurar con este nombre</button>
        <button id="keep-both" type="button">Conservar ambos</button>
        <button id="choose-destination" type="button">Elegir otra ubicación</button>
        <button id="rebuild-parent" type="button">Reconstruir ruta original</button>
        <button id="cancel-restore" type="button">Cancelar</button>
    </div>
</dialog>
</body>
</html>
