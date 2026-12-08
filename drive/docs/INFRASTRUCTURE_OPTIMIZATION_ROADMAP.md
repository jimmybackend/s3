# Optimización de infraestructura ArcadeCloud — hoja de ruta maestra

Actualizado: 2026-12-08. Repositorio: `jimmybackend/s3`, rama base `main`.
Alcance: Drive (EC2 pequeño), procesamiento/Office (EC2 grande), S3 y convivencia con Campus Vida Plena.
**Fuente de verdad operativa:** código auditado + métricas observadas en cada nodo; las observaciones de producción aportadas por el operador se distinguen de las comprobaciones independientes y de las pruebas CI.

## Convenciones
- Estados válidos: Pendiente · En análisis · Implementado · Pruebas aprobadas · Fusionado en main · Desplegado · Verificado en producción · Bloqueado.
- Un documento fusionado **no** confirma que un cambio funcional esté desplegado.
- Evidencia de código: revisión del contenido real de `main` y de los scripts CLI el 2026-12-08. El operador ejecutó la intervención de systemd en Drive; no se han ejecutado pruebas de carga reales.

## Fases y estado

Estado al 2026-12-08, con evidencia de terminal y aceptación funcional comunicadas por el operador. Las notas históricas posteriores conservan su contexto temporal; no describen necesariamente la configuración vigente.

| Fase | Trabajo | Estado | Evidencia y siguiente aceptación |
| --- | --- | --- | --- |
| 1 | Auditoría del almacenamiento local | Parcial; intervención operativa aplicada | Temporales persistentes y coordinación CLI configurados; inventario exhaustivo y recuperabilidad aún pendientes |
| 2 | Distribución del almacenamiento local en Mi nodo | Verificada en producción según operador | PRs #663 y #664; preservar métricas parciales y permisos mínimos |
| 3 | Protección contra saturación | Fusionada y desplegada; aceptación parcial | PR #638; falta prueba de reservas simultáneas reales |
| 4 | Generación ZIP sin disco pequeño | Parcial | ZIP pequeño aprobado por operador; no se demuestra eliminación de originales locales ni delegación pesada |
| 5 | FederationCloud | Fusionada y desplegada; aceptación parcial | Ejecución natural de Federation Sync correcta tras #662; falta transferencia real e integridad multinodo |
| 6 | Multimedia en nodo grande | Implementación parcial | FastDrive sin modificaciones en esta intervención; falta aceptación específica |
| 7 | Office | Implementación parcial | Guardas existentes; falta aceptación y exclusión atómica del apagado frente a admisiones |
| 8 | Cachés y tareas temporales | Configuración aplicada; aceptación parcial | Upload Reconcile ejecutado correctamente tras #662; falta reconciliación/cancelación de tarea real y prueba de estados compartidos |
| 9 | Monitor de concurrencia | Instrumentación disponible | Recolector de cinco minutos informado activo; no añadir métricas sin necesidad; capacidad aún no validada |
| 10 | Múltiples dominios | Aceptación inicial en producción | Drive, MiChat, Campus y acceso a FastDrive sin encendido aprobados por operador; falta carga multidominio |
| 11 | Dimensionamiento | Aplicado según operador | t3.small, EBS 20 GiB, swap 1 GiB; medición puntual de memoria y prueba de capacidad pendiente |
| 12 | Pruebas de carga | Pendiente de autorización y entorno | LOAD_VALIDATION.md; etapas 5/10/25/50/100; 200 requiere autorización independiente |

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
- Las doce fases fueron abordadas a nivel de diseño o implementación; no se atribuye un porcentaje de cierre sin aceptación completa.
- Siguiente paso: pruebas funcionales dirigidas de estados compartidos, reservas, recuperación y transferencias; después preparar el entorno y autorización para LOAD_VALIDATION.md. No reiniciar la auditoría ni añadir monitores sin evidencia.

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

