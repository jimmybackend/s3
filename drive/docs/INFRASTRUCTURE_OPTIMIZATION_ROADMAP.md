# Optimización de infraestructura ArcadeCloud — hoja de ruta maestra

Actualizado: 2026-12-07. Repositorio: `jimmybackend/s3`, rama base `main`.
Alcance: Drive (EC2 pequeño), procesamiento/Office (EC2 grande), S3 y convivencia con Campus Vida Plena.
**Fuente de verdad operativa:** código auditado + métricas observadas en cada nodo; los valores de infraestructura proporcionados por el solicitante no se han vuelto a medir en producción.

## Convenciones
- Estados válidos: Pendiente · En análisis · Implementado · Pruebas aprobadas · Fusionado en main · Desplegado · Verificado en producción · Bloqueado.
- Un documento fusionado **no** confirma que un cambio funcional esté desplegado.
- Evidencia de código: revisión del contenido real de `main` el 2026-12-07. No se ha ejecutado ningún script en EC2 ni pruebas de carga.

## Fases y estado
| Fase | Trabajo | Estado | Evidencia y siguiente aceptación |
| --- | --- | --- | --- |
| 1 | Auditoría del almacenamiento local | En análisis | Hallazgos iniciales abajo; falta barrido exhaustivo de escrituras, retención y rutas activas |
| 2 | Distribución del almacenamiento local en Mi nodo | Implementado (parcial, CI pendiente) | Diseño y métricas reales con exclusión de solapamientos y caché; vista exclusiva superusuario |
| 3 | Protección contra saturación | Pendiente | Límites + reservas con pruebas de concurrencia |
| 4 | Generación ZIP sin disco pequeño | Pendiente | Sustituir camino local por streaming/Lambda/nodo grande con control de accesos y cancelación |
| 5 | FederationCloud | Pendiente | Integridad SHA-256, multipart/streaming, limpieza y compatibilidad |
| 6 | Multimedia en nodo grande | Pendiente | Verificar aislamiento y disponibilidad del worker |
| 7 | Office | Pendiente | Verificar ubicación, sincronización segura y retención de workspaces |
| 8 | Cachés y tareas temporales | Pendiente | Cuotas, caducidad y preservación de tareas activas |
| 9 | Monitor de concurrencia | En análisis | `drive/docs/NODE_CONCURRENCY.md` confirma instrumentación documentada; falta contrastar producción |
| 10 | Múltiples dominios | Pendiente | Medición por dominio/pool y aislamiento |
| 11 | Dimensionamiento | Pendiente | Comparar t3.micro/t3.small y EBS con mediciones/costos reales |
| 12 | Pruebas de carga | Pendiente | Escalones 5, 10, 25, 50, 100, opcional 200 en entorno controlado |

## Fase 1 — Auditoría inicial corroborada en el código

