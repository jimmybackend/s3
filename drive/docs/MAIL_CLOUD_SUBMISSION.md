# Fase 7. Redacción y envío

La bandeja de fase 6 quedó fusionada en d08e6b02be8c7370590c6082d696c43891786567 mediante el PR #684. El envío se desarrolla en feature/mail-cloud-phase7-submission y utiliza autorización adicional mediante submission_enabled, con valor predeterminado false.

## Primer bloque

| Componente | Estado | Archivos |
| --- | --- | --- |
| Generación MIME | Programada y probada localmente con texto, HTML, To, CC, CCO, respuesta y adjuntos sintéticos | drive/src/Mail/Submission/MailMimeComposer.php y drive/src/Mail/Transport/MailHtmlSanitizer.php |
| Permiso SMTP por cuenta | Programado con estado vigente de cuenta, propietario, proveedor, remitente, TLS y token OAuth | drive/src/Mail/Submission/MailSmtpAdmission.php, MailRuntimeSmtp.php y drive/src/Mail/Accounts/MailRuntimeSnapshotRepository.php |
| Deduplicación | Programada mediante un registro persistente con ID de envío y hash de contenido | drive/src/Mail/Submission/MailSubmissionRepository.php, MailSendCoordinator.php y drive/migrations/20261210_mail_cloud_submission.sql |
| Renovación OAuth al enviar | Programada, con el bloqueo y guardado generacional existentes y permiso SMTP específico | drive/src/Mail/Setup/MailOAuthRefreshCoordinator.php y MailOAuthDesktopProfile.php |
| Verificación en GitHub | Pendiente para el HEAD de la nueva rama | Suites existentes de transporte, PHP 8.5, Amazon Linux 2023 y MariaDB |

La composición genera mensajes de 7 bits y conserva el CCO solamente en el sobre SMTP. Las credenciales IMAP y SMTP se consultan por separado. Para SMTP personalizado se exige que la identidad SMTP coincida con la dirección remitente de la cuenta. Gmail y Microsoft requieren los alcances de envío de su proveedor. El transporte SMTP confirma destinatarios por separado y distingue respuesta de DATA aceptada, rechazada o incierta. Un envío en estado incierto conserva su ID de envío y el flujo nunca lo reintenta automáticamente. Si el proceso muere después de registrar el intento, una nueva solicitud recoge el estado en curso y no abre otro envío con ese ID.

## Requisitos de operación pendientes

La entrega institucional exige la asignación del buzón, institutional.smtp.enabled y submission_enabled. Usa un endpoint regional seguro de SES, con credenciales SMTP suministradas por el proceso mediante ARCADECLOUD_MAIL_SES_SMTP_USERNAME y ARCADECLOUD_MAIL_SES_SMTP_PASSWORD. Requiere verificar identidades autorizadas, sandbox y permisos reales de SES. No se han consultado credenciales ni modificado recursos productivos.

El orden de migración previsto es 20261209_mail_cloud_accounts.sql, 20261210_mail_cloud_oauth.sql y 20261210_mail_cloud_submission.sql, previa verificación del esquema y respaldo. El instalador no aplica esta migración ni activa el envío. Revisar retención y recuperación de registros antes de habilitarlo.

## Siguiente bloque

Integrar un controlador autenticado y la interfaz de redacción, incluyendo respuestas, reenvío, recuperación de borradores, firmas, contactos, adjuntos locales y selección desde Drive. Implementar copia de enviados y verificar el flujo completo de redacción, rechazo parcial, desconexión y prevención de duplicado. Dejar las pruebas con cuentas y buzones reales para una autorización de producción específica. Las fases 8, 9 y 10 permanecen pendientes. El seguimiento general está en MAIL_CLOUD_INBOX.md.

## Interfaz y copias enviadas

El segundo bloque incorpora Redactar dentro de la ventana de Correo, con remitente elegido entre cuentas del propietario, campos Para, CC y CCO, texto, HTML sanitizado, respuestas y reenvío. Los borradores viven en el catálogo de correo y las actualizaciones comprueban su versión para detectar dos ediciones en paralelo. Guardan el contenido y los destinatarios. Los archivos se seleccionan de nuevo al recuperar un borrador. Las firmas se consultan por cuenta y los contactos por propietario.

El selector de Drive reutiliza las carpetas y los archivos del catálogo de ArcadeCloud. Al enviar, se vuelve a verificar el propietario del objeto y su estado de acceso. S3 proporciona el tamaño y ETag antes de leer el objeto. La lectura condicionada, el spool temporal y la suma de archivos locales y de Drive se limitan a 10 archivos y 18 MiB de entrada. Nginx y PHP deben admitir la carga multipart prevista con límites explícitos antes de habilitar el endpoint.

Una vez confirmado el DATA de SMTP y registrado el resultado, el enviador intenta archivar la copia en la carpeta IMAP con atributo Sent, si la lectura para la cuenta está autorizada. Comprueba el Message-ID y registra el estado de la copia por separado. Gmail conserva su propia copia según la [documentación del proveedor](https://support.google.com/mail/answer/78892). Un fallo al copiar no cambia la aceptación SMTP. Después de una desconexión, la interfaz consulta el mismo ID de envío y conserva el resultado incierto sin reintentar.

El primer commit del PR #685, 3479540fac3d110e099afe45b2acd21bf5bd1409, pasó los nueve workflows. Para este segundo bloque, las pruebas locales cubren MIME, protocolo TLS, APPEND simulado, continuidad de la interfaz ante entrega incierta, navegación de Drive y un flujo de Chromium con borradores, adjuntos y un resultado SMTP parcial simulado. Los contratos SQL agregan versiones de borradores, cuentas y preferencias aisladas y almacenamiento independiente del estado de la copia. Confirmar los resultados del nuevo HEAD en GitHub antes de fusionar.

La fase 8 permanece pendiente. Incluye exportación al espacio de Drive, archivado programado y reconciliación con S3. Los borradores y el journal son datos privados de la base de la aplicación, requieren una política de retención y el respaldo protegido de la instalación. Los límites y casos de proveedores reales todavía requieren autorización fuera del laboratorio. No se aplicó la migración ni se usaron credenciales de producción.

### Fusión de la fase 7

Los diez workflows del PR #685 pasaron sobre 4a20a37325780f6cf6626b15c962cdb02a9d1f5f. GitHub fusionó el PR por squash en 38383718f2bc1d7b682fe659cd710ed662c579bb. Se comprobó el nuevo HEAD de main y su contenido. Chromium verificó el flujo de redacción, reapertura de borrador y selección de archivos en un servicio simulado. También se verificó con el SDK de AWS simulado que la descarga de Drive consulta al propietario y aplica el límite antes de iniciar GetObject con la versión esperada. Faltan las pruebas autorizadas con Gmail, Microsoft y SES y el despliegue productivo.