## Fase 3 — primera protección ZIP (rama independiente)
- Admisión antes de descargar: autorización por archivo, HeadObject para tamaño y ETag, GetObject condicionado por IfMatch, validación de tamaño, máximo 1000 objetos, presupuesto conservador de 3x origen + 64 KiB por entrada + 16 MiB; reserva del mayor entre 512 MiB y 10% del volumen. Sin medición válida se rechaza. Una operación ZIP simultánea por directorio temporal mediante flock no bloqueante, mantenida hasta limpiar el ZIP servido. HTTP 507 con orientación a FastDrive sin encenderlo. No es reserva global: otros productores aún no coordinan y namespaces PrivateTmp/pools separados pueden tener locks independientes. POSIX y espacio del volumen deben verificarse. No cambia descargas directas S3. Prueba aislada añadida; CI y producción pendientes. La alerta modal y reanudación de selección siguen pendientes.

- Fase 3: respuesta HTTP 507 de capacidad con página HTML de solo lectura para descargas por formulario (Web OS y clásico), y confirmación para el cliente AJAX clásico. Enlace fijo HTTPS a FastDrive, sin claves ni selección en URL, sin orden de encendido; requiere reautenticación/selección si corresponde. Se conserva descarga normal por formulario y no se carga el ZIP entero en memoria en Web OS. Validación de UI y CI pendientes; no es modal integrado en Web OS. PR #637 y #638 siguen abiertos por fallos de arranque de CI; seguridad del último head #638 aprobada antes de este cambio.

### Fase 3 — coordinación inicial ZIP/FederationCloud
- Se reutiliza el mismo inode de bloqueo de admisión (nombre histórico .arcadecloud-zip-admission.lock) para réplicas entrantes e importaciones públicas multisource; presupuesto 3x tamaño + 16 MiB. Se mantiene el lease hasta completar almacenamiento y eliminar temporal, incluso ante excepción. Se conserva markRetry de réplicas. Se limpia salida multisource si falla el ensamblado. No se modifican hashes, autorización ni rutas S3. No es coordinación global: exige mismo directorio temporal, usuario POSIX y namespace. No cubre todavía drop ingress/share, multimedia ni Office (workspaces y crecimiento posterior requieren otra política). CI pendiente. Sin cambios AWS.

### Fase 3 — multimedia, apertura Office e ingress
- Media worker: ContentLength positivo y ETag obligatorios, IfMatch y tamaño verificado, admisión 3x + 16 MiB y lease hasta limpieza del workspace; mantiene autorización worker y preflight CPU/RAM existentes. Presupuesto es estimación, no cuota de salida FFmpeg. Office: admisión previa a descarga/rename y comprobación de tamaño; libera al instalar documento, no controla crecimiento durante edición. FederationDrop ingress: lease antes de descarga y hasta limpieza tras almacenamiento, conserva reintentos. Share de tamaño desconocido sigue pendiente (no reservar ciegamente 5 GiB para archivos pequeños).
- Opción ARCADECLOUD_DISK_ADMISSION_LOCK_DIR: directorio privado 0700 del mismo usuario, provisionado externamente; lock por device, permite coordinar rutas distintas en mismo volumen bajo mismo usuario y namespace. Sin configuración conserva lock por directorio. No se ha configurado en EC2; no coordina usuarios distintos ni todos los productores; falta política común y cuotas. Pruebas CI pendientes, sin cambios AWS.

### Fase 3 — reservas concurrentes y Share
- Con directorio privado ARCADECLOUD_DISK_ADMISSION_LOCK_DIR configurado, mutex por dispositivo serializa admisión; cada tarea mantiene flock exclusivo en lease individual con presupuesto, sin expiración por reloj. Se suman presupuestos activos completos (conservador, puede contar espacio ya escrito), se descartan leases sin bloqueo bajo mutex, máximo 256 registros. Sin configuración se conserva bloqueo exclusivo anterior. No coordina usuarios POSIX distintos ni productores no integrados. snapshot agregado devuelve comprometido, libre, reserva y admisible conservador; falta integrar visualmente Mi nodo después de reconciliar PR #637.
- Share: GET firmado existente, no HEAD presigned; valida Content-Length positivo en encabezados HTTP 200 antes de escribir cuerpo, adquiere lease y limita bytes al tamaño anunciado, verifica igualdad al terminar; mantiene lease hasta subida y cleanup. Tamaño desconocido se rechaza. Conserva HTTPS y validación de destinos. CI pendiente; no se configuró producción.

