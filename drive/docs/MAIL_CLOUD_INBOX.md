# Phase 6 — mailbox runtime and inbox

Base: phase 5 squash merge 1f1bce126b0a2465602b39deec6b3550d848c4c6. Disabled foundation; no deployment.

## Runtime admission contract

The existing password verification returns verified_pending without durable proof. OAuth exchange persists a generation after IMAP/SMTP probes, but this is not a runtime authorization. Neither may be treated as ready by the browser.

Implement a server-owned activation coordinator that binds successful fresh probes to owner, account, configuration revision, credential snapshot and OAuth generation. Recheck active Users status and current provider policy, institutional entitlement, revision and credential snapshot at the atomic transition. No client-supplied success boolean. Do not hold a database transaction during network probes. Reject stale evidence, disabled accounts, expired tokens and mismatched owners. Institutional IMAP readiness does not imply SES sending readiness. Runtime access must independently recheck these conditions, and must not expose decrypted credentials in HTTP output.

## Inbox contract

Reuse ReadOnlyImapSession and preserve mailbox + UIDVALIDITY + UID identity. Add bounded resumable pagination and header-only fetches, then folder special-use mapping, explicit message retrieval and safe rendering. No remote image loading or untrusted HTML in the desktop DOM. Add write operations separately with explicit user intent and capability checks. No global background polling.

## Validation gates

Disposable database integration for stale evidence, cross-owner access, inactive users, disable/reset races and OAuth generation changes; TLS fixture and real Dovecot tests for pagination and flags. Production runtime remains disabled until worker isolation, egress controls, limits and actual provider validation have been reviewed.

This commit records the implementation contract only; it does not implement activation or mailbox access.

## Seguimiento del PR #684, 10 de diciembre de 2026

| Alcance | Estado | Verificación y siguiente paso |
| --- | --- | --- |
| Fases 1–5 | Bases fusionadas en #678 a #682 | Sigue pendiente el instalador completo para un servidor nuevo. SES, consentimiento de proveedores, OAuth de Microsoft para cuentas personales y las credenciales de operación requieren validación específica. La ventana de Correo conserva su carga bajo demanda. |
| Fase 6, admisión y activación | Base en #683 y continuación en el borrador #684 | Revisar ambos cambios y validar la activación, las revocaciones y la separación entre IMAP y SMTP. |
| Fase 6, listado IMAP | Programado dentro del servicio autorizado | Continuación con UID exclusivo y UIDVALIDITY. Hasta cuatro búsquedas por página, incluso si no devuelve mensajes. LIST usa SPECIAL-USE cuando el servidor lo anuncia. FETCH usa BODY.PEEK con 4 KiB de encabezados por mensaje. Un encabezado truncado se devuelve sin campos y la detección de adjuntos es indicativa. |
| Fase 6, permiso institucional | Programado y probado con configuración local protegida | La lectura usa el interruptor de operación y la asignación por propietario. El registro sigue requiriendo su propio interruptor. |
| Fase 6, renovación OAuth | Programada para Gmail y Microsoft, al leer y con un margen de 120 segundos | Conserva el bloqueo compartido con la configuración y comprueba revisión, generación, alcance y estado antes de persistir. Una respuesta tardía de una cuenta revocada se descarta. Los fallos se devuelven al llamador. No hay reintento automático dentro de la petición. Revalidar la estrategia de recuperación de un token rotado cuyo proveedor respondió pero no pudo persistirse. |
| Fase 6, experiencia de usuario | Pendiente | Añadir lector MIME seguro, acciones con autorización específica, límites y aislamiento del proceso web, bandejas por cuenta y unificada, filtros y búsqueda, selección y pruebas de extremo a extremo. |
| Fase 7 | Pendiente | Redacción, borradores, contactos, adjuntos y envío con autorización independiente, resultados parciales, deduplicación y manejo de entrega incierta. |
| Fase 8 | Base de preferencias y rutas lógicas disponible | Implementar guardado individual, selección desde Drive, cuotas, tareas, respaldos y reconciliación. |
| Fase 9 | Pendiente | Administrador institucional y operaciones limitadas en el servidor. |
| Fase 10 | Pendiente | Auditoría, recursos y costos medidos, manuales finales, pruebas de recuperación y preparación de validación real. |

Cambios de este bloque en drive/src/Mail/Accounts, drive/src/Mail/Setup y drive/src/Mail/Transport. Las regresiones se agregan a las suites de transporte, base de datos y escritorio ya existentes en drive/tests. La prueba TLS local verificó ventanas dispersas, cambio de UIDVALIDITY, encabezados truncados, flags, atributos especiales y que el listado usa PEEK. También pasaron las pruebas PHP sin base de datos y las pruebas de escritorio en Node. El PHP local es 8.4.27. La prueba del servidor Dovecot/PHP 8.5 y la regresión SQL requieren resultados del PR en GitHub Actions. El directorio temporal local no pudo iniciar MariaDB porque su socket Unix requiere una capacidad que el ejecutor no admite.

Punto de partida verificado del PR #684: c8075f3dbd7d56dcbc5ed2850e0148a3dac6a1bd. Base main verificada: cc5eb916b4ff96bebbfa484add92b5d46a45d936. Este bloque continúa en el PR #684. La fase sigue en desarrollo. Las configuraciones externas, migraciones de producción y servicios productivos no se han cambiado.

### Bandeja por cuenta y vista de mensajes

