<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'self'; img-src 'self'; media-src 'self' https:; connect-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'");
require_once dirname(__DIR__).'/app_bootstrap.php';
$app=\ArcadeCloud\Drive\Core\ApplicationKernel::app();
$session=$app->session();
$session->start();
if (!$session->isAuthenticated() || $session->userId()<1) {
    $session->closeWrite();
    http_response_code(401);
    echo 'Sesión no disponible.';
    exit;
}
$csrf=(string)$session->get('upload_csrf','');
if (!preg_match('/\A[a-f0-9]{64}\z/D',$csrf)) {
    $csrf=bin2hex(random_bytes(32));
    $session->set('upload_csrf',$csrf);
}
$session->closeWrite();
$e=static fn(string $v):string=>htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
?><!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ArcadeCloud Video Studio</title><link rel="stylesheet" href="css/studio.css?v=<?= (int)filemtime(__DIR__.'/css/studio.css') ?>"></head>
<body data-csrf="<?= $e($csrf) ?>">
<header><strong>ArcadeCloud Video Studio</strong><span>Editor MP4</span></header>
<main>
<section class="panel project-panel" aria-label="Administración de proyectos">
<h2>Proyecto</h2>
<div class="tools"><label>Nombre <input id="project-name" maxlength="100" value="Sin título"></label>
<button id="project-new" type="button">Nuevo proyecto</button><button id="project-save" type="button">Guardar</button><button id="project-copy" type="button">Guardar como</button><button id="project-open" type="button">Abrir proyecto</button></div>
<label><input id="project-auto" type="checkbox" checked> Guardado automático</label>
<p id="project-status" role="status" aria-live="polite">Proyecto nuevo, aún no guardado.</p>
<div id="project-picker" hidden><label>Proyectos guardados <select id="project-list" aria-label="Proyectos guardados"></select></label><button id="project-load" type="button">Abrir seleccionado</button><button id="project-cancel" type="button">Cancelar</button></div>
</section>
<section class="panel"><h2>Mis videos</h2><div class="tools"><input id="search" type="search" placeholder="Buscar videos" aria-label="Buscar videos"><button id="find">Buscar</button></div><div id="catalog" class="catalog"></div><div class="tools"><button id="previous">Anterior</button><span id="page"></span><button id="next">Siguiente</button></div></section>
<section class="panel viewer"><h2>Previsualización</h2><video id="preview" controls playsinline preload="metadata"></video><div class="tools"><button id="play">Reproducir secuencia</button><span id="preview-label">Selecciona una escena</span></div><small>La previsualización reproduce las escenas en orden; los efectos se aplican durante el renderizado.</small></section>
<section class="panel timeline-panel"><h2>Línea de tiempo</h2><div id="timeline" class="timeline"></div><p id="summary"></p><div class="tools"><label>Transición <select id="transition"><option value="none">Corte directo</option><option value="fade">Fundido cruzado</option><option value="fadeblack">Fundido a negro</option><option value="wipeleft">Barrido lateral</option><option value="slideleft">Deslizamiento</option></select></label><label>Segundos <input id="seconds" type="number" min="0.1" max="2" step="0.1" value="0.5"></label></div><section class="text-panel" aria-label="Editor de textos"><h2>Textos animados</h2><p><small>Cortina: inicio en el video base; añade su duración. Superposición: tiempos en el resultado final, incluidas las cortinas. Guarda cada capa antes de exportar.</small></p><canvas id="text-preview" width="640" height="360" aria-label="Vista previa del texto"></canvas><div class="text-fields"><label>Modalidad<select id="text-mode"><option value="overlay">Sobre video</option><option value="curtain">Cortina independiente</option></select></label><label>Inicio (s)<input id="text-start" type="number" min="0" max="599.9" step="0.1" value="0"></label><label>Final (s)<input id="text-end" type="number" min="0.1" max="600" step="0.1" value="3"></label><label>Fondo de cortina<input id="text-background" type="color" value="#101827"></label><label>Entrada<select id="text-entry"><option value="none">Sin efecto</option><option value="fade" selected>Fundido</option><option value="left">Desde izquierda</option><option value="right">Desde derecha</option><option value="up">Desde abajo</option><option value="down">Desde arriba</option></select></label><label>Salida<select id="text-exit"><option value="none">Sin efecto</option><option value="fade" selected>Fundido</option><option value="left">Desde izquierda</option><option value="right">Desde derecha</option><option value="up">Desde abajo</option><option value="down">Desde arriba</option></select></label><label>Animación (s)<input id="text-animationSeconds" type="number" min="0.1" max="2" step="0.1" value="0.5"></label><label>Texto<textarea id="text-value" maxlength="500" rows="3" placeholder="Escribe un título"></textarea></label><label>Tipografía<select id="text-font"><option value="sans">Sans serif</option><option value="serif">Serif</option><option value="mono">Monoespaciada</option></select></label><label>Tamaño relativo (%)<input id="text-size" type="number" min="2" max="15" value="6"></label><label>Color<input id="text-color" type="color" value="#ffffff"></label><label>Contorno<input id="text-outline" type="color" value="#000000"></label><label>Posición horizontal (%)<input id="text-x" type="range" min="0" max="100" value="50"></label><label>Posición vertical (%)<input id="text-y" type="range" min="0" max="100" value="50"></label><label><input id="text-bold" type="checkbox" checked> Negrita</label><label><input id="text-italic" type="checkbox"> Cursiva</label></div><div class="tools"><button id="text-add" type="button">Agregar capa</button><button id="text-update" type="button" disabled>Actualizar capa</button><button id="text-reset" type="button">Nueva capa</button></div><p id="text-status" role="status"></p><div id="text-layers"></div></section><section class="music-panel"><h2>Música de fondo (opcional)</h2><div class="tools"><input id="music-search" type="search" placeholder="Buscar música en S3" aria-label="Buscar música"><button id="music-find" type="button">Buscar audio</button><button id="music-clear" type="button">Quitar música</button></div><div id="music-catalog" class="catalog" hidden></div><div id="music-pages" class="tools" hidden><button id="music-prev" type="button">Anterior</button><span id="music-page"></span><button id="music-next" type="button">Siguiente</button></div><p id="music-label">Sin música de fondo</p><label>Volumen musical <input id="music-volume" type="range" min="0" max="100" value="15" disabled><output id="music-percent">15%</output></label><p><small>La música se mezcla al exportar; si termina antes del video, continúa únicamente el audio original. La previsualización no reproduce la mezcla.</small></p></section><div class="tools"><label>Calidad de renderizado <select id="quality"><option value="high">Alta</option><option value="balanced" selected>Equilibrada</option><option value="compact">Compacta</option></select></label></div><small>Si no hay ediciones y los formatos son compatibles, se conserva el video original sin recodificar, independientemente del perfil.</small><p>El MP4 final se guardará en la carpeta de la primera escena. Los originales no se modifican.</p><div class="tools"><button id="check">Consultar FastDrive</button><button id="render" disabled>Exportar MP4</button></div><p id="node" role="status"></p><label id="consent-wrap" hidden><input id="consent" type="checkbox"> Autorizo el encendido de FastDrive y su costo de uso.</label><p id="status" role="status" aria-live="polite"></p></section>
</main><script src="js/text-editor.js?v=<?= (int)filemtime(__DIR__.'/js/text-editor.js') ?>"></script><script src="js/studio.js?v=<?= (int)filemtime(__DIR__.'/js/studio.js') ?>"></script></body></html>