### Fase 3/9 — métricas de reservas en Mi nodo
- Integra snapshot agregado del volumen de Drive en NodeRuntimeStatusService exclusivamente superadmin; publicSnapshot conserva allowlist sin disk_admission. Tarjeta independiente en so-node.js: libre físico, reserva, presupuesto comprometido, leases activos y admisible conservador. No crea mutex desde snapshot; si falta configuración o mutex, muestra no disponible. Sin rutas ni identificadores. La rama #638 parte de main anterior a #637; conservar polling 60 s y tarjeta de distribución al reconciliar ambos PR.
- Prueba añadida: admisión simultánea, rechazo sobre presupuesto, liberación parcial y total, proceso PHP independiente terminado abruptamente y recuperación. Pruebas escritas, ejecución CI pendiente. No se modificó AWS. La métrica cubre únicamente volumen y usuario POSIX visibles, no todas las instancias ni todos los productores.

### Consolidación
- Se integra el contenido del PR #637 en la rama #638 para validar ambas funcionalidades juntas, conservando polling de 60 s, distribución de disco y reservas. No implica merge en main. CI pendiente.

### Correcciones de CI de la rama consolidada
- Office: el mock HeadObject ahora proporciona ContentLength=3, consistente con el tamaño original del catálogo de prueba; limpia el lock exclusivo del workspace aislado. Se mantiene la prueba de IfMatch y el rechazo 412.
- DOM simulado: getElementById devuelve null cuando no existe ventana, sin cambiar lógica de producción.
- Federation Shares: cliente MariaDB usa --skip-ssl sólo para los contenedores aislados del runner en loopback, puertos 3306/3307. No cambia configuración de producción ni MySQL 8.
- Nuevas validaciones pendientes; no fusionar sin revisar resultados.

### Fusión y Fase 8 — exclusión de mantenimiento inicial
- PR #638 fusionado en main cafe3f0a647b con 18/18 workflows aprobados. PR #637 cerrado como redundante, nueve archivos verificados (seis idénticos, tres ampliados). No se ha verificado despliegue EC2.
- LocalDiskAdmission::acquireMaintenance toma lock exclusivo sin exigir espacio libre; modo compartido por dispositivo comprueba reservas activas bajo mutex y conserva mutex hasta finalizar; fallback usa inode histórico. ServerMaintenanceService adquiere gate para disk-clean, vuelve a comprobar fuentes existentes, espera si no puede adquirirlo, libera en finally y conserva cancelación previa. Corrige límite de 256 reservas y falla cerrado si no puede retirar un lease desbloqueado.
- Alcance limitado a productores coordinados por el mismo UID/configuración/namespace y volumen temporal. No garantiza exclusión de productores sin lease, otros usuarios, PrivateTmp distintos ni invocaciones directas del helper root. No ampliar prefijos de borrado todavía; falta reconciliar despliegue del helper y coordinación interusuarios, limpieza segura de JSON y métricas físicas. No se ejecutó limpieza ni se modificó AWS.
- Pruebas de exclusión bidireccional fallback y configurado añadidas al contrato de admisión. CI pendiente.

### Fase 8 — retención segura de tareas de subida
- PR #639 fusionado en main c43d2ab3e3fe tras siete workflows aprobados. No se ha verificado instalación EC2.
- UploadTaskStore: la antigua purga por mtime eliminaba incluso estados activos y no adquiría lease. La retención automática de siete días queda limitada a completed con fechas válidas y antiguas, relectura bajo lease no bloqueante, marcador .removed y eliminación real de JSON. Conserva running/pending/queued, failed (reconciliable/reintentable) y cancelled (puede exigir limpieza multipart explícita). Purga fuera del bloqueo de escritura para evitar deadlock; exploración acotada 512 entradas/25 ms, sin borrar symlinks ni registros desconocidos. Marcadores permanecen; falta política segura de caducidad y cursor de exploración para directorios grandes. No se modifican rutas S3 ni cancelación existente. Pruebas de retención y bloqueo añadidas al contrato Web OS. CI pendiente. No se ejecutaron borrados en producción.