El escritorio incorpora una bandeja por cuenta bajo el interruptor existente runtime_enabled. En el iframe de Correo, la interfaz permite verificar acceso IMAP, elegir carpetas, actualizar explícitamente, avanzar de página y abrir un mensaje. Los encabezados y textos se insertan como texto. El HTML se reconstruye a partir de elementos permitidos, sin atributos de origen, y se muestra en un iframe con sandbox y CSP de origen cerrado. El lector devuelve nombres y tamaños codificados de los adjuntos, sin ejecutar ni mostrar sus bytes. Además de mailparse y mbstring, la vista HTML requiere la extensión DOM de PHP 8.5.

El acceso JSON de inbox.php exige sesión, propietario, POST, CSRF y un cuerpo pequeño. El proceso libera la sesión antes de la red y usa exclusión en MariaDB por propietario y un máximo global de dos operaciones simultáneas por base de datos. Se aplica una pausa mínima entre solicitudes de red de una sesión. Un límite por base de datos supone que todos los procesos que sirven correo comparten el mismo servidor de escritura. Antes de habilitarlo, validar aislamiento del proceso PHP, salida de red, cuotas de temporales, parámetros de MariaDB, límites y latencia del nodo. La propiedad de la cuenta y su autorización se comprueban en el servicio de correo.

El commit dfcf5882337b3b7d49912e67965a9368d6c601db pasó la suite TLS en CI y el laboratorio de Dovecot con PHP 8.5 en AL2023. En ese commit, el contrato SQL falló al cargar prematuramente una clase en la prueba de configuración OAuth. La construcción se desplazó a la rutina que realmente renueva tokens de cuentas activas. La auditoría de dependencias de ese commit señaló dos avisos de Guzzle. Se actualizó exclusivamente Guzzle de 8.6.0 a 8.6.4 y su requisito PSR-7 de 3.6.0 a 3.6.1. La resolución local de Composer ya no detecta avisos. La suite local comprobó el lector con mailparse 3.1.8, y el workflow existente verifica la versión 3.1.9. El PR y los resultados en GitHub Actions son la referencia para validar el nuevo commit.

Siguiente bloque de fase 6: consulta unificada y búsqueda, filtros, acciones explícitas sobre mensajes, selección múltiple, descarga autorizada y validación completa de extremo a extremo. Después, continuar con el envío, archivado, administración institucional y auditoría. La rama sigue en borrador y la fase 6 no se ha fusionado. El servidor institucional y AWS permanecen fuera de las pruebas ejecutadas.

### Bandeja unificada, búsqueda, acciones y descarga

La bandeja unificada muestra las bandejas INBOX de las cuentas operativas con un cursor por cuenta. Consulta hasta tres cuentas por acción, de forma secuencial, y conserva hasta 250 mensajes en pantalla. El orden por fecha se aplica a los mensajes cargados. La búsqueda IMAP acepta UTF-8 y se ejecuta en los mismos intervalos acotados de UID. Los filtros consultan mensajes sin leer y marcados. En la vista de una cuenta se pueden seleccionar hasta 50 mensajes de una carpeta por operación.

La escritura IMAP usa una sesión separada. Antes del cambio comprueba UIDVALIDITY y la presencia de todos los UID. UID STORE cambia las marcas de lectura y seguimiento. Mover, archivar y enviar a papelera requieren UID MOVE. Los destinos de archivo y papelera se resuelven mediante SPECIAL-USE. El cliente no ejecuta un expurgado ni reintenta automáticamente una operación que tuvo un resultado incierto. La selección múltiple se aplica por cuenta y carpeta.

La descarga exige autorización de la cuenta, carpeta, UIDVALIDITY, UID y parte MIME. Solo entrega partes reconocidas como adjuntos mediante application/octet-stream con descarga explícita. El servidor mantiene el límite de concurrencia hasta cerrar el archivo temporal. El lector y la descarga usan BODY.PEEK. Los recursos externos del contenido HTML siguen bloqueados.

En el commit 79259fb9c04e640f26a830cfd2312c25346df752 pasaron los ocho workflows, incluidos el contrato SQL en MariaDB, la auditoría de dependencias y el laboratorio AL2023. Este bloque amplía las pruebas TLS con búsqueda UTF-8, flags, rechazo de UID obsoleto y MOVE sin fallback. El laboratorio Dovecot también comprueba cambios de lectura reversibles con un mensaje sintético. La suite de escritorio comprueba cursores independientes en la vista unificada, paginación, entradas rechazadas y el iframe de lectura. La suite MIME comprueba que los adjuntos se extraen a un temporal y que las partes del cuerpo no se entregan como adjuntos. Verificar estos contratos en el HEAD del PR #684 antes de fusionar. Gmail, Microsoft, SES y las configuraciones del nodo de producción requieren pruebas reales autorizadas.

### Fusión de la fase 6

El PR #684 pasó los ocho workflows en 760aa17b8049778eeea33ceb67e0a3cab0114a96. Los contratos de MariaDB y el laboratorio AL2023 pasaron en GitHub Actions. También se verificaron en Chromium a 1280 y 390 px la selección de cuenta y carpeta, el iframe del lector, la descarga, los cambios de estado y la bandeja unificada con un servidor simulado. GitHub fusionó por squash en d08e6b02be8c7370590c6082d696c43891786567. Se verificó el nuevo HEAD de main y que su árbol coincide con el contenido validado. No hubo despliegue ni verificación de buzones reales.