| Ubicación | Escritura / lectura local confirmada | Riesgo preliminar | Verificación que falta |
| --- | --- | --- | --- |
| `drive/src/Application/ZipDownloadService.php` | `ZipArchive` en `sys_get_temp_dir()` y `getObject(SaveAs=...)` de **cada** original; `TemporaryZip` recibe ZIP y temporales | **Crítico**: coexisten originales y archivo ZIP, sin presupuesto global confirmado | Revisar invocadores, cleanup, límites, casos grandes |
| `drive/src/Federation/FederationReplicaDownloader.php` | `tempnam()` + cURL escribe la réplica a archivo, hasta 5 GiB; valida tamaño y SHA-256 | **Crítico** para nodo pequeño si ejecuta réplicas | Inspeccionar todos los descargadores y política de concurrencia |
| `drive/src/Console/MediaProcessingWorkerCommand.php` | `getObject(SaveAs=sourcePath)`, límite fuente de 8 GiB; existe `assertFreeSpace()` con factor 2.25 | **Crítico** si el worker opera en nodo pequeño; no asumirlo | Confirmar rol, colas, ubicación del worker y volúmenes en producción |
| `drive/src/Office/OfficeDocumentStorageService.php` | Workspace configurable `ARCADECLOUD_OFFICE_WORKSPACE_ROOT`, predeterminado `/var/lib/arcadecloud-office/phase1-workspace`; descarga condicional `SaveAs` | **Alto** condicionado al nodo y al volumen | Confirmar nodo efectivo, archivos no sincronizados y limpieza |
| `drive/src/Media/ThumbnailService.php` | Cache privada local con directorios, archivos `.lock` y persistencia de previews; derivados también en S3 | **Medio** por crecimiento sin cuota confirmada | Localizar configuración de tamaño, expiración y ubicación |
| `drive/src/Upload/UploadTaskStore.php` | Estado JSON local por usuario; marcador `.removed`, leases y retención declarada 7 días | **Bajo/medio** por acumulación, con impacto funcional si se borra indebidamente | Verificar cron de reconciliación y eliminación efectiva |
| `drive/src/Book/BookLayoutStore.php` | Caché IA en `sys_get_temp_dir()/arcadecloud-book-layout-v1` | **Medio** | Cuota global, permisos, caducidad |
| `drive/src/Admin/DatabaseBackupService.php` | `tempnam(sys_get_temp_dir(), 'arcadecloud-db-')` para respaldo | **Alto** en respaldos grandes | Tamaño máximo, permisos, destino y limpieza |
| `drive/src/System/NodePresenceStore.php` | Presencia local en `sys_get_temp_dir()/arcadecloud-node-presence` con controles de permisos | **Bajo** | Rotación, expiración y tamaño real |
| `drive/src/System/NodeCapabilityService.php` | Ya mide capacidad total y libre por `disk_total_space` / `disk_free_space` | **Reutilizable** para Fase 2 | Distinguir errores de medición de cero; no contabilizar varias veces |
| `drive/src/Sync/SyncJobStore.php`, `drive/src/Upload/PublicMultipartUploadService.php`, `drive/src/Aws/FolderTextractJobStore.php` | Estados locales JSON detectados en búsqueda | **Medio** | Confirmar ubicación, cleanup y volumen |
| `drive/bin/federation_sync.php`, `drive/bin/sync_node_worker.php` | Archivos lock en temporal del SO | **Bajo** | Verificar que locks en uso nunca se eliminen |

### Inventario todavía pendiente para cerrar Fase 1
- Búsqueda exhaustiva y validación por rutas de ejecución de `tempnam`, `sys_get_temp_dir`, `file_put_contents`, `fopen`, `mkdir`, `ZipArchive`, `SaveAs`, `fwrite`, `rename`, `copy`, `move_uploaded_file`, `tmpfile` y creación de workspaces.
- Revisar `FederationMultiSourceDownloader`, `FederationShareDownloader`, `FederationDropIngressDownloader`, `FederationReplicaService` y `FederationPublicImportService`.
- Mapa de productores/consumidores por operación y separación por nodo; tamaños máximos, tiempo de vida, concurrencia, limpieza de éxito/error/cancelación y recuperabilidad.
- Verificar en producción las ubicaciones reales de `/tmp`, Nginx, PHP-FPM, MariaDB, logs, swap, cachés, JSON y Office; no asumir que están en el mismo filesystem.
- Identificar sobrescrituras, symlinks, rutas inaccesibles y permisos necesarios para un futuro monitor de solo lectura.

## Fase 2 — Criterios antes de escribir código
- Interfaz en **Mi nodo**, solo superusuario, reutilizando autenticación y estructura existentes; no exponer rutas privadas o secretos a clientes.
- Medición sobre categorías no solapadas (SO, aplicaciones, repos, DB, logs, swap, sesiones, miniaturas, IA, ZIP, FederationCloud, multimedia, tareas JSON, Office, otros, libre); las categorías que comparten árbol deberán usar partición/exclusiones reales en lugar de sumar `du` de padres e hijos.
- Mapeo de directorios basado en configuración real y raíces permitidas: no aceptar rutas de entrada del navegador, no seguir enlaces simbólicos y aplicar límites de profundidad, elementos, duración y permisos.
- Caché con TTL y bloqueo para evitar exploraciones completas cada 15 s; métricas no disponibles expresadas como `null` / «No disponible», nunca cero ficticio.
- Probar en entorno aislado árboles pequeños, anidados, inaccesibles y symlinks, y verificar acceso de usuario común vs. superusuario.
- No ejecutar automáticamente comandos privilegiados, sudo, `du /` ni cambios Nginx/PHP-FPM. Si una categoría exige permisos especiales, documentarlo y solicitar autorización antes de tocar la instancia.

