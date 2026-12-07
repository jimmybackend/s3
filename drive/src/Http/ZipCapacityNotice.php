<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Http;

/** Static capacity response: never includes object keys, internal paths or exception details. */
final class ZipCapacityNotice
{
    public const FASTDRIVE_URL = 'https://fastdrive.esforzados.com/';
    public const MESSAGE = 'No hay capacidad disponible para preparar el ZIP en este nodo. Puedes volver e intentarlo más tarde o comprobar FastDrive.';

    public static function html(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ArcadeCloud · Capacidad insuficiente</title><style>
body{font:16px system-ui,sans-serif;background:#f3f5f8;color:#172132;margin:0;padding:24px}main{max-width:540px;margin:12vh auto;background:white;border:1px solid #dbe0e8;border-radius:14px;padding:28px;box-shadow:0 6px 24px #17213212}h1{font-size:24px;margin:0 0 18px}p{line-height:1.55}a{display:inline-block;padding:12px 18px;border-radius:8px;background:#1757a6;color:white;text-decoration:none;font-weight:600}small{color:#566171;display:block;margin-top:20px}
</style></head><body><main><h1>Capacidad insuficiente del nodo</h1><p>No hay capacidad disponible para preparar el ZIP en este nodo. La solicitud fue rechazada para proteger la estabilidad del servidor.</p><p>Puedes volver e intentarlo más tarde o consultar FastDrive y comprobar si está disponible. Es posible que debas autenticarte y seleccionar los archivos de nuevo.</p><a href="https://fastdrive.esforzados.com/" rel="noreferrer">Abrir FastDrive</a><small>Esta página no inicia automáticamente una instancia. Puedes cancelar cerrando esta pestaña o regresando con el navegador.</small></main></body></html>
HTML;
    }
}
