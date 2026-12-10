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