## Seguridad, costos y despliegue
No cambiar IAM, SG, instancias, EBS, Nginx en producción ni recursos S3 sin autorización explícita. Las operaciones con archivos del usuario deben mantener permisos, integridad y aislamiento. Analizar efectos de GitHub Actions antes del merge. El puente `.github/workflows/arcadecloud-ec2-status-bridge.yml` y `tools/arcadecloud-aws-bridge/requests/current.json` puede consultarse para operaciones de lectura admitidas, sin disparar acciones de cambio.

## Historial de intervenciones
| Fecha | Fase | Objetivo | Cambios | Pruebas | PR / commit | Producción | Riesgos / pendientes |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 2026-12-07 | 1 (parcial) | Crear fuente maestra y documentar evidencia inicial de escrituras locales | `drive/docs/INFRASTRUCTURE_OPTIMIZATION_ROADMAP.md` | Revisión de archivos vía GitHub, sin tests de ejecución | Registrar al fusionar | Sin modificación | Falta auditoría exhaustiva y Fase 2 |

### Progreso
- Fase 1: **parcial**, sin porcentaje verificable hasta fijar el inventario total.
- Fases concluidas/12: **0/12 (0%)**. No se equipara «documentado» con «verificado en producción».
- Siguiente paso: completar clasificación de Fase 1 y luego implementar Fase 2 en PR independiente; medir sin comprometer la disponibilidad del EC2 pequeño.

## Seguimiento del PR #636 — 2026-12-07