### Fase 8 — cancelación explícita de subidas públicas fallidas
- PR #640 fusionado en main 8102ff6cf595, siete workflows aprobados. Para UP.php ordinario se ofrece cancelar también en estado failed; el store rechaza eliminar ese registro hasta cancelar, incluso por petición directa. Se reutiliza abortForTask bajo bloqueo existente (AbortMultipartUpload, no DeleteObject). Aviso de inactividad de 15 minutos sólo orientativo, no cancela automáticamente. Sin estado local se informa que las partes remotas no pudieron verificarse; no se afirma su eliminación. Identificadores de expedientes excluidos; no cambia su política. Pruebas de estado, eliminación física y clasificación añadidas. Falta reconciliar partes remotas huérfanas, carreras con URLs prefirmadas, otros tipos de subida y cachés. CI pendiente; no se ejecutó ninguna operación AWS ni producción.

### Fase 8 — presupuesto de miniaturas locales
- PR #641 fusionado en main 1734f2ec4916 con once workflows aprobados. PR #642 independiente aún pendiente; no se afirma instalación del helper.
- ThumbnailCacheBudget: presupuesto lógico de JPEG locales 256 MiB por directorio de caché, configurable ARCADECLOUD_THUMBNAIL_CACHE_BYTES (0 deshabilita lecturas/escrituras locales; máximo 2 GiB). TTL de lectura 7 días; máximo 16 MiB por entrada; conserva reserva de disco mayor entre 512 MiB y 10%. Exclusión de escritores con lock global no bloqueante y evicción bajo lock por entrada no bloqueante; nunca borra locks, originales, derivados S3 ni otros tipos de archivo. Escaneo 20.000 entradas/150 ms, hasta 128 evicciones; si inventario incompleto, contención o cuota insuficiente, omite escritura local y conserva respuesta de miniatura. No es cuota física de todo el directorio: locks, temporales antiguos y metadatos quedan fuera. Directorios grandes pueden requerir reaper incremental posterior; falta validar UID/namespace de producción. TTL elegido como valor inicial, puede incrementar lecturas de derivados S3. No cambia autorización ni generación de miniaturas. Pruebas aisladas añadidas a Web OS; CI pendiente. Sin AWS ni despliegue.

### Fase 8 — límites de caché de costos e IA
- #642 fusionado 1e84b671297e (10/10 CI), #643 fusionado 7c565b695678 (5/5 CI). Helper instalado aún no verificado.
- CostCacheBudget compartido: 32 MiB de JSON reconocidos, entrada máxima 256 KiB, lectura TTL 1h, retirada de entradas distintas del destino con antigüedad >=24h bajo lock global; hasta 4096 entradas/50ms y 128 retiradas. Si falta capacidad o inventario, omite escritura; no modifica permisos de consulta ni llama AWS desde limpieza. No cubre temporales históricos/metadatos.
- BookLayoutStore: 128 MiB de resultados, reserva 2 MiB por nueva inferencia bajo budget.lock, inventario máximo 12000 entradas/100ms, reserva física max(512 MiB,10%). Conserva resultados y budget.json, sin TTL destructivo. Si no cabe, rechaza antes de consumir presupuesto o llamar proveedor; resultados existentes siguen disponibles. Resultado excepcional >2 MiB se rechaza tras llamada, contador se conserva; no garantiza contabilización posterior si almacenamiento falla. Pruebas añadidas a contratos existentes; CI pendiente. Sin AWS ni producción.

### Fase 9 — presión operativa local
- #645 fusionado en main 3de813ffc8e2 con 4/4 CI. #646 aún 11/12 (Android pendiente al consultar); su documentación complementaria deberá integrarse tras merge.
- NodeOperationalPressure calcula estados independientes RAM (85/92%), disco (80/90%), FPM respecto al máximo configurado (80/95%, cola positiva advierte), MariaDB (80/95%) y reserva admisible (cero crítico). Cobertura incompleta explícita; no convierte ausencia en cero. NodeCapabilityService añade indicadores de validez sin alterar API existente. Reutiliza muestras ya obtenidas, sin nuevos sondeos AWS/DB; exclusivo superadmin, sin exposición en publicSnapshot. Mi nodo distingue categorías de actividad y reservas, muestra enlace fijo FastDrive sólo como recomendación cuando hay presión, no comprueba nodo remoto, no enciende EC2 ni cambia admisión. No estima usuarios máximos; depende de configuración real y pruebas de carga. CI pendiente, sin despliegue.

