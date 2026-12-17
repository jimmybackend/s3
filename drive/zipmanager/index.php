<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app_bootstrap.php';
$session = \ArcadeCloud\Drive\Core\ApplicationKernel::app()->session();
$session->start();
$session->requireAuthenticated('../index.php');
$csrf=(string)$session->get('upload_csrf','');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; frame-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="drive-csrf" content="<?= htmlspecialchars($csrf, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gestor de archivos comprimidos</title><link rel="stylesheet" href="zipmanager.css"><script defer src="zipmanager.js"></script></head>
<body><main><h1>Gestor de archivos comprimidos</h1><p>Selecciona archivos de tu Drive y su destino. La ejecución requiere habilitación del servidor.</p>
<nav id="modes" aria-label="Operación"><button data-mode="compress" aria-pressed="true">Comprimir</button><button data-mode="extract" aria-pressed="false">Descomprimir</button><button data-mode="browse" aria-pressed="false">Explorar ZIP</button></nav>
<section><h2>Origen</h2><nav id="crumbs" aria-label="Ruta de origen"></nav><form id="search-form"><label for="search">Buscar archivos en esta carpeta</label><input id="search" maxlength="200" type="search"><button>Buscar</button></form><div id="folders"></div><nav id="folder-pages"></nav><div id="files"></div><nav id="file-pages"></nav></section>
<section><h2>Selección</h2><div id="selection"></div><button id="clear" type="button">Limpiar selección</button></section>
<section id="dest-section"><h2>Destino</h2><p id="dest-label">Sin seleccionar</p><button id="choose" type="button">Elegir esta carpeta de destino</button><nav id="dest-crumbs"></nav><div id="dest-folders"></div><nav id="dest-pages"></nav><div id="name-section"><label for="zip-name">Nombre del archivo</label><input id="zip-name" maxlength="200" value="Respaldo.zip"><label for="archive-format">Formato</label><select id="archive-format"><option value="zip">ZIP</option><option value="tar">TAR</option><option value="tar.gz">TAR.GZ</option><option value="tar.bz2">TAR.BZ2</option><option value="tar.xz">TAR.XZ</option><option value="7z">7Z</option></select><p id="format-help">Los formatos adicionales requieren compatibilidad del motor Lambda. RAR solo extracción.</p></div></section>
<p id="status" role="status" aria-live="polite"></p><button id="run" type="button" disabled>Comprimir en S3</button><p id="job-feedback" role="status" aria-live="polite"></p><section><h2>Historial de archivos comprimidos</h2><button id="refresh-jobs" type="button">Consultar progreso</button><button id="refresh-files" type="button">Actualizar explorador</button><div id="jobs"></div></section><iframe id="preview" title="Explorador ZIP existente" hidden></iframe></main></body></html>