- Comparación contra main d77c40b6fef0: el PR original solo añade la hoja de ruta.
- Activity and cost tracking validation: éxito. Security hardening: fallo en Composer audit por spomky-labs/otphp 11.5.1, GHSA-69fx-fc4h-wm83 (rango afectado >=11.5.1,<11.5.2); actualizar mediante Composer y verificar lock, no ignorar aviso.
- OOP final audit: PHP lint y límites de endpoints correctos; heurística detecta un endpoint con lógica, drive/os-preferences.php (confirmado en inventario generado de PR #625). Se traslada el comportamiento existente a OsPreferencesController manteniendo URL, método, sesión, CSRF, validaciones y persistencia; las pruebas de contrato apuntan al nuevo propietario de la lógica. Validaciones nuevas pendientes.
- Auditoría FederationCloud ampliada: FederationMultiSourceDownloader crea archivos arcadecloud-range-* y arcadecloud-multisource-* en temporal; durante ensamblado pueden coexistir partes y salida (cerca de 2 veces el tamaño del archivo, hasta 10 GiB nominales para 5 GiB). Revisa SHA-256 y elimina partes en finally. FederationShareDownloader escribe arcadecloud-share-* (máximo 5 GiB); FederationDropIngressDownloader escribe arcadecloud-drop-ingress-* (máximo 5 GiB). FederationReplicaService usa SourceFile para putObject y elimina temporal en finally; FederationPublicImportService usa descargador multisource y elimina temporal en finally. Falta verificar rutas de ejecución, concurrencia y recuperación ante terminación abrupta.
- Sin cambios AWS ni producción; Fase 1 sigue parcial, Fase 2 pendiente. No se atribuyen a producción los hallazgos estáticos.

### Validaciones y correcciones adicionales
- Commit 99c7cddb0f60: OOP final audit y Activity and cost tracking aprobados. Web OS contract falló por expectativa obsoleta de 20 minutos; main ya utiliza 30 minutos en JS y MediaWorkerNodeService (mínimo y defecto 1800 s). Se actualizan únicamente las dos expectativas, no el comportamiento de apagado.
- OTPHP: se actualiza únicamente la entrada de composer.lock de 11.5.1 a 11.5.2, con referencia oficial firmada 4305d0c70192fa1666df922f37c96eec3c157070 y requisitos idénticos corroborados en composer.json upstream. No se ejecutó Composer localmente: instalación, validación y auditoría CI pendientes. No se modifican restricciones ni otras dependencias.

### Decisión de arquitectura — admisión por capacidad (2026-12-07)
- Reutilizar NodeCapabilityService::evaluate y MediaWorkerNodeService (ya evalúa CPU, RAM, disco temporal y worker; contempla nodo remoto). El c7i.xlarge indicado por el propietario tiene 4 vCPU y 8 GiB nominales; validar recursos reales, disco y trabajos activos, no solo tipo de instancia.
- En Drive, antes de crear temporales grandes, evaluar requisitos reales de la operación en backend, reservar espacio de forma concurrente y rechazar de forma segura si no hay capacidad o la medición no está disponible. Mostrar aviso en español, razón general, opción de abrir FastDrive mediante el flujo autenticado existente y cancelar. No iniciar EC2 automáticamente ni exponer rutas, claves o infraestructura a usuarios comunes. En FastDrive repetir autorización y evaluación; no garantizar disponibilidad hasta verificarla.
- Aplicar por etapas: ZIP (FileAccessController::zip -> ZipDownloadService::create, actualmente descarga originales sin presupuesto de disco), FederationCloud, multimedia, Office. Subidas y descargas directas S3 no deben bloquearse solo por tamaño. No transferir archivos ni credenciales a través de parámetros URL; preservar selección mediante mecanismo autorizado y validado si se implementa.
- Criterios: capacidad insuficiente bloquea antes de descargar; disco desconocido falla cerrado; dos tareas no superan presupuesto; usuario normal recibe aviso sin datos privados; FastDrive apagado no se enciende sin autorización; operación pequeña sigue funcionando.
- CI del commit 7441da9eb037: Security hardening (OTPHP), OOP y Activity/cost aprobados; Web OS browser aprobado, contrato falló por expectativa antigua de Configuración en lanzador. Código actual abre Configuración desde menú contextual del escritorio mediante data-shell-action=settings y launchTarget(settingsWindow). Se actualiza esa expectativa sin modificar la interfaz. Nuevas pruebas pendientes. Fase 1 parcial; monitor y alertas adicionales aún no implementados.

- CI del commit 0d5b96ef2611: Security, OOP, Activity y navegador aprobados; contrato Web OS principal aprobado. El contrato web_os_pending_fixes_smoke.php exige intervalo obsoleto de 30 s; so-node.js usa 15 s con ventana abierta. Se ajusta solo la expectativa; nuevo monitor deberá usar caché independiente del polling. Nuevas validaciones pendientes.

### Fase 2 — primera implementación
- PR #636 fusionado en main 65712a8f5612 con cuatro workflows aprobados.
- Servicio NodeStorageBreakdownService: solo superusuario, APCu TTL 300 s y bloqueo, 20.000 entradas/0,8 s/profundidad 32, bloques asignados, mismo dispositivo, sin seguir symlinks, deduplicación hardlinks, exclusión de raíces anidadas. Sin APCu no se explora. Raíces obtenidas del código y convenciones Linux; rutas reales de DB/logs/apps deben verificarse por nodo. Datos no medidos nulos, parciales como límite inferior, resto sin clasificar (no equivale a otros archivos exactos). No se escanea / ni se usa sudo.
- Vista en Mi nodo y prueba de filesystem aislado integrada al workflow Web OS. CI y producción pendientes; Fase 1 sigue parcial y protección de admisión aún pendiente. No se modificó AWS.

### Ajuste de carga solicitado por el propietario
- Mi nodo: consulta al abrir y cada 60 s solo mientras visible; pausa al cerrar o minimizar; reanuda al restaurar. Se elimina consulta inicial con ventana cerrada y temporizador de barra de tareas; la barra conserva última muestra, no es un monitor en tiempo real cerrado. Se conserva actualización manual y tras acciones explícitas, sin sondeo por eventos de tareas. Cuenta regresiva local no fuerza consulta al llegar a cero. El caché de almacenamiento continúa en 300 s.
- CI inicial d6d61a3927b8: seguridad/OOP/costos aprobados; Web OS falló porque la condición de parcialidad de apps contaminaba una raíz Git explícita; se corrige y conserva prueba. Diagnóstico local falló por textos antiguos de MySQL; se alinea contrato con etiquetas presentes. Backup MariaDB falló por TLS requerido por cliente nuevo contra contenedor aislado sin TLS; --skip-ssl únicamente para comandos loopback del job MariaDB de CI, no producción. Nueva CI pendiente.

- Revisión 03273c52bdd5: GitHub Actions OOP startup_failure sin jobs, demás workflows no iniciados. Se detectó otro contrato obsoleto de 30 s en node_diagnostics_contract_smoke.php y descripción antigua de cuenta regresiva; se alinean con política de 60 s. No se desactivan pruebas ni protecciones. CI pendiente.