### Fase 9 — contadores por subsistema
- #646 fusionado 3661ef151500 (12/12 CI), #647 fusionado dbc54d43d65d (7/7 CI). Véase PHASE8_ZIP_ORPHAN_WORKSPACES.md para protocolo y limitaciones de temporales. No se verifica producción.
- NodeOperationCounts muestra leases ZIP/Federation activos por UID/namespace (un espacio multisource cuenta una vez), inspección acotada de JSON de subidas sin modificar estado (pendiente, running reciente, running sin confirmación), estados multimedia de cola compartida, sesiones Office por InstanceId local y lock de formato IA (incluye caché; no inferencias facturadas). No suma cifras heterogéneas ni atribuye cola compartida a un nodo. IA externa sin contador fiable, se muestra desconocida. Exclusivo superadmin, no nuevas consultas AWS. Dos consultas SQL agrupadas, sin cambios de esquema. Escaneo ZIP/Federation 1024 entradas/50ms por tipo; uploads 2048/50ms, 64KiB/JSON; parcial como mínimo observado; ausencia de directorio/permiso no equivale a cero. Pruebas ampliadas, CI pendiente. Falta instrumentar trabajadores multimedia por nodo y operaciones IA externas, verificar namespace y prueba de carga.

### Fase 9 — historial de presión observado
- #648 fusionado 34e8de47a41f (7/7 CI). NodePressureHistory registra agregados únicamente al consultar Mi nodo como superadmin; intervalo mínimo 300s, retención 7d, máximo 2016 muestras/1 MiB por identidad EC2 verificada. Directorio privado local configurable ARCADECLOUD_NODE_HISTORY_DIR, por defecto temporal; puede perderse al reiniciar o limpiar el host. No hay daemon, consultas AWS adicionales, ni cambios DB. Lock no bloqueante, escritura atómica, reserva física max(512 MiB,10%), fallo conservador. Resumen min/media/max y número de muestras válidas por métrica; últimas 288 muestras en API, últimas 12 en UI, sin rellenar huecos. No es serie continua ni estimación de usuarios. Falta muestreo autónomo explícitamente habilitado, validación en EC2 y prueba de carga. CI pendiente.

### Fase 9 — recolector autónomo opcional
- #649 fusionado 466e2cae6401 (7/7 CI). CLI no-root, sin bootstrap web ni SDK, reutiliza diagnóstico local y deshabilita CloudWatch explícitamente; IMDSv2 local identifica EC2. MariaDB queda desconocida en muestras timer por no abrir conexión (web conserva medición). Plantillas systemd oneshot/calendario 5min, timeout20s, PHP64MiB, prioridad baja, activación manual. Directorio persistente privado /var/lib/arcadecloud-node-history si provisionado; historial anterior no migrado. Verificar UID, entorno, namespace y volumen antes de activar. No se ejecutó en EC2. Véase NODE_PRESSURE_COLLECTOR.md. CI pendiente.

### Fase 10 — inventario multidominio inicial
- #650 fusionado 01990f1e2a11 (7/7 CI); timer no instalado. NodeDomainInventory lee únicamente configuración fija del pool Drive, sin ejecutar comandos ni aceptar rutas del navegador; muestra modo y máximo configurado, no capacidad efectiva. Chat/Campus desconocidos; no hay comprobación de routing. Exclusivo superadmin, sin nuevas consultas AWS/DB. Documento MULTIDOMAIN_ISOLATION.md con evidencia del instalador, inventario previo, diseño y rollback. Sin cambios en otros repositorios ni EC2. CI pendiente; falta inventario efectivo y aprobación de cambios de configuración.

### Fase 11 — dimensionamiento inicial
- #651 fusionado 8c6f55f83a05 (7/7 CI). Referencias de tarifas AWS us-east-1 y escenario micro/small + gp3, presupuesto RAM hipotético y criterios de aceptación documentados en NODE_SIZING.md. No se midieron EC2 ni se modificaron recursos. No afirmar región, tamaño EBS o costo efectivo sin evidencia; ampliación requiere aprobación explícita. Fase 12 pendiente.

