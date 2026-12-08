# Consolidación posterior al dimensionamiento: coordinación CLI

Base: a42bbf1f2859b35517ae93894b0f0ca8d37bd0d6. Complementa las fases 1, 3, 5, 8, 10 y 12 de INFRASTRUCTURE_OPTIMIZATION_ROADMAP.md; no reinicia la hoja de ruta.

## Evidencia y alcance

Drive: t3.small, EBS 20 GiB, swap 1 GiB. Según el operador, PHP-FPM Drive utiliza nginx y un temporal privado en EBS; Federation Sync y Upload Reconcile todavía utilizan apache. Los instaladores de Federation y node-sync generan PrivateTmp=true y ejecutan PHP CLI sin -d sys_temp_dir. El reconciliador de subidas también tiene una plantilla con apache. Un resultado systemd OK no demuestra que el worker haya visto los registros web.

La coordinación exige el mismo UID, directorio temporal persistente, directorio de admisión y dispositivo. No desactivar PrivateTmp: un directorio explícito fuera de /tmp permite conservar el aislamiento. No cambiar globalmente el php.ini ni los pools de otras aplicaciones. No mover archivos históricos ni copiar locks vivos.

## Procedimiento de preparación (no modifica unidades)

Desde la instalación autorizada, ejecutar el generador de plan:

```bash
sudo bash drive/bin/plan_cli_runtime_coordination.sh nginx /var/lib/arcadecloud-drive-tmp /var/lib/arcadecloud-disk-admission
```

El generador sólo comprueba directorios privados existentes, UID, dispositivo y unidades instaladas. Imprime propuestas de drop-in para los tres productores/consumidores identificados: Federation Sync, node-sync y Upload Reconcile. No lee secretos, no ejecuta PHP de aplicación, no instala ni reinicia unidades. Las rutas y el usuario son argumentos por nodo, no valores universales. No aplicar el plan si el servicio existente usa un ExecStart diferente del esperado, credenciales no accesibles por el nuevo UID o estados activos.

Antes de aplicar: verificar usuario/grupo y acceso efectivo a las fuentes privadas de configuración, identidad Federation, rutas de tareas y archivos locales; conservar permisos de mínimo privilegio. Inventariar estados anteriores tanto en /tmp privado como en EBS (sin imprimir contenidos). Resolver migración de registros duplicados y presupuesto IA/login en una ventana sin escritores; conservar timestamps, no sustituir archivos nuevos por antiguos y no copiar inodes de locks. Respaldar configuraciones y estados de forma privada. No eliminar temporales antiguos.

Después de aprobación explícita, aplicar sólo los drop-ins revisados, comprobar systemd-analyze verify, recargar systemd y comprobar individualmente los servicios bajo su contexto real. Validar reservas compartidas, reconciliación de un registro de prueba y sincronización sin trabajos duplicados. El actualizador puede regenerar unidades base: los drop-ins se conservan por separado; verificar después de cada actualización. Para revertir, restaurar únicamente los drop-ins respaldados y recargar systemd, sin borrar estados.

Polly y Transcribe no se cambian en esta primera intervención: sus entrypoints no usan directamente sys_get_temp_dir; verificar dependencias y configuración efectiva antes de ampliar el alcance. FastDrive no se modifica ni se enciende. La capacidad de usuarios continúa pendiente de las pruebas de fase 12.
