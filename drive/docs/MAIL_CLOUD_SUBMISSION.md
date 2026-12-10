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