### Fase 12 — preparación de pruebas controladas
- #652 fusionado 516978445c4a (3/3 CI). Protocolo de carga y aceptación en LOAD_VALIDATION.md; herramienta Python estándar acotada a fixture loopback, sin destinos arbitrarios, sin AWS ni credenciales; CI prueba 5/10 VUs sintéticos y rechazo de fixture no marcado. Escalones disponibles 5/10/25/50/100. No equivale a carga de aplicación. Pruebas reales pendientes de autorización y entorno aislado, métricas de cobertura, verificación de despliegue y criterios de aceptación. No declarar capacidad máxima ni cierre operativo. Se han abordado las 12 fases a nivel de diseño/código, no todas están completadas ni verificadas.


## Consolidación operativa — 2026-12-08

### Coordinación CLI y despliegue
- Evidencia: capturas de terminal proporcionadas por el operador. HEAD instalado en Drive: `536f05aba7c35e37d76cbd8893064c7d4e89cbb1` (#665). No se certifica por ello el comportamiento de todos los procesos.
- PR #662: tres drop-ins `90-runtime-coordination.conf` instalados para arcadecloud-federation-sync, arcadecloud-upload-reconcile y arcadecloud-drive-node-sync. User/Group nginx, PrivateTmp conservado, sys_temp_dir y TMPDIR explícitos en /var/lib/arcadecloud-drive-tmp, directorio de admisión configurado en /var/lib/arcadecloud-disk-admission. Se conservaron argumentos originales y archivos de entorno. Respaldo privado de unidades en el nodo, creado a las 11:19:51 UTC. No se publican secretos ni contenidos de estados.
- Federation Sync: ejecución 11:20:57 UTC, código 0, success. Upload Reconcile: 11:20:02–11:20:03 UTC, código 0, success. Node Sync: unidad configurada, sin ejecución demostrada; no forzar sincronización completa. Código 0 no prueba procesamiento de una tarea real ni coordinación efectiva de locks.
- Temporizadores de Federation Sync y Upload Reconcile restaurados; FastDrive Idle, Polly y Transcribe observados activos. No se modificó la EC2 grande.
- Inventario visible antes de aplicar: cuatro JSON (login-rate y presencia), sin JSON de tareas encontrados en las rutas inspeccionadas. No garantiza ausencia histórica en namespaces privados o rutas no inspeccionadas; no borrar ni migrar locks o estados por esta evidencia.
- Medición puntual posterior: 1909 MiB RAM visible, 414 MiB used según free, 1305 MiB available, 0 MiB swap usada de 1023 MiB. No es medición de capacidad concurrente.

### Aceptación funcional inicial por el operador (9/9)
1. Inicio de sesión en Drive.
2. Navegación entre carpetas.
3. Subida de archivo pequeño.
4. Descarga e integridad del archivo.
5. Generación ZIP pequeña.
6. Centro de tareas.
7. MiChat.
8. Campus Vida Plena.
9. Acceso a FastDrive sin encenderlo.

No se dispone de trazas detalladas, latencias ni resultados de concurrencia de estas pruebas manuales. No equivalen a una prueba automatizada ni demuestran la ruta directa S3, recuperación de tareas, transferencia FederationCloud, exclusión de reservas, ZIP grande, multimedia u Office.

### Siguiente aceptación
- Verificar una tarea real autorizada y su visibilidad/reconciliación web–CLI; cancelación y recuperación controladas; transferencia FederationCloud pequeña autorizada; reservas concurrentes sin saturar producción.
- Revisar el camino ZIP actual y la delegación pesada existente, sin ampliar alcance innecesariamente.
- Ejecutar el protocolo de LOAD_VALIDATION.md solamente en entorno representativo aislado y con autorización; no convertir el fixture loopback en generador contra producción. Registrar latencias, errores, CPU, RAM, swap, disco, reservas, FPM, DB y créditos CPU. No fijar validated_users sin evidencia.
- FastDrive requiere intervención y autorización independientes. Mantener supervisor y guardas actuales.
