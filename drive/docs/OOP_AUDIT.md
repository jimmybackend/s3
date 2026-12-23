# Auditoría OOP — ArcadeCloud Drive

> Generado automáticamente. No sustituye pruebas funcionales; detecta estructura y dependencias procedurales.

## Resumen

- PHP analizados: **879**
- PHP que ya contienen clases/interfaces: **488**
- PHP marcados para migración/revisión: **0**
- Tests PHP separados del objetivo OOP de runtime: **165**
- JavaScript analizados: **148**
- JavaScript que ya contienen clases: **131**
- JavaScript runtime marcados para migración/revisión: **0**
- Tests JavaScript separados del objetivo OOP de runtime: **27**
- JavaScript OOP con fachada `window` de compatibilidad: **8**
- Clientes AJAX detectados: **78** módulos / **156** llamadas
- JSON analizados: **13**; inválidos: **0**

## Criterio

- `src/` y `upload/`: lógica de negocio e infraestructura en clases.
- Entry points públicos: bootstrap + Controller/Service; sin SQL/AWS ni funciones globales.
- CLI: el archivo ejecutable puede ser procedural si es un wrapper delgado que delega en clases.
- Tests PHP/JavaScript: se auditan, pero no cuentan como deuda OOP del runtime.
- Vistas: pueden contener HTML; funciones JavaScript incrustadas no se confunden con funciones PHP.
- JavaScript: comportamiento en clases; `window` sólo como fachada de compatibilidad explícita.
- AJAX: es un mecanismo de transporte, no un paradigma; se revisa dentro de la clase cliente que lo posee.
- JSON: es un formato de datos, no código OOP; se valida sintaxis, tipo raíz y contrato en sus consumidores.

## PHP

| Archivo | Líneas | Tipo detectado | Clases | Sesión | DB | AWS/S3 | Observaciones |
|---|---:|---|---:|:---:|:---:|:---:|---|
| `Config-s3.php` | 324 | class/module | 1 | — | — | — | — |
| `db.php` | 51 | bootstrap | 0 | — | ⚠️ | — | — |
| `drive/activity_costs.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/actualizar_ruta.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/api/legal-content.php` | 5 | thin endpoint | 0 | — | — | — | — |
| `drive/api/legal.php` | 5 | thin endpoint | 0 | — | — | — | — |
| `drive/api/native.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/api/upload.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/app_bootstrap.php` | 62 | bootstrap | 0 | — | ⚠️ | — | — |
| `drive/aws.php` | 12 | thin endpoint | 0 | — | — | — | — |
| `drive/background_tasks.php` | 18 | thin endpoint | 0 | — | — | — | — |
| `drive/bin/activity_retention.php` | 9 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/arcadecloud-drive-admin-helper.php` | 1591 | class/module | 2 | — | ⚠️ | — | — |
| `drive/bin/arcadecloud-drive-updater.php` | 321 | class/module | 1 | — | — | — | — |
| `drive/bin/fastdrive_safe_worker_reload.php` | 54 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_catalog_migrate.php` | 18 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_drop_cleanup.php` | 19 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_endpoint_refresh.php` | 87 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_https_reconcile.php` | 474 | class/module | 1 | — | — | — | — |
| `drive/bin/federation_identity_backup.php` | 49 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_identity_init.php` | 33 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_identity_name.php` | 35 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_identity_restore.php` | 48 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_provider_request.php` | 90 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_replica_presence.php` | 21 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/federation_sync.php` | 37 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/folder_textract_worker.php` | 7 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/mail_cloud_archive_worker.php` | 32 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/mail_cloud_backup_cipher.php` | 86 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/mail_cloud_backup_restore_directory.php` | 41 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/mail_cloud_local_retention.php` | 35 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/mail_cloud_migrate.php` | 28 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/mail_cloud_verify_receipt.php` | 35 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/media_processing_worker.php` | 31 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/move_job_worker.php` | 11 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/node_pressure_collect.php` | 35 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/polly_reconcile.php` | 50 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/production_preflight.php` | 25 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/recycle_bin_expiry.php` | 16 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/recycle_bin_preflight.php` | 62 | thin cli entrypoint | 0 | — | ⚠️ | — | — |
| `drive/bin/recycle_bin_worker.php` | 36 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/server_maintenance_worker.php` | 7 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/sync_node_worker.php` | 75 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/sync_schema_migrate.php` | 17 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/sync_worker.php` | 11 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/transcribe_reconcile.php` | 57 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/upload_cleanup.php` | 11 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/upload_task_reconcile.php` | 21 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/workstation_health.php` | 35 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/zip_job_worker.php` | 16 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bin/zip_maintenance.php` | 23 | thin cli entrypoint | 0 | — | — | — | — |
| `drive/bloque_archivos.php` | 741 | view/entrypoint | 0 | ⚠️ | — | — | — |
| `drive/bloque_carpetas.php` | 226 | view/entrypoint | 0 | ⚠️ | — | — | — |
| `drive/bloque_footer.php` | 207 | view/entrypoint | 0 | ⚠️ | — | — | — |
| `drive/buscar_archivo.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/comprehend_archivo.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/costos_aws.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/crear_carpeta.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/create_folder_document.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/database-backup.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/dataword3d.php` | 569 | view/entrypoint | 0 | — | — | — | — |
| `drive/delete_multiple.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/descargar.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/descargar_archivo.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/descargar_zip.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/download.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/download_multiple.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/drive3d-background-upload.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/ec2-cron.php` | 39 | thin endpoint | 0 | — | — | — | — |
| `drive/ec2.php` | 1090 | view/entrypoint | 0 | ⚠️ | — | — | — |
| `drive/editor-legacy.php` | 757 | view/entrypoint | 0 | — | — | — | — |
| `drive/editor.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/eliminar_archivo.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/eliminar_carpeta.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/encriptar_archivo.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/fastdrive-control.php` | 164 | view/entrypoint | 0 | — | — | — | — |
| `drive/fastdrive-power.php` | 62 | thin endpoint | 0 | — | — | — | — |
| `drive/fastdrive-wake.php` | 189 | view/entrypoint | 0 | — | — | — | — |
| `drive/federationcloud/access-request.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/access-status.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/access.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/collection.php` | 12 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/create.php` | 13 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/drop-ingress.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/index.php` | 13 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/moderation-api.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/moderation.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/name-availability.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/node-admin.php` | 12 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/node.php` | 13 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/nodes.php` | 12 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/os-admin.php` | 16 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/portal.php` | 15 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/provider-admin.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/provider-presence.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/provider-request.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/providers.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/public-drive.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/register.php` | 12 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/replica-offer.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/replica-open.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/replica-resolve.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/replica.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/report-api.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/report.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/resolve.php` | 13 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/resource.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/search.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/share-drive.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/sync-pull.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/sync-push.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationcloud/sync-status.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationdrop/api.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationdrop/arcadelink.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationdrop/d.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationdrop/google-callback.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationdrop/google-login.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationdrop/google-logout.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/federationdrop/index.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/folder-suggestions.php` | 41 | thin endpoint | 0 | — | — | — | — |
| `drive/generar_token.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/generate_folder_detail.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/guardar_bloques_texto.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/guardar_texto.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/image-editor/folders.php` | 22 | thin endpoint | 0 | — | — | — | — |
| `drive/image-editor/index.php` | 29 | view/entrypoint | 0 | — | — | — | — |
| `drive/image-editor/picker.php` | 70 | view/entrypoint | 0 | — | ⚠️ | — | — |
| `drive/image-editor/save.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/image-editor/source.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/image-rotate.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/index.php` | 559 | view/entrypoint | 0 | — | — | — | — |
| `drive/leer_texto.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/listar_carpetas.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/login-error.php` | 7 | thin endpoint | 0 | — | — | — | — |
| `drive/login.php` | 99 | view/entrypoint | 0 | — | — | — | — |
| `drive/logout.php` | 14 | thin endpoint | 0 | — | — | — | — |
| `drive/mail/admin-setup-view.php` | 45 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/admin-setup.php` | 14 | thin endpoint | 0 | — | — | — | — |
| `drive/mail/archive-preferences-view.php` | 28 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/compose-view.php` | 90 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/custom-setup-view.php` | 28 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/desktop-window.php` | 19 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/inbox-view.php` | 86 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/inbox.php` | 45 | thin endpoint | 0 | — | — | — | — |
| `drive/mail/index.php` | 287 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/institutional-setup-view.php` | 16 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/oauth-begin.php` | 41 | thin endpoint | 0 | ⚠️ | — | — | — |
| `drive/mail/oauth-callback.php` | 51 | view/entrypoint | 0 | ⚠️ | — | — | — |
| `drive/mail/oauth-setup-view.php` | 11 | view/entrypoint | 0 | — | — | — | — |
| `drive/mail/remove-account.php` | 33 | thin endpoint | 0 | — | — | — | — |
| `drive/mail/setup.php` | 100 | thin endpoint | 0 | — | — | — | — |
| `drive/mail/submission.php` | 36 | thin endpoint | 0 | — | — | — | — |
| `drive/media_playlist.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/media_processing.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/migrations/20260930_add_users_os_preferences.php` | 13 | thin endpoint | 0 | — | — | — | — |
| `drive/mobile-capture-upload.php` | 75 | thin endpoint | 0 | — | — | — | — |
| `drive/mobile_capture.php` | 66 | view/entrypoint | 0 | — | — | — | — |
| `drive/move_multiple.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/move_task.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/move_task_status.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/mover_archivo.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/mover_carpeta.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/node-status.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/notebook-api.php` | 69 | thin endpoint | 0 | — | — | — | — |
| `drive/notebook.php` | 207 | view/entrypoint | 0 | — | — | — | — |
| `drive/office-gateway.php` | 747 | view/entrypoint | 0 | — | — | — | — |
| `drive/office-launch.php` | 94 | thin endpoint | 0 | — | — | — | — |
| `drive/office-viewer/api.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/office-viewer/index.php` | 91 | view/entrypoint | 0 | — | — | — | — |
| `drive/office-viewer/worker.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/os-preferences.php` | 7 | thin endpoint | 0 | — | — | — | — |
| `drive/personal_aws_bootstrap.php` | 86 | class/module | 1 | — | — | — | — |
| `drive/polly_cargar_texto.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/polly_list_voices.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/polly_task_status.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/polly_tasks.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/polly_tts.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/procesar_textract.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/procesar_textract_carpeta.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/profile.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/psesion.php` | 14 | thin endpoint | 0 | — | — | — | — |
| `drive/recycle-bin-api.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/recycle-bin.php` | 114 | view/entrypoint | 0 | — | — | — | — |
| `drive/rekognition_labels.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/relock_file.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/renombrar_archivo.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/renombrar_carpeta.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/s3.php` | 2376 | view/entrypoint | 0 | ⚠️ | — | — | — |
| `drive/server-console.php` | 12 | thin endpoint | 0 | — | — | — | — |
| `drive/server-settings.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/set_file_security.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/setup/api.php` | 15 | thin endpoint | 0 | — | — | — | — |
| `drive/setup/index.php` | 91 | view/entrypoint | 0 | — | — | — | — |
| `drive/so.php` | 2511 | view/entrypoint | 0 | — | — | — | — |
| `drive/src/Activity/AccountingProfile.php` | 35 | class/module | 1 | — | — | — | — |
| `drive/src/Activity/ActivityCostRecorder.php` | 158 | class/module | 1 | — | — | — | — |
| `drive/src/Activity/ActivityCostRepository.php` | 255 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Activity/ActivityCostService.php` | 177 | class/module | 1 | — | — | — | — |
| `drive/src/Activity/ActivityRetentionService.php` | 129 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Activity/AwsUnitPriceCatalog.php` | 111 | class/module | 1 | — | — | — | — |
| `drive/src/Activity/PollyTaskReconciler.php` | 319 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Activity/TranscriptionCostAttribution.php` | 117 | class/module | 1 | — | — | — | — |
| `drive/src/Activity/TranscriptionReconciler.php` | 496 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Activity/UserAwsAccounting.php` | 106 | class/module | 1 | — | — | — | — |
| `drive/src/Admin/ArcadeCloudUpdaterService.php` | 193 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Admin/DatabaseBackupService.php` | 74 | class/module | 1 | — | — | — | — |
| `drive/src/Admin/DatabaseSqlDumpWriter.php` | 537 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Admin/FastDriveControlService.php` | 327 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Admin/FastDriveWakeService.php` | 191 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Admin/ManagedRuntimeEnvironment.php` | 389 | class/module | 1 | — | — | — | — |
| `drive/src/Admin/NodeServiceControlService.php` | 51 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Admin/PrivilegedServerHelper.php` | 343 | class/module | 1 | — | — | — | — |
| `drive/src/Admin/ProductionPreflightService.php` | 228 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Admin/ServerConsoleService.php` | 262 | class/module | 1 | — | — | — | — |
| `drive/src/Admin/ServerMaintenanceJobStore.php` | 191 | class/module | 1 | — | — | — | — |
| `drive/src/Admin/ServerMaintenanceService.php` | 158 | class/module | 1 | — | — | — | — |
| `drive/src/Admin/ServerSettingsAdminService.php` | 211 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Admin/ServerTaskActivityProbe.php` | 72 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/AiFileSearchService.php` | 471 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ArchiveFormat.php` | 42 | class/module | 1 | — | — | — | — |
| `drive/src/Application/BackgroundWorkerLauncher.php` | 133 | class/module | 1 | — | — | — | — |
| `drive/src/Application/Drive3dBackgroundFolderService.php` | 72 | class/module | 1 | — | — | — | — |
| `drive/src/Application/DrivePageService.php` | 40 | class/module | 1 | — | — | — | — |
| `drive/src/Application/DrivePageViewModel.php` | 18 | class/module | 1 | — | — | — | — |
| `drive/src/Application/FileAccessService.php` | 133 | class/module | 1 | — | — | — | — |
| `drive/src/Application/FileKeyRotationService.php` | 68 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/FileListService.php` | 195 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/FileMutationService.php` | 223 | class/module | 1 | — | — | — | — |
| `drive/src/Application/FileSearchService.php` | 159 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/FolderDetailCatalogService.php` | 258 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/FolderDocumentService.php` | 324 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/FolderMutationService.php` | 367 | class/module | 1 | — | — | — | — |
| `drive/src/Application/FolderQueryService.php` | 243 | class/module | 1 | — | — | — | — |
| `drive/src/Application/MoveJobService.php` | 348 | class/module | 1 | — | — | — | — |
| `drive/src/Application/NativeDrivePolicy.php` | 38 | class/module | 1 | — | — | — | — |
| `drive/src/Application/NativeDriveService.php` | 41 | class/module | 1 | — | — | — | — |
| `drive/src/Application/OfficeViewerPolicy.php` | 52 | class/module | 1 | — | — | — | — |
| `drive/src/Application/PhpLintService.php` | 75 | class/module | 1 | — | — | — | — |
| `drive/src/Application/TemporaryZip.php` | 41 | class/module | 1 | — | — | — | — |
| `drive/src/Application/TextBlockDecoder.php` | 101 | class/module | 1 | — | — | — | — |
| `drive/src/Application/TextFileReconstruction.php` | 78 | class/module | 1 | — | — | — | — |
| `drive/src/Application/TextFileService.php` | 413 | class/module | 1 | — | — | — | — |
| `drive/src/Application/UploadDestinationService.php` | 56 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipCleanupPolicy.php` | 34 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipCompressionPlan.php` | 140 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipCompressionPublisher.php` | 125 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipCompressionReceipt.php` | 50 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipDownloadService.php` | 87 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipExplorerService.php` | 27 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipExtractionPublicationPlan.php` | 72 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipExtractionPublisher.php` | 122 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipJobReconciler.php` | 185 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipJobRequest.php` | 45 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipJobStore.php` | 273 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipJobWorker.php` | 121 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipLambdaExplorerService.php` | 187 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipManagerCatalog.php` | 49 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipRecoveryInspector.php` | 98 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipRecoveryPolicy.php` | 21 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipRecoveryService.php` | 81 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Application/ZipTaskPresenter.php` | 71 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipTemporaryCleanup.php` | 48 | class/module | 1 | — | — | — | — |
| `drive/src/Application/ZipWorkerLambda.php` | 35 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/AwsCostService.php` | 105 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/ComprehendFileService.php` | 230 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/CostCacheBudget.php` | 88 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/CostExplorerGateway.php` | 76 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/Ec2CostGuardService.php` | 116 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/Ec2CronLogger.php` | 28 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/Ec2Gateway.php` | 103 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/FileMetadataRepository.php` | 118 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Aws/FileRecordLocator.php` | 150 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Aws/FolderTextractJobStore.php` | 148 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/FolderTextractService.php` | 232 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Aws/GeneratedFileRepository.php` | 58 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Aws/PersonalAwsConfig.php` | 122 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/PersonalAwsRuntime.php` | 61 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/PersonalTotpService.php` | 44 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/PollyFileService.php` | 546 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/RdsGateway.php` | 233 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/RekognitionFileService.php` | 30 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/SesEmailService.php` | 29 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/TextractFileService.php` | 107 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/TranscriptionFileService.php` | 712 | class/module | 1 | — | — | — | — |
| `drive/src/Aws/TranslateFileService.php` | 60 | class/module | 1 | — | — | — | — |
| `drive/src/Book/BookAiLayoutService.php` | 49 | class/module | 1 | — | — | — | — |
| `drive/src/Book/BookLayout.php` | 33 | class/module | 1 | — | — | — | — |
| `drive/src/Book/BookLayoutStore.php` | 92 | class/module | 1 | — | — | — | — |
| `drive/src/Console/ActivityRetentionCommand.php` | 38 | class/module | 1 | — | — | — | — |
| `drive/src/Console/FolderTextractWorkerCommand.php` | 130 | class/module | 1 | — | — | — | — |
| `drive/src/Console/MediaProcessingWorkerCommand.php` | 1279 | class/module | 1 | — | — | — | — |
| `drive/src/Console/MoveJobWorkerCommand.php` | 155 | class/module | 1 | — | — | — | — |
| `drive/src/Console/ServerMaintenanceWorkerCommand.php` | 32 | class/module | 1 | — | — | — | — |
| `drive/src/Console/SyncWorkerCommand.php` | 182 | class/module | 1 | — | — | — | — |
| `drive/src/Console/UploadCleanupCommand.php` | 61 | class/module | 1 | — | — | — | — |
| `drive/src/Core/ApplicationKernel.php` | 38 | class/module | 1 | — | — | — | — |
| `drive/src/Core/BackgroundWorkerLease.php` | 97 | class/module | 1 | — | — | — | — |
| `drive/src/Core/DriveApplication.php` | 531 | class/module | 1 | — | — | ⚠️ | — |
| `drive/src/Federation/ArcadeLinkFileFormat.php` | 41 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/ArcadeLinkService.php` | 516 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederatedCatalogRepository.php` | 536 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederatedResourceRepository.php` | 117 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationAccessMessageCodec.php` | 193 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationAccessRepository.php` | 304 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationAccessService.php` | 242 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationCatalogService.php` | 217 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationCodec.php` | 54 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationConfig.php` | 129 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationContentFingerprintService.php` | 101 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationCustomsService.php` | 248 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDirectoryService.php` | 158 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDownloadAuditRepository.php` | 109 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationDropAccountRepository.php` | 145 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationDropConfig.php` | 130 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropEncryptedCookie.php` | 99 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropGoogleAuthConfig.php` | 113 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropGoogleAuthService.php` | 272 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropGoogleOidcClient.php` | 374 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropIngressCodec.php` | 111 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropIngressDownloader.php` | 86 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropIngressRepository.php` | 291 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationDropIngressService.php` | 395 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropRepository.php` | 452 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationDropService.php` | 890 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropStorageService.php` | 173 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropStripeCheckoutService.php` | 245 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropStripeClient.php` | 109 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropStripeWebhookVerifier.php` | 73 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationDropWorkerService.php` | 49 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationEndpointResolver.php` | 127 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationEventCodec.php` | 118 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationEventStore.php` | 304 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationException.php` | 20 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationGossipService.php` | 119 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationHttpClient.php` | 184 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationIngressQueueRepository.php` | 288 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationLocationSelector.php` | 66 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationModerationRepository.php` | 405 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationModerationSchemaService.php` | 103 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationModerationService.php` | 479 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationMultiSourceDownloader.php` | 369 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationNodeAdminService.php` | 231 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationNodeDescriptorValidator.php` | 108 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationNodeRepository.php` | 145 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationOriginStorageResolver.php` | 80 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationPeerSyncRepository.php` | 125 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationProviderAuthorizationRepository.php` | 275 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationProviderAuthorizationService.php` | 326 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationProviderGrant.php` | 101 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationPublicImportRepository.php` | 243 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationPublicImportService.php` | 190 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationReplicaDownloader.php` | 164 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationReplicaMessageCodec.php` | 154 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationReplicaPresenceService.php` | 129 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationReplicaRepository.php` | 294 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationReplicaResolverService.php` | 346 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationReplicaService.php` | 372 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationResolverService.php` | 185 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationResourceDeliveryRepository.php` | 104 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationResourceDeliveryService.php` | 87 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationSchemaMigrationService.php` | 149 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationSeedConfig.php` | 83 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationService.php` | 324 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationShareDownloader.php` | 222 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationShareDriveRepository.php` | 350 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Federation/FederationShareDriveService.php` | 256 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationSourceFailover.php` | 120 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationSyncConfig.php` | 36 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/FederationSyncCycleService.php` | 81 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/NodeIdentityBackupService.php` | 228 | class/module | 1 | — | — | — | — |
| `drive/src/Federation/NodeIdentityService.php` | 294 | class/module | 1 | — | — | — | — |
| `drive/src/Http/BinaryResponse.php` | 103 | class/module | 1 | — | — | — | — |
| `drive/src/Http/ByteRange.php` | 45 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/AbstractJsonController.php` | 95 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ActivityCostController.php` | 82 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ArcadeCloudUpdateController.php` | 55 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/AudioRecordingUploadController.php` | 108 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/AuthController.php` | 99 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/AwsCostController.php` | 61 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/AwsFileController.php` | 384 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/BackgroundTaskCompatibilityController.php` | 245 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Http/Controller/BackgroundTaskController.php` | 1209 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Http/Controller/DatabaseBackupController.php` | 50 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/Drive3dBackgroundUploadController.php` | 94 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationAccessController.php` | 123 | class/module | 1 | ⚠️ | — | — | — |
| `drive/src/Http/Controller/FederationCatalogController.php` | 144 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationCollectionController.php` | 128 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationController.php` | 270 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationDirectoryController.php` | 88 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationDropController.php` | 238 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationDropGoogleAuthController.php` | 120 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationDropIngressController.php` | 108 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationModerationController.php` | 120 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationNodeAdminController.php` | 46 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationOsAdminController.php` | 52 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationPortalController.php` | 44 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationProviderController.php` | 178 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationPublicImportController.php` | 68 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationReplicaController.php` | 211 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FederationShareDriveController.php` | 68 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FileAccessController.php` | 153 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FileKeyRotationController.php` | 36 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FileMutationController.php` | 150 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FileSearchController.php` | 107 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FileSecurityController.php` | 100 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FolderDetailCatalogController.php` | 34 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FolderDocumentController.php` | 73 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FolderMutationController.php` | 219 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/FolderQueryController.php` | 30 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ImageEditorSaveController.php` | 82 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ImageEditorSourceController.php` | 66 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ImageRotationController.php` | 70 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/LegacyUploadController.php` | 154 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/LegalDriveController.php` | 74 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/LoginErrorController.php` | 88 | class/module | 1 | ⚠️ | — | — | — |
| `drive/src/Http/Controller/MailAdminSetupController.php` | 173 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Http/Controller/MediaPlaylistController.php` | 35 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/MediaProcessingController.php` | 112 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/MoveJobController.php` | 205 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/NativeDriveController.php` | 86 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/NavigationController.php` | 42 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/NodeStatusController.php` | 156 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/OfficeDocumentController.php` | 53 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Http/Controller/OfficeViewerController.php` | 118 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/OfficeViewerWorkerController.php` | 30 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/OsPreferencesController.php` | 122 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/PersonalAwsController.php` | 110 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/PollyTaskController.php` | 347 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Http/Controller/PublicShareController.php` | 423 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/PublicSharedBrowserController.php` | 76 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/PublicUploadController.php` | 81 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/RecycleBinController.php` | 105 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ServerConsoleController.php` | 72 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ServerSettingsAdminController.php` | 73 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ShareController.php` | 85 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/StorageUsageController.php` | 28 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/SyncController.php` | 148 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/TextEditorController.php` | 269 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ThumbnailController.php` | 119 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/TranscriptionController.php` | 225 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/UploadCleanupController.php` | 76 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/UploadController.php` | 401 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/UserProfileController.php` | 115 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Controller/ZipJobController.php` | 72 | class/module | 1 | — | — | — | — |
| `drive/src/Http/JsonResponse.php` | 27 | class/module | 1 | — | — | — | — |
| `drive/src/Http/Request.php` | 122 | class/module | 1 | — | — | — | — |
| `drive/src/Http/ZipCapacityNotice.php` | 22 | class/module | 1 | — | — | — | — |
| `drive/src/Integration/LegalApiConfig.php` | 81 | class/module | 1 | — | — | — | — |
| `drive/src/Integration/LegalCatalogRepository.php` | 60 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Integration/LegalDriveService.php` | 184 | class/module | 1 | — | — | — | — |
| `drive/src/Integration/LegalFileGrantRepository.php` | 34 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Accounts/MailAccountRepository.php` | 81 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Accounts/MailAccountResetRepository.php` | 50 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Accounts/MailArchivePreferencesRepository.php` | 64 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Accounts/MailCredentialCipher.php` | 62 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Accounts/MailCredentialKeyFile.php` | 66 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Accounts/MailCredentialKeyring.php` | 57 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Accounts/MailCredentialRepository.php` | 53 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Accounts/MailCredentialRotationRepository.php` | 80 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Accounts/MailEndpointRepository.php` | 57 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Accounts/MailRuntimeAdmission.php` | 78 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Accounts/MailRuntimeImap.php` | 231 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Accounts/MailRuntimeSnapshotRepository.php` | 63 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Archive/MailArchiveJobRepository.php` | 136 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Archive/MailArchiveObjectRepository.php` | 102 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Archive/MailArchiveStore.php` | 330 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Archive/MailBackupCipher.php` | 125 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Archive/MailBackupDirectoryRestore.php` | 90 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Archive/MailBackupObjectReader.php` | 46 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Archive/MailHistoryIndex.php` | 128 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Archive/MailLocalRetention.php` | 36 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Archive/MailLocalRetentionRepository.php` | 57 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Archive/MailScheduledArchivePreferences.php` | 85 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Archive/MailScheduledArchiveWorker.php` | 222 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailAccountRemovalController.php` | 57 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailArchiveLayout.php` | 38 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailArchivePreferences.php` | 47 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailDesktopLaunch.php` | 53 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/MailInboxController.php` | 165 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailInboxRequest.php` | 92 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailLaunchPolicy.php` | 43 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailReaderUnavailable.php` | 20 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/MailRuntimeCapacity.php` | 58 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailAccessProbe.php` | 60 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailCloudSchemaMigrationService.php` | 114 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailCustomAccountSetup.php` | 66 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailCustomSetupInput.php` | 34 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailDesktopConfig.php` | 91 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailImapActivation.php` | 97 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailInstitutionalAccountSetup.php` | 53 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailInstitutionalEntitlements.php` | 49 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthAccountLock.php` | 38 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailOAuthClientSecretFile.php` | 56 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthDesktopAccount.php` | 35 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailOAuthDesktopProfile.php` | 50 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthExchangeCoordinator.php` | 72 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthHttpTransport.php` | 39 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthRefreshCoordinator.php` | 117 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthRequest.php` | 45 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthSetupAuthorization.php` | 53 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailOAuthState.php` | 51 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthTokenClient.php` | 69 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailOAuthTokenRepository.php` | 139 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailPasswordSetupVerification.php` | 81 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Setup/MailProviderCatalog.php` | 40 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailSetupAvailability.php` | 30 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Setup/MailSetupHttpGuard.php` | 18 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/SmtpConfig.php` | 120 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/SmtpEmailService.php` | 346 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Submission/MailComposePreferencesRepository.php` | 126 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Submission/MailDraftRepository.php` | 92 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Submission/MailDriveAttachments.php` | 86 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Submission/MailMimeComposer.php` | 178 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Submission/MailRuntimeSmtp.php` | 138 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Submission/MailSendCoordinator.php` | 44 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Submission/MailSmtpAdmission.php` | 63 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Submission/MailSubmissionController.php` | 221 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Submission/MailSubmissionRepository.php` | 171 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Transport/ExternalMailAddressPolicy.php` | 48 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/ExternalMailConnector.php` | 83 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/ImapTransport.php` | 25 | class/module | 0 | — | — | — | — |
| `drive/src/Mail/Transport/InstitutionalImapConnector.php` | 36 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/MailEndpoint.php` | 42 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/MailHtmlSanitizer.php` | 114 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/MailMessageReader.php` | 170 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/MailSasl.php` | 38 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/MailTlsSessionGuard.php` | 29 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/MailWire.php` | 67 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Transport/MailparseMimeDecoder.php` | 98 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/MimeDecoder.php` | 15 | class/module | 0 | — | — | — | — |
| `drive/src/Mail/Transport/ReadOnlyImapSession.php` | 447 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/SmtpSubmissionSession.php` | 144 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Mail/Transport/SmtpTransport.php` | 13 | class/module | 0 | — | — | — | — |
| `drive/src/Mail/Transport/StartTlsNegotiator.php` | 104 | class/module | 1 | — | — | — | — |
| `drive/src/Mail/Transport/WritableImapSession.php` | 217 | class/module | 1 | — | — | — | — |
| `drive/src/Media/DerivedImageAssetService.php` | 87 | class/module | 1 | — | — | — | — |
| `drive/src/Media/ImageEditor/ImageContainerPolicy.php` | 57 | class/module | 1 | — | — | — | — |
| `drive/src/Media/ImageEditor/ImageExportPolicy.php` | 65 | class/module | 1 | — | — | — | — |
| `drive/src/Media/ImageEditor/ImageFormatRegistry.php` | 71 | class/module | 1 | — | — | — | — |
| `drive/src/Media/ImageEditor/ImageRecoveryRepository.php` | 64 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Media/ImageEditor/ImageReplacementCoordinator.php` | 152 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Media/ImageEditor/ImageVersionedReplacement.php` | 71 | class/module | 1 | — | — | — | — |
| `drive/src/Media/MediaPlaylistRepository.php` | 49 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Media/MediaPlaylistService.php` | 67 | class/module | 1 | — | — | — | — |
| `drive/src/Media/MediaProcessingJobRepository.php` | 498 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Media/MediaProcessingService.php` | 181 | class/module | 1 | — | — | — | — |
| `drive/src/Media/MediaWorkerNodeService.php` | 916 | class/module | 1 | — | — | — | — |
| `drive/src/Media/MediaWorkerNodeSessionRepository.php` | 243 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Media/ThumbnailCacheBudget.php` | 164 | class/module | 1 | — | — | — | — |
| `drive/src/Media/ThumbnailService.php` | 654 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Media/VideoStudioCatalogService.php` | 41 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Media/VideoStudioDiagnostic.php` | 34 | class/module | 1 | — | — | — | — |
| `drive/src/Media/VideoStudioPlan.php` | 200 | class/module | 1 | — | — | — | — |
| `drive/src/Media/VideoStudioProjectService.php` | 134 | class/module | 1 | — | — | — | — |
| `drive/src/Media/VideoStudioTextPlan.php` | 46 | class/module | 1 | — | — | — | — |
| `drive/src/Media/VideoStudioTextRenderer.php` | 113 | class/module | 1 | — | — | — | — |
| `drive/src/Media/VideoStudioVisualPlan.php` | 77 | class/module | 1 | — | — | — | — |
| `drive/src/Media/VideoStudioVisualRenderer.php` | 94 | class/module | 1 | — | — | — | — |
| `drive/src/Notebook/NotebookAiImproveService.php` | 327 | class/module | 1 | — | — | — | — |
| `drive/src/Notebook/NotebookService.php` | 394 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeActivityProbe.php` | 57 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeDocumentSessionRepository.php` | 351 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeDocumentStorageService.php` | 614 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeGatewayService.php` | 175 | class/module | 1 | — | — | — | — |
| `drive/src/Office/OfficeLaunchTokenRepository.php` | 164 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeSchemaMigrationService.php` | 141 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeSessionLeaseRepository.php` | 219 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeSessionReconciler.php` | 287 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Office/OfficeUserContainerIdentity.php` | 66 | class/module | 1 | — | — | — | — |
| `drive/src/Office/OfficeWorkstationClient.php` | 178 | class/module | 1 | — | — | — | — |
| `drive/src/RecycleBin/RecycleBinException.php` | 9 | class/module | 1 | — | — | — | — |
| `drive/src/RecycleBin/RecycleBinService.php` | 578 | class/module | 1 | — | — | — | — |
| `drive/src/RecycleBin/RecycleCatalog.php` | 171 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/RecycleBin/VersionedObjects.php` | 147 | class/module | 1 | — | — | — | — |
| `drive/src/Security/AuthenticationRepository.php` | 101 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Security/AuthenticationService.php` | 55 | class/module | 1 | — | — | — | — |
| `drive/src/Security/Drive3dPreferenceSanitizer.php` | 184 | class/module | 1 | — | — | — | — |
| `drive/src/Security/FileSecurityRepository.php` | 92 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Security/FileSecurityService.php` | 183 | class/module | 1 | — | — | — | — |
| `drive/src/Security/LoginPageGuard.php` | 42 | class/module | 1 | ⚠️ | — | — | — |
| `drive/src/Security/LoginRateLimiter.php` | 164 | class/module | 1 | — | — | — | — |
| `drive/src/Security/OsPreferenceNodeResolver.php` | 40 | class/module | 1 | — | — | — | — |
| `drive/src/Security/PasswordChangeService.php` | 80 | class/module | 1 | — | — | — | — |
| `drive/src/Security/PasswordCredentialVerifier.php` | 35 | class/module | 1 | — | — | — | — |
| `drive/src/Security/PersonalToolAccessService.php` | 53 | class/module | 1 | — | — | — | — |
| `drive/src/Security/SessionManager.php` | 209 | class/module | 1 | ⚠️ | — | — | — |
| `drive/src/Security/SuperAdminReauthenticationService.php` | 89 | class/module | 1 | — | — | — | — |
| `drive/src/Security/UserDirectoryRepository.php` | 72 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Security/UserOsPreferencesRepository.php` | 138 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Security/UserOsPreferencesSchemaService.php` | 34 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Security/UserProfileRepository.php` | 117 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Security/UserProfileService.php` | 183 | class/module | 1 | — | — | — | — |
| `drive/src/Security/UserProfileValidator.php` | 96 | class/module | 1 | — | — | — | — |
| `drive/src/Setup/BootstrapSetupAuth.php` | 183 | class/module | 1 | ⚠️ | — | — | — |
| `drive/src/Setup/CanonicalDatabaseSchemaService.php` | 152 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Setup/SetupApiController.php` | 120 | class/module | 1 | — | — | — | — |
| `drive/src/Setup/SetupConfigurationService.php` | 182 | class/module | 1 | — | — | — | — |
| `drive/src/Setup/SetupEntryGuard.php` | 22 | class/module | 1 | — | — | — | — |
| `drive/src/Setup/SuperAdminBootstrapService.php` | 290 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Sharing/ShareAccessService.php` | 132 | class/module | 1 | — | — | — | — |
| `drive/src/Sharing/ShareException.php` | 22 | class/module | 1 | — | — | — | — |
| `drive/src/Sharing/ShareFileRepository.php` | 86 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Sharing/ShareLinkService.php` | 80 | class/module | 1 | — | — | — | — |
| `drive/src/Sharing/ShareObjectStorage.php` | 42 | class/module | 1 | — | — | — | — |
| `drive/src/Sharing/ShareTokenStore.php` | 182 | class/module | 1 | — | — | — | — |
| `drive/src/Storage/FileRecordRepository.php` | 180 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Storage/FolderMutationRepository.php` | 326 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Storage/FolderRepository.php` | 180 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Storage/MoveJobStore.php` | 340 | class/module | 1 | — | — | — | — |
| `drive/src/Storage/S3ObjectCopyService.php` | 74 | class/module | 1 | — | — | — | — |
| `drive/src/Storage/StorageObjectNameCodec.php` | 123 | class/module | 1 | — | — | — | — |
| `drive/src/Storage/StorageUsageService.php` | 119 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Storage/UserStoragePath.php` | 50 | class/module | 1 | — | — | — | — |
| `drive/src/Storage/UserStorageProvisioner.php` | 105 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Sync/NodeSyncService.php` | 126 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Sync/S3SyncService.php` | 265 | class/module | 1 | — | — | — | — |
| `drive/src/Sync/SyncJobStore.php` | 287 | class/module | 1 | — | — | — | — |
| `drive/src/Sync/SyncRepository.php` | 499 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Sync/SyncSchemaMigrator.php` | 114 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/System/ComputeNodeAdmissionLock.php` | 64 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/System/Ec2InstanceIdentityService.php` | 107 | class/module | 1 | — | — | — | — |
| `drive/src/System/LocalContainerCapabilityService.php` | 58 | class/module | 1 | — | — | — | — |
| `drive/src/System/LocalDiskAdmission.php` | 256 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodeCapabilityService.php` | 258 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodeConcurrencyService.php` | 113 | class/module | 1 | — | — | ⚠️ | — |
| `drive/src/System/NodeDomainInventory.php` | 60 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodeImageCapabilityService.php` | 57 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodeOperationCounts.php` | 113 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/System/NodeOperationalPressure.php` | 66 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodePresenceStore.php` | 54 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodePressureHistory.php` | 146 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodeRuntimeStatusService.php` | 579 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/System/NodeServiceCatalog.php` | 39 | class/module | 1 | — | — | — | — |
| `drive/src/System/NodeStorageBreakdownService.php` | 188 | class/module | 1 | — | — | — | — |
| `drive/src/System/ZipWorkDirectory.php` | 243 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/AdminMultipartUploadService.php` | 501 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/ChunkedUploadCleanupService.php` | 101 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/PublicDropzoneUploadService.php` | 144 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/PublicMultipartUploadService.php` | 317 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/PublicSharedBrowserRepository.php` | 61 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Upload/PublicSharedBrowserService.php` | 189 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/PublicUploadInvitation.php` | 55 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/SingleUploadService.php` | 153 | class/module | 1 | — | — | — | — |
| `drive/src/Upload/UploadCatalogRepository.php` | 186 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Upload/UploadCleanupService.php` | 294 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Upload/UploadTaskReconciler.php` | 117 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/Upload/UploadTaskStore.php` | 372 | class/module | 1 | — | — | — | — |
| `drive/src/View/ActivityCostPageRenderer.php` | 562 | class/module | 1 | — | — | — | — |
| `drive/src/View/Drive3dActionContextView.php` | 45 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/View/Ec2PanelHelper.php` | 69 | class/module | 1 | — | — | — | — |
| `drive/src/View/ExtractedTextReader.php` | 23 | class/module | 1 | — | — | — | — |
| `drive/src/View/FederationDropPageRenderer.php` | 229 | class/module | 1 | — | — | — | — |
| `drive/src/View/FederationModerationPageRenderer.php` | 73 | class/module | 1 | — | — | — | — |
| `drive/src/View/FederationOsAdminRenderer.php` | 201 | class/module | 1 | — | — | — | — |
| `drive/src/View/FederationPageRenderer.php` | 264 | class/module | 1 | — | — | — | — |
| `drive/src/View/FederationPortalRenderer.php` | 171 | class/module | 1 | — | — | — | — |
| `drive/src/View/FederationReportPageRenderer.php` | 70 | class/module | 1 | — | — | — | — |
| `drive/src/View/FileIconResolver.php` | 136 | class/module | 1 | — | — | — | — |
| `drive/src/View/FileViewHelper.php` | 108 | class/module | 1 | — | — | — | — |
| `drive/src/View/FolderTreeRenderer.php` | 143 | class/module | 1 | — | ⚠️ | — | — |
| `drive/src/View/PersonalAwsPageRenderer.php` | 169 | class/module | 1 | — | — | — | — |
| `drive/src/View/PublicSharedPageRenderer.php` | 104 | class/module | 1 | — | — | — | — |
| `drive/src/View/SharePageRenderer.php` | 247 | class/module | 1 | — | — | — | — |
| `drive/src/View/SyncStatusRenderer.php` | 14 | class/module | 1 | — | — | — | — |
| `drive/src/View/TranscriptReader.php` | 63 | class/module | 1 | — | — | — | — |
| `drive/src/View/UserIdentityPresenter.php` | 71 | class/module | 1 | — | — | — | — |
| `drive/src/View/UserProfileModalRenderer.php` | 127 | class/module | 1 | — | — | — | — |
| `drive/storage_usage.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/subir_archivo.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/subir_publico.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/sync_s3_to_db.php` | 5 | thin endpoint | 0 | — | — | — | — |
| `drive/sync_status.php` | 5 | thin endpoint | 0 | — | — | — | — |
| `drive/tests/accounting_profile_smoke.php` | 22 | test script | 0 | — | — | — | — |
| `drive/tests/activity_costs_smoke.php` | 217 | test script | 0 | — | — | — | — |
| `drive/tests/activity_retention_regression.php` | 67 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/arcadelink_bulk_contract_regression.php` | 71 | test script | 0 | — | — | — | — |
| `drive/tests/arcadelink_collection_regression.php` | 63 | test script | 0 | — | — | — | — |
| `drive/tests/archive_format_smoke.php` | 36 | test script | 1 | — | — | — | — |
| `drive/tests/aws_cost_attribution_safety_smoke.php` | 26 | test script | 0 | — | — | — | — |
| `drive/tests/book_ai_layout.php` | 46 | test script | 0 | — | — | — | — |
| `drive/tests/catalog_folder_paths_regression.php` | 63 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/chunked_upload_cleanup_regression.php` | 117 | test script | 1 | — | — | — | — |
| `drive/tests/compute_admission_lock_contract_smoke.php` | 33 | test script | 0 | — | — | — | — |
| `drive/tests/cost_cache_budget_test.php` | 20 | test script | 0 | — | — | — | — |
| `drive/tests/database_backup_contract_smoke.php` | 67 | test script | 0 | — | — | — | — |
| `drive/tests/database_backup_encoding_regression.php` | 46 | test script | 0 | — | — | — | — |
| `drive/tests/database_dump_full_integration.php` | 134 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/database_schema_contract_smoke.php` | 131 | test script | 0 | — | — | — | — |
| `drive/tests/dataword3d_contract_smoke.php` | 98 | test script | 0 | — | — | — | — |
| `drive/tests/drive3d_background_folder_test.php` | 37 | test script | 0 | — | — | — | — |
| `drive/tests/drive3d_native_action_context_test.php` | 23 | test script | 0 | — | — | — | — |
| `drive/tests/drive3d_surface_picture_test.php` | 61 | test script | 0 | — | — | — | — |
| `drive/tests/fastdrive_control_contract_smoke.php` | 72 | test script | 0 | — | — | — | — |
| `drive/tests/federation_access_message_smoke.php` | 72 | test script | 0 | — | — | — | — |
| `drive/tests/federation_catalog_event_smoke.php` | 60 | test script | 0 | — | — | — | — |
| `drive/tests/federation_customs_contract_smoke.php` | 82 | test script | 0 | — | — | — | — |
| `drive/tests/federation_delivery_history_contract_smoke.php` | 55 | test script | 0 | — | — | — | — |
| `drive/tests/federation_directory_smoke.php` | 102 | test script | 0 | — | — | — | — |
| `drive/tests/federation_download_audit_contract_smoke.php` | 23 | test script | 0 | — | — | — | — |
| `drive/tests/federation_drop_contract_smoke.php` | 115 | test script | 0 | — | — | — | — |
| `drive/tests/federation_drop_google_oidc_smoke.php` | 159 | test script | 0 | — | — | — | — |
| `drive/tests/federation_drop_ingress_smoke.php` | 117 | test script | 0 | — | — | — | — |
| `drive/tests/federation_drop_stripe_smoke.php` | 97 | test script | 0 | — | — | — | — |
| `drive/tests/federation_endpoint_resolver_smoke.php` | 95 | test script | 0 | — | — | — | — |
| `drive/tests/federation_https_contract_smoke.php` | 61 | test script | 0 | — | — | — | — |
| `drive/tests/federation_moderation_contract_smoke.php` | 146 | test script | 0 | — | — | — | — |
| `drive/tests/federation_node_name_admin_smoke.php` | 91 | test script | 0 | — | — | — | — |
| `drive/tests/federation_provider_smoke.php` | 76 | test script | 0 | — | — | — | — |
| `drive/tests/federation_public_download_failover_smoke.php` | 215 | test script | 0 | — | — | — | — |
| `drive/tests/federation_replica_reconnect_contract_smoke.php` | 81 | test script | 0 | — | — | — | — |
| `drive/tests/federation_replica_smoke.php` | 115 | test script | 0 | — | — | — | — |
| `drive/tests/federation_sequence_allocator_contract.php` | 50 | test script | 0 | — | — | — | — |
| `drive/tests/federationcloud_smoke.php` | 197 | test script | 0 | — | — | — | — |
| `drive/tests/file_copy_regression.php` | 96 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/file_mutation_csrf_regression.php` | 101 | test script | 2 | ⚠️ | — | — | — |
| `drive/tests/fixtures/legal_api_router.php` | 53 | test script | 3 | — | — | ⚠️ | — |
| `drive/tests/folder_deletion_regression.php` | 97 | test script | 0 | — | ⚠️ | ⚠️ | — |
| `drive/tests/folder_document_sanitizer.php` | 49 | test script | 0 | — | — | — | — |
| `drive/tests/folder_textract_background_task_contract.php` | 39 | test script | 0 | — | — | — | — |
| `drive/tests/folder_textract_contract_smoke.php` | 34 | test script | 0 | — | — | — | — |
| `drive/tests/fresh_install_contract_smoke.php` | 76 | test script | 0 | — | — | — | — |
| `drive/tests/idle_stop_office_regression.php` | 404 | test script | 1 | — | ⚠️ | — | — |
| `drive/tests/image_container_policy_smoke.php` | 30 | test script | 0 | — | — | — | — |
| `drive/tests/image_export_policy_smoke.php` | 33 | test script | 0 | — | — | — | — |
| `drive/tests/image_format_registry_smoke.php` | 28 | test script | 0 | — | — | — | — |
| `drive/tests/image_versioned_replacement_smoke.php` | 68 | test script | 1 | — | — | — | — |
| `drive/tests/index_federation_drop_smoke.php` | 121 | test script | 0 | — | — | — | — |
| `drive/tests/installer_service_reconcile_contract_smoke.php` | 205 | test script | 0 | — | — | — | — |
| `drive/tests/large_folder_regression.php` | 34 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/legal_api_config_test.php` | 34 | test script | 0 | — | — | — | — |
| `drive/tests/legal_timed_token_store_test.php` | 39 | test script | 0 | — | — | — | — |
| `drive/tests/local_container_capabilities_regression.php` | 56 | test script | 0 | — | — | — | — |
| `drive/tests/local_disk_admission_test.php` | 86 | test script | 0 | — | — | — | — |
| `drive/tests/login_lockout_regression.php` | 77 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase1_archive_layout.php` | 30 | test script | 1 | — | — | — | — |
| `drive/tests/mail_cloud_phase1_archive_preferences.php` | 20 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase1_launch_policy.php` | 27 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_address_policy.php` | 32 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_al2023.php` | 38 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_endpoint.php` | 21 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_mime.php` | 155 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_protocol.php` | 142 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_sasl.php` | 33 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_submission.php` | 27 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase2_tls.php` | 33 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase3_cipher.php` | 24 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase3_database.php` | 107 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/mail_cloud_phase3_keyfile.php` | 26 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase3_keyring.php` | 24 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase4_database.php` | 794 | test script | 0 | — | ⚠️ | ⚠️ | — |
| `drive/tests/mail_cloud_phase4_oauth.php` | 31 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase4_probe.php` | 15 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase4_profiles.php` | 23 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase4_tokens.php` | 23 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase5_admin_setup.php` | 91 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase5_input.php` | 52 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase5_institutional.php` | 18 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase5_launch.php` | 44 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase5_oauth_profile.php` | 15 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase5_oauth_secret.php` | 19 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase8_backup.php` | 66 | test script | 0 | — | — | — | — |
| `drive/tests/mail_cloud_phase8_directory_restore.php` | 76 | test script | 0 | — | — | — | — |
| `drive/tests/media_processing_contract_smoke.php` | 189 | test script | 0 | — | — | — | — |
| `drive/tests/media_worker_behavior_regression.php` | 95 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/mobile_capture_contract_smoke.php` | 33 | test script | 0 | — | — | — | — |
| `drive/tests/native_api_authorization_regression.php` | 81 | test script | 3 | — | — | — | — |
| `drive/tests/native_authentication_regression.php` | 65 | test script | 1 | ⚠️ | — | — | — |
| `drive/tests/native_drive_policy_regression.php` | 36 | test script | 1 | — | — | — | — |
| `drive/tests/native_session_revocation_regression.php` | 30 | test script | 0 | — | — | — | — |
| `drive/tests/native_zip_json_authorization.php` | 57 | test script | 2 | — | — | — | — |
| `drive/tests/node_concurrency_contract.php` | 118 | test script | 0 | — | — | — | — |
| `drive/tests/node_diagnostics_contract_smoke.php` | 62 | test script | 0 | — | — | — | — |
| `drive/tests/node_diagnostics_control_smoke.php` | 49 | test script | 0 | — | — | — | — |
| `drive/tests/node_image_capabilities_smoke.php` | 16 | test script | 0 | — | — | — | — |
| `drive/tests/node_mysql_monitor_contract_smoke.php` | 49 | test script | 0 | — | — | — | — |
| `drive/tests/node_storage_breakdown_contract.php` | 47 | test script | 0 | — | — | — | — |
| `drive/tests/notebook_contract_smoke.php` | 93 | test script | 0 | — | — | — | — |
| `drive/tests/office_conditional_save_regression.php` | 150 | test script | 1 | — | ⚠️ | — | — |
| `drive/tests/office_dedicated_launcher_smoke.php` | 49 | test script | 0 | — | — | — | — |
| `drive/tests/office_gateway_audio_persistence_smoke.php` | 40 | test script | 0 | — | — | — | — |
| `drive/tests/office_gateway_audio_ui_smoke.php` | 55 | test script | 0 | — | — | — | — |
| `drive/tests/office_gateway_contract_smoke.php` | 375 | test script | 0 | — | — | — | — |
| `drive/tests/office_kde_chrome_launch_smoke.php` | 40 | test script | 0 | — | — | — | — |
| `drive/tests/office_kde_pam_clock_smoke.php` | 29 | test script | 0 | — | — | — | — |
| `drive/tests/office_novnc_cold_start_smoke.php` | 42 | test script | 0 | — | — | — | — |
| `drive/tests/office_pipewire_startup_smoke.php` | 30 | test script | 0 | — | — | — | — |
| `drive/tests/office_user_container_identity_smoke.php` | 40 | test script | 0 | — | — | — | — |
| `drive/tests/password_credential_verifier_smoke.php` | 44 | test script | 0 | — | — | — | — |
| `drive/tests/production_preflight_contract_smoke.php` | 35 | test script | 0 | — | — | — | — |
| `drive/tests/public_upload_invitation_regression.php` | 42 | test script | 0 | — | — | — | — |
| `drive/tests/public_upload_rollback_regression.php` | 68 | test script | 0 | — | ⚠️ | ⚠️ | — |
| `drive/tests/recycle_bin_integration.php` | 351 | test script | 4 | ⚠️ | ⚠️ | ⚠️ | — |
| `drive/tests/recycle_bin_sdk_contract.php` | 72 | test script | 0 | — | — | — | — |
| `drive/tests/scoped_sync_repository_regression.php` | 96 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/security_hardening_smoke.php` | 59 | test script | 0 | — | — | — | — |
| `drive/tests/server_admin_config_smoke.php` | 218 | test script | 0 | — | — | — | — |
| `drive/tests/server_console_contract_smoke.php` | 158 | test script | 0 | — | — | — | — |
| `drive/tests/setup_bootstrap_smoke.php` | 61 | test script | 0 | — | — | — | — |
| `drive/tests/setup_entry_guard_smoke.php` | 38 | test script | 0 | — | — | — | — |
| `drive/tests/setup_finalize_contract_smoke.php` | 75 | test script | 0 | — | — | — | — |
| `drive/tests/shared_transcript_reader.php` | 62 | test script | 0 | — | — | — | — |
| `drive/tests/smtp_config_smoke.php` | 49 | test script | 0 | — | — | — | — |
| `drive/tests/storage_object_name_codec_regression.php` | 77 | test script | 0 | — | — | — | — |
| `drive/tests/sync_repository_regression.php` | 91 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/sync_schema_migrator_regression.php` | 75 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/system_panel_fixture.php` | 28 | test script | 0 | — | — | — | — |
| `drive/tests/text_editor_range_regression.php` | 205 | test script | 4 | — | — | — | — |
| `drive/tests/text_editor_stream_memory.php` | 138 | test script | 3 | — | — | — | — |
| `drive/tests/thumbnail_cache_budget_test.php` | 43 | test script | 0 | — | — | — | — |
| `drive/tests/transcribe_s3_recovery_contract_smoke.php` | 46 | test script | 0 | — | — | — | — |
| `drive/tests/upload_catalog_registration_regression.php` | 125 | test script | 0 | — | ⚠️ | — | — |
| `drive/tests/upload_task_center_contract.php` | 154 | test script | 0 | — | — | — | — |
| `drive/tests/upload_task_reconcile_contract.php` | 72 | test script | 0 | — | — | — | — |
| `drive/tests/upload_task_terminal_regression.php` | 26 | test script | 0 | — | — | — | — |
| `drive/tests/user_aws_accounting_smoke.php` | 35 | test script | 0 | — | — | — | — |
| `drive/tests/user_identity_presenter_smoke.php` | 30 | test script | 0 | — | — | — | — |
| `drive/tests/user_profile_validator_smoke.php` | 72 | test script | 0 | — | — | — | — |
| `drive/tests/video_studio_ffmpeg_smoke.php` | 115 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_clipboard_contract_smoke.php` | 126 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_contract_smoke.php` | 735 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_desktop_shell_smoke.php` | 20 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_file_applications_smoke.php` | 21 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_interactions_theme_smoke.php` | 30 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_multiwindow_smoke.php` | 66 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_pending_fixes_smoke.php` | 59 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_remote_applications_smoke.php` | 74 | test script | 0 | — | — | — | — |
| `drive/tests/web_os_theme_contract_smoke.php` | 33 | test script | 0 | — | — | — | — |
| `drive/tests/workstation_pdf_archive_contract_smoke.php` | 24 | test script | 0 | — | — | — | — |
| `drive/tests/workstation_phase1_contract_smoke.php` | 89 | test script | 0 | — | — | — | — |
| `drive/tests/zip_compression_receipt_smoke.php` | 28 | test script | 0 | — | — | — | — |
| `drive/tests/zip_extraction_publication_plan_smoke.php` | 50 | test script | 0 | — | — | — | — |
| `drive/tests/zip_job_store_integration.php` | 74 | test script | 1 | — | ⚠️ | — | — |
| `drive/tests/zip_lambda_integration_contract_smoke.php` | 12 | test script | 0 | — | — | — | — |
| `drive/tests/zip_large_archive_contract_smoke.php` | 23 | test script | 0 | — | — | — | — |
| `drive/tests/zip_maintenance_smoke.php` | 33 | test script | 1 | — | — | — | — |
| `drive/tests/zip_task_presenter_smoke.php` | 27 | test script | 0 | — | — | — | — |
| `drive/tests/zip_work_directory_test.php` | 89 | test script | 0 | — | — | — | — |
| `drive/text-editor/api.php` | 14 | thin endpoint | 0 | — | — | — | — |
| `drive/text-editor/index.php` | 94 | view/entrypoint | 0 | — | — | — | — |
| `drive/three-lab/drive3d-lab.php` | 34 | view/entrypoint | 0 | — | — | — | — |
| `drive/thumb.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/token_audio.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/token_texto.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/token_video.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/traducir_archivo.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/transcribir_estado.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/transcribir_iniciar.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/unlock_file.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/up-clean.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/up.php` | 926 | view/entrypoint | 0 | — | — | — | — |
| `drive/update.php` | 11 | thin endpoint | 0 | — | — | — | — |
| `drive/upload/ModerationUploadGuard.php` | 187 | class/module | 2 | — | ⚠️ | — | — |
| `drive/upload/UploadFactory.php` | 60 | class/module | 1 | — | — | — | — |
| `drive/upload/core/UploadResponse.php` | 15 | class/module | 1 | — | — | — | — |
| `drive/upload/core/UploaderInterface.php` | 11 | class/module | 0 | — | — | — | — |
| `drive/upload/drivers/Chunked15MBUploader.php` | 293 | class/module | 1 | — | — | — | — |
| `drive/upload/drivers/DropboxUploader.php` | 148 | class/module | 1 | — | — | — | — |
| `drive/upload/drivers/LocalPresignedPutUploader.php` | 326 | class/module | 1 | — | ⚠️ | — | — |
| `drive/upload/drivers/RemoteUrlUploader.php` | 494 | class/module | 1 | — | — | — | — |
| `drive/upload/repositories/FileS3Repository.php` | 86 | class/module | 1 | — | ⚠️ | — | — |
| `drive/upload/storage/UploadStateStore.php` | 101 | class/module | 1 | — | — | — | — |
| `drive/upload.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/upload_audio_recording.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/upload_publico.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/validar_php.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/ver.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/ver_archivo.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/ver_pdf.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/video-studio/catalog.php` | 28 | thin endpoint | 0 | — | — | — | — |
| `drive/video-studio/desktop-window.php` | 15 | view/entrypoint | 0 | — | — | — | — |
| `drive/video-studio/index.php` | 43 | view/entrypoint | 0 | — | — | — | — |
| `drive/video-studio/projects.php` | 60 | thin endpoint | 0 | — | — | — | — |
| `drive/workstation-control.php` | 54 | thin endpoint | 0 | — | — | — | — |
| `drive/workstation-document.php` | 10 | thin endpoint | 0 | — | — | — | — |
| `drive/zip_explorer.php` | 5 | thin endpoint | 0 | — | — | — | — |
| `drive/zipmanager/api.php` | 24 | thin endpoint | 0 | — | — | — | — |
| `drive/zipmanager/index.php` | 20 | view/entrypoint | 0 | — | — | — | — |
| `drive/zipmanager/jobs.php` | 8 | thin endpoint | 0 | — | — | — | — |
| `drive/zoneup.php` | 269 | view/entrypoint | 0 | — | — | — | — |

## JavaScript

| Archivo | Líneas | Tipo detectado | Clases | Funciones globales | `window` funciones | Observaciones |
|---|---:|---|---|---|---|---|
| `drive/docker/workstation/arcadecloud-audio.js` | 212 | class/module | OfficeAudioPlayer | — | — | — |
| `drive/image-editor/image-adjustments.js` | 83 | class/module | ArcadeCloudImageAdjustments | — | — | — |
| `drive/image-editor/image-canvas.js` | 112 | class/module | ArcadeCloudImageCanvas | — | — | — |
| `drive/image-editor/image-drawing.js` | 37 | class/module | ArcadeCloudImageDrawing | — | — | — |
| `drive/image-editor/image-editor.js` | 449 | class/module | ArcadeCloudImageEditor | — | — | — |
| `drive/image-editor/image-export.js` | 24 | class/module | ArcadeCloudImageExport | — | — | — |
| `drive/image-editor/image-history.js` | 72 | class/module | ArcadeCloudImageHistory | — | — | — |
| `drive/image-editor/image-shapes.js` | 56 | class/module | ArcadeCloudImageShapes | — | — | — |
| `drive/js/actualizar-hora.js` | 36 | class/module | ActualizarHoraModule | — | — | — |
| `drive/js/ai-search.js` | 187 | class/module | DriveAiSearchModule | — | — | — |
| `drive/js/arcadecloud-updater.js` | 330 | class/module | ArcadeCloudUpdaterModule | — | — | — |
| `drive/js/arcadelink-share.js` | 396 | class/module | ArcadeLinkShareModule | — | — | — |
| `drive/js/archivos.js` | 2173 | class/module | ArchivosModule | — | abrirModalRenombrarArchivo, cerrarModalCompartir, setFileSecurity | window functions: abrirModalRenombrarArchivo, cerrarModalCompartir, setFileSecurity |
| `drive/js/audiovideo.js` | 619 | class/module | AudiovideoModule | — | audioNext, audioPrev, reproducirVideoDesde, videoNext, videoPlayPause, videoPrev | window functions: audioNext, audioPrev, reproducirVideoDesde, videoNext, videoPlayPause, videoPrev, wavePlayPause |
| `drive/js/aws-comprehend.js` | 355 | class/module | AwsComprehendModule, AwsFileActionRouter | — | — | — |
| `drive/js/background-task-feedback.js` | 180 | class/module | BackgroundTaskFeedbackModule | — | — | — |
| `drive/js/background-tasks.js` | 1575 | class/module | BackgroundTaskCenter | — | — | — |
| `drive/js/book-ai-formatter.js` | 106 | class/module | BookAiFormatter | — | — | — |
| `drive/js/carpetas.js` | 1208 | class/module | CarpetasModule | — | actualizarBloqueCarpetas | window functions: actualizarBloqueCarpetas |
| `drive/js/compute-node-idle.js` | 290 | class/module | ArcadeCloudComputeIdleGuard | — | — | — |
| `drive/js/dataword3d.js` | 2117 | class/module | ArcadeCloudDrive3D | — | — | — |
| `drive/js/descarga-multiple.js` | 119 | class/module | DescargaMultipleModule | — | — | — |
| `drive/js/descarga-uno.js` | 110 | class/module | DescargaUnoModule | — | — | — |
| `drive/js/desktop-shell.js` | 281 | class/module | ArcadeCloudDesktopShell | — | — | — |
| `drive/js/drive3d-actions.js` | 215 | class/module | Drive3DActions | — | — | — |
| `drive/js/drive3d-production.js` | 172 | class/module | Drive3DProduction | — | — | — |
| `drive/js/drive3d-scene.js` | 1233 | class/module | Drive3DScene | — | — | — |
| `drive/js/drive3d-surface-placements.js` | 304 | class/module | Drive3DSurfacePlacements | — | — | — |
| `drive/js/drive3d-three-lab.js` | 18 | class/module | Drive3DLab | — | — | — |
| `drive/js/editar-txt.js` | 68 | class/module | EditarTxtModule | — | — | — |
| `drive/js/editor-mobile-selection.js` | 213 | class/module | ArcadeCloudMobileEditorSelection | — | — | — |
| `drive/js/editor-range-draft.js` | 115 | class/module | EditorRangeDraft | — | — | — |
| `drive/js/elimina-multiple.js` | 104 | class/module | EliminaMultipleModule | — | — | — |
| `drive/js/elimina-uno.js` | 122 | class/module | EliminaUnoModule | — | — | — |
| `drive/js/estilo.js` | 267 | class/module | EstiloModule | — | — | — |
| `drive/js/federation-drop.js` | 488 | class/module | FederationDropApp | — | — | — |
| `drive/js/federation-footer.js` | 374 | class/module | FederationFooterModule | — | — | — |
| `drive/js/federation-os-admin.js` | 326 | class/module | FederationOsAdminModule | — | — | — |
| `drive/js/federation-page.js` | 99 | class/module | FederationPageModule | — | — | — |
| `drive/js/federation-portal.js` | 511 | class/module | FederationPortalModule | — | — | — |
| `drive/js/federation-share-drive.js` | 214 | class/module | FederationShareDriveModule | — | — | — |
| `drive/js/file-applications.js` | 500 | class/module | ArcadeCloudFileApplicationService | — | — | — |
| `drive/js/file-block.js` | 306 | class/module | FileBlockApp | — | — | — |
| `drive/js/file-security.js` | 325 | class/module | ArcadeCloudFileSecurity | — | — | — |
| `drive/js/filesystem-operations.js` | 196 | class/module | ArcadeCloudFilesystemOperations | — | — | — |
| `drive/js/filtros.js` | 97 | class/module | FiltrosModule | — | — | — |
| `drive/js/folder-document.js` | 465 | class/module | FolderDocumentModule | — | openFolderDocumentCreator | window functions: openFolderDocumentCreator |
| `drive/js/imagenes.js` | 535 | class/module | ImagenesModule | — | getGaleriaGridSize, setGaleriaGridSize | window functions: getGaleriaGridSize, setGaleriaGridSize |
| `drive/js/login-cooldown.js` | 26 | class/module | LoginCooldown | — | — | — |
| `drive/js/media-floating.js` | 696 | class/module | MediaFloatingApp | — | — | — |
| `drive/js/media-processing.js` | 529 | class/module | MediaProcessingModule | — | — | — |
| `drive/js/mediaFloating.js` | 38 | class/module | MediaFloatingModule | — | — | — |
| `drive/js/mobile-capture.js` | 166 | class/module | ArcadeCloudMobileCapture | — | — | — |
| `drive/js/move-tasks.js` | 262 | class/module | DriveMoveTasks | — | — | — |
| `drive/js/notebook.js` | 268 | class/module | NotebookEditor | — | — | — |
| `drive/js/obtenerFiltros.js` | 125 | class/module | ObtenerFiltrosModule | — | — | — |
| `drive/js/os-media-cloud.js` | 1274 | class/module | ArcadeCloudMediaCloud | — | — | — |
| `drive/js/os-window-manager.js` | 1426 | class/module | ArcadeCloudEventBus, ArcadeCloudWindowLayoutConfig, ArcadeCloudImageWindowFit, ArcadeCloudWindowManager, ExplorerWindowFactory, ArcadeCloudExplorerWindow, ArcadeCloudDesktopRuntime | — | — | — |
| `drive/js/page-task-manager.js` | 119 | class/module | ArcadeCloudPageTaskManager | — | — | — |
| `drive/js/pdf-pantalla-completa.js` | 45 | class/module | PdfPantallaCompletaModule | — | — | — |
| `drive/js/polly-background.js` | 306 | class/module | PollyBackgroundModule | — | — | — |
| `drive/js/polly.js` | 1009 | class/module | PollyModule | — | abrirModalGrabarAudio, abrirModalPolly, abrirModalRekognition, abrirModalTraducir, abrirModalTranscribir, copiarTextract | window functions: abrirModalGrabarAudio, abrirModalPolly, abrirModalRekognition, abrirModalTraducir, abrirModalTranscribir, copiarTextract, copiarTraducido, copiarTx |
| `drive/js/profile.js` | 327 | class/module | UserProfileModule | — | — | — |
| `drive/js/recargarPagina.js` | 27 | class/module | RecargarPaginaModule | — | — | — |
| `drive/js/recycle-bin.js` | 386 | class/module | RecycleBinApp | — | — | — |
| `drive/js/server-admin.js` | 415 | class/module | ServerAdminModule | — | — | — |
| `drive/js/setup.js` | 192 | class/module | ArcadeCloudSetup | — | — | — |
| `drive/js/share-reader.js` | 361 | class/module | SharedTextReader | — | — | — |
| `drive/js/sincronizar.js` | 265 | class/module | SincronizarModule | — | triggerSyncFolderS3, triggerSyncS3 | window functions: triggerSyncFolderS3, triggerSyncS3 |
| `drive/js/so-appearance.js` | 224 | class/module | ArcadeCloudOsAppearance | — | — | — |
| `drive/js/so-clipboard.js` | 927 | class/module | ArcadeCloudOsClipboard | — | — | — |
| `drive/js/so-device-location.js` | 51 | class/module | ArcadeCloudDeviceLocation | — | — | — |
| `drive/js/so-federation.js` | 104 | class/module | ArcadeCloudOsFederationApp | — | — | — |
| `drive/js/so-folder-recorder.js` | 496 | class/module | ArcadeCloudFolderRecorder | — | — | — |
| `drive/js/so-folders.js` | 709 | class/module | ArcadeCloudOsFolderActions | — | — | — |
| `drive/js/so-new-text-file.js` | 129 | class/module | ArcadeCloudEmptyTextFileCreator | — | — | — |
| `drive/js/so-node.js` | 764 | class/module | ArcadeCloudOsNodeMonitor | — | — | — |
| `drive/js/so-power.js` | 108 | class/module | ArcadeCloudFastDrivePower | — | — | — |
| `drive/js/so-screenshot-paste.js` | 341 | class/module | ArcadeCloudOsScreenshotPaste | — | — | — |
| `drive/js/so-search.js` | 297 | class/module | ArcadeCloudOsSearch | — | — | — |
| `drive/js/so-share.js` | 290 | class/module | ArcadeCloudOsShare | — | — | — |
| `drive/js/so-terminal.js` | 314 | class/module | ArcadeCloudOsTerminal | — | — | — |
| `drive/js/so.js` | 1609 | class/module | ArcadeCloudOsShell | — | — | — |
| `drive/js/soportesMediaTypes.js` | 397 | class/module | SoportesMediaTypesModule | — | — | — |
| `drive/js/storage-usage.js` | 51 | class/module | StorageUsageModule | — | — | — |
| `drive/js/subir-chunked.js` | 594 | class/module | SubirChunkedModule | — | — | — |
| `drive/js/subir-dropzone.js` | 910 | class/module | SubirDropzoneModule | — | — | — |
| `drive/js/subir.js` | 358 | class/module | SubirModule | — | — | — |
| `drive/js/theme-state-bridge.js` | 73 | class/module | ThemeStateBridge | — | — | — |
| `drive/js/transcribe-background.js` | 324 | class/module | TranscribeBackgroundModule | — | — | — |
| `drive/js/upload-center.js` | 1442 | class/module | ArcadeCloudUploadCenter | — | — | — |
| `drive/js/upload-destination.js` | 95 | class/module | UploadDestinationModule | — | — | — |
| `drive/js/ver-metadatos.js` | 75 | class/module | VerMetadatosModule | — | verMetadatos | window functions: verMetadatos |
| `drive/js/ver-pdf.js` | 112 | class/module | VerPdfModule | — | — | — |
| `drive/js/video-poster-loader.js` | 148 | class/module | VideoPosterLoader | — | — | — |
| `drive/js/zoneup.js` | 298 | class/module | ZonePhotoUpload | — | — | — |
| `drive/mail/js/admin-setup.js` | 188 | class/module | MailAdminSetup | — | — | — |
| `drive/mail/js/archive-preferences.js` | 54 | class/module | MailArchivePreferencesForm | — | — | — |
| `drive/mail/js/compose.js` | 615 | class/module | MailCompose | — | — | — |
| `drive/mail/js/custom-setup.js` | 49 | class/module | MailCustomSetupForm | — | — | — |
| `drive/mail/js/desktop.js` | 40 | class/module | MailDesktopFrame | — | — | — |
| `drive/mail/js/inbox.js` | 948 | class/module | MailInbox | — | — | — |
| `drive/mail/js/mail.js` | 122 | class/module | MailPreviewApplication | — | — | — |
| `drive/mail/js/oauth-setup.js` | 34 | class/module | MailOAuthSetupForm | — | — | — |
| `drive/office-viewer/js/archive-worker.js` | 15 | class/module | OfficeArchiveWorker | — | — | — |
| `drive/office-viewer/js/archive.js` | 98 | class/module | OfficeArchive | — | — | — |
| `drive/office-viewer/js/document.js` | 120 | class/module | OfficeDocument | — | — | — |
| `drive/office-viewer/js/viewer.js` | 259 | class/module | OfficeViewer | — | — | — |
| `drive/tests/background_tasks_refresh_functional.js` | 114 | procedural script | — | — | — | top-level state: assert, vm, fs, source, context; no ES class |
| `drive/tests/classic_mutation_csrf_functional.js` | 56 | class/module | FixtureFormData | — | — | — |
| `drive/tests/image_adjustments_functional.js` | 23 | procedural script | — | — | — | top-level state: assert, pixel, gray, neutral, spatial, engine; no ES class |
| `drive/tests/image_canvas_functional.js` | 39 | class/module | FakeCanvas | — | — | — |
| `drive/tests/image_drawing_functional.js` | 26 | class/module | FakeContext | — | — | — |
| `drive/tests/image_editor_layout_functional.js` | 33 | procedural script | — | — | — | top-level state: assert, fs, editor, html, apps, css, editorJs; no ES class |
| `drive/tests/image_export_functional.js` | 18 | procedural script | — | — | — | top-level state: assert; no ES class |
| `drive/tests/image_history_functional.js` | 24 | class/module | FakeCanvas | — | — | — |
| `drive/tests/image_original_ui_functional.js` | 29 | procedural script | — | — | — | top-level state: assert, ids, controls, editor, check; no ES class |
| `drive/tests/image_shapes_functional.js` | 22 | class/module | FakeContext | — | — | — |
| `drive/tests/local_container_programs_functional.js` | 25 | class/module | Element | — | — | — |
| `drive/tests/login_cooldown_functional.js` | 33 | procedural script | — | — | — | top-level state: fs, vm, assert, now, interval, reloaded, visibility, output; no ES class |
| `drive/tests/mail_cloud_phase5_custom_form.js` | 23 | procedural script | — | — | — | top-level state: assert, fs, vm, payload, button, fields, form, editForm; no ES class |
| `drive/tests/mail_cloud_phase5_desktop.js` | 31 | procedural script | — | — | — | top-level state: assert, fs, vm, listeners, host, document; no ES class |
| `drive/tests/mail_cloud_phase5_inbox.js` | 197 | procedural script | — | element | — | top-level functions: element; top-level state: assert, fs, vm, elements, root, document, requests, responses; no ES class |
| `drive/tests/mail_cloud_phase5_preview.js` | 69 | procedural script | — | — | — | top-level state: assert, fs, vm, make, views, viewButtons, providers, providerButtons; no ES class |
| `drive/tests/mail_cloud_phase7_compose.js` | 74 | procedural script | — | — | — | top-level state: assert, fs, vm, element, items, form, root, document; no ES class |
| `drive/tests/office_audio_regression.test.js` | 141 | class/module | FakeAudio | setup | — | top-level functions: setup |
| `drive/tests/os_image_window_fit.test.js` | 89 | procedural script | — | — | — | top-level state: assert, scenarios, win, image, cleanup, manager, style, classes; no ES class |
| `drive/tests/web_os_desktop_shell_functional.js` | 40 | procedural script | — | assert | — | top-level functions: assert; top-level state: editable, records, instance, registered, declarative, launcher, remoteApps; no ES class |
| `drive/tests/web_os_file_applications_functional.js` | 92 | class/module | Bus | assert | — | top-level functions: assert |
| `drive/tests/web_os_filesystem_operations_functional.js` | 59 | procedural script | — | assert | — | top-level functions: assert; top-level state: events, busEvents, doc, win, service; no ES class |
| `drive/tests/web_os_folder_rename_functional.js` | 37 | procedural script | — | — | — | top-level state: assert, listeners, document, window, desktop, navigations; no ES class |
| `drive/tests/web_os_multiwindow_functional.js` | 125 | class/module | Classes, ElementStub | windowStub, assert | — | top-level functions: windowStub, assert |
| `drive/tests/web_os_same_explorer_clipboard_functional.js` | 76 | procedural script | — | assert, storage | — | top-level functions: assert, storage; top-level state: requests, refreshed, filesystemEvents, explorer, win, doc, clipboard, entries; no ES class |
| `drive/tests/web_os_search_location_functional.js` | 62 | class/module | Element | — | — | — |
| `drive/tests/web_os_upload_context_functional.js` | 51 | procedural script | — | assert, button | — | top-level functions: assert, button; top-level state: routeLabel, doc, center; no ES class |
| `drive/text-editor/js/api.js` | 61 | class/module | EditorApi | — | — | — |
| `drive/text-editor/js/documents.js` | 228 | class/module | EditorDocuments | — | — | — |
| `drive/text-editor/js/editor.js` | 905 | class/module | TextEditorApplication | — | — | — |
| `drive/text-editor/js/menus.js` | 108 | class/module | EditorMenus | — | — | — |
| `drive/text-editor/js/panels.js` | 152 | class/module | Panels | — | — | — |
| `drive/text-editor/js/search-worker.js` | 18 | class/module | RegexSearchWorker | — | — | — |
| `drive/text-editor/js/search.js` | 119 | class/module | DocumentSearch | — | — | — |
| `drive/video-studio/js/desktop.js` | 23 | class/module | VideoStudioDesktop | — | — | — |
| `drive/video-studio/js/studio.js` | 423 | class/module | ArcadeCloudVideoStudio | — | — | — |
| `drive/video-studio/js/text-editor.js` | 65 | class/module | VideoStudioTextEditor | — | — | — |
| `drive/video-studio/js/visual-editor.js` | 111 | class/module | VideoStudioVisualEditor | — | — | — |
| `drive/video-studio/js/workspace.js` | 35 | class/module | VideoStudioWorkspace | — | — | — |
| `drive/zipmanager/zipmanager.js` | 153 | class/module | ZipManagerApp | — | — | — |

## AJAX y contratos JSON

| Cliente JavaScript | `fetch` | XHR | jQuery AJAX | Lecturas JSON | Comprobaciones de respuesta |
|---|---:|---:|---:|---:|---:|
| `drive/image-editor/image-editor.js` | 4 | 0 | 0 | 3 | 18 |
| `drive/js/ai-search.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/arcadecloud-updater.js` | 2 | 0 | 0 | 0 | 30 |
| `drive/js/arcadelink-share.js` | 1 | 0 | 0 | 0 | 2 |
| `drive/js/archivos.js` | 3 | 0 | 0 | 1 | 22 |
| `drive/js/audiovideo.js` | 1 | 0 | 0 | 1 | 0 |
| `drive/js/aws-comprehend.js` | 1 | 0 | 0 | 0 | 3 |
| `drive/js/background-tasks.js` | 2 | 0 | 0 | 0 | 22 |
| `drive/js/book-ai-formatter.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/carpetas.js` | 2 | 0 | 0 | 2 | 11 |
| `drive/js/compute-node-idle.js` | 3 | 0 | 0 | 3 | 6 |
| `drive/js/dataword3d.js` | 5 | 0 | 0 | 3 | 10 |
| `drive/js/descarga-multiple.js` | 1 | 0 | 0 | 0 | 3 |
| `drive/js/descarga-uno.js` | 1 | 0 | 0 | 0 | 2 |
| `drive/js/desktop-shell.js` | 1 | 0 | 0 | 1 | 5 |
| `drive/js/drive3d-actions.js` | 2 | 0 | 0 | 2 | 4 |
| `drive/js/drive3d-production.js` | 1 | 0 | 0 | 1 | 3 |
| `drive/js/elimina-multiple.js` | 2 | 0 | 0 | 1 | 3 |
| `drive/js/elimina-uno.js` | 2 | 0 | 0 | 1 | 3 |
| `drive/js/federation-drop.js` | 5 | 0 | 0 | 3 | 16 |
| `drive/js/federation-footer.js` | 6 | 0 | 0 | 6 | 18 |
| `drive/js/federation-os-admin.js` | 1 | 0 | 0 | 0 | 3 |
| `drive/js/federation-portal.js` | 1 | 0 | 0 | 0 | 11 |
| `drive/js/federation-share-drive.js` | 1 | 0 | 0 | 0 | 5 |
| `drive/js/file-applications.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/file-block.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/file-security.js` | 1 | 0 | 0 | 0 | 6 |
| `drive/js/filesystem-operations.js` | 1 | 0 | 0 | 0 | 8 |
| `drive/js/folder-document.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/media-floating.js` | 1 | 0 | 0 | 1 | 3 |
| `drive/js/media-processing.js` | 3 | 0 | 0 | 3 | 5 |
| `drive/js/mobile-capture.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/move-tasks.js` | 2 | 0 | 0 | 0 | 6 |
| `drive/js/notebook.js` | 2 | 0 | 0 | 2 | 5 |
| `drive/js/obtenerFiltros.js` | 3 | 0 | 0 | 0 | 0 |
| `drive/js/os-media-cloud.js` | 2 | 0 | 0 | 1 | 2 |
| `drive/js/os-window-manager.js` | 5 | 0 | 0 | 2 | 16 |
| `drive/js/polly-background.js` | 1 | 0 | 0 | 0 | 3 |
| `drive/js/polly.js` | 0 | 0 | 2 | 0 | 8 |
| `drive/js/profile.js` | 2 | 0 | 0 | 1 | 4 |
| `drive/js/recycle-bin.js` | 1 | 0 | 0 | 1 | 14 |
| `drive/js/server-admin.js` | 2 | 0 | 0 | 2 | 6 |
| `drive/js/setup.js` | 2 | 0 | 0 | 2 | 6 |
| `drive/js/share-reader.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/sincronizar.js` | 1 | 0 | 0 | 0 | 3 |
| `drive/js/so-appearance.js` | 1 | 0 | 0 | 0 | 0 |
| `drive/js/so-clipboard.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/so-federation.js` | 2 | 0 | 0 | 0 | 5 |
| `drive/js/so-folders.js` | 2 | 0 | 0 | 2 | 5 |
| `drive/js/so-new-text-file.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/so-node.js` | 5 | 0 | 0 | 5 | 10 |
| `drive/js/so-power.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/js/so-screenshot-paste.js` | 3 | 0 | 0 | 1 | 7 |
| `drive/js/so-search.js` | 2 | 0 | 0 | 1 | 2 |
| `drive/js/so-share.js` | 2 | 0 | 0 | 1 | 2 |
| `drive/js/so-terminal.js` | 2 | 0 | 0 | 2 | 5 |
| `drive/js/so.js` | 3 | 0 | 0 | 2 | 4 |
| `drive/js/soportesMediaTypes.js` | 2 | 1 | 0 | 2 | 9 |
| `drive/js/storage-usage.js` | 1 | 0 | 0 | 1 | 3 |
| `drive/js/subir-chunked.js` | 4 | 1 | 0 | 1 | 11 |
| `drive/js/subir-dropzone.js` | 1 | 1 | 0 | 0 | 12 |
| `drive/js/subir.js` | 4 | 0 | 0 | 1 | 11 |
| `drive/js/transcribe-background.js` | 1 | 0 | 0 | 0 | 7 |
| `drive/js/upload-center.js` | 9 | 1 | 0 | 1 | 28 |
| `drive/js/video-poster-loader.js` | 1 | 0 | 0 | 0 | 1 |
| `drive/js/zoneup.js` | 0 | 1 | 0 | 0 | 8 |
| `drive/mail/js/admin-setup.js` | 1 | 0 | 0 | 1 | 9 |
| `drive/mail/js/archive-preferences.js` | 1 | 0 | 0 | 1 | 6 |
| `drive/mail/js/compose.js` | 1 | 0 | 0 | 1 | 3 |
| `drive/mail/js/custom-setup.js` | 1 | 0 | 0 | 1 | 3 |
| `drive/mail/js/inbox.js` | 1 | 0 | 0 | 1 | 35 |
| `drive/mail/js/mail.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/mail/js/oauth-setup.js` | 1 | 0 | 0 | 1 | 2 |
| `drive/office-viewer/js/viewer.js` | 3 | 0 | 0 | 2 | 9 |
| `drive/text-editor/js/api.js` | 1 | 0 | 0 | 1 | 3 |
| `drive/video-studio/js/studio.js` | 1 | 0 | 0 | 1 | 13 |
| `drive/video-studio/js/visual-editor.js` | 1 | 0 | 0 | 1 | 8 |
| `drive/zipmanager/zipmanager.js` | 4 | 0 | 0 | 4 | 11 |

### Archivos JSON

| Archivo | Válido | Tipo raíz | Claves raíz |
|---|:---:|---|---|
| `composer.json` | sí | object | `require` |
| `drive/config/activity-cost-pricing.json` | sí | object | `currency`, `notes`, `rates`, `region_reference`, `source_id`, `version` |
| `drive/config/federation-seeds.json` | sí | object | `bootstrap_nodes`, `seeds`, `version` |
| `drive/docs/runtime_endpoints.json` | sí | object | `active`, `rows` |
| `drive/office-viewer/formats.json` | sí | object | `docx`, `odp`, `ods`, `odt`, `pptx`, `rtf`, `xlsx` |
| `drive/office-viewer/package-lock.json` | sí | object | `lockfileVersion`, `name`, `packages`, `requires` |
| `drive/office-viewer/package.json` | sí | object | `dependencies`, `name`, `private`, `scripts`, `type` |
| `tools/arcadecloud-aws-bridge/iam/operator-permissions.json` | sí | object | `Statement`, `Version` |
| `tools/arcadecloud-aws-bridge/iam/operator-trust.json` | sí | object | `Statement`, `Version` |
| `tools/arcadecloud-aws-bridge/requests/auto.json` | sí | object | `alias`, `argument`, `confirm`, `operation`, `request_id` |
| `tools/arcadecloud-aws-bridge/requests/current.json` | sí | object | `alias`, `report`, `request_id` |
| `tools/arcadecloud-aws-bridge/requests/fastdrive-gitops.json` | sí | object | `action`, `request_id` |
| `tools/arcadecloud-aws-bridge/requests/workstation-deploy.json` | sí | object | `action`, `request_id` |

## Dictamen

- **PHP runtime:** consistente estructuralmente con entrypoints delgados y capas Controller/Service/Repository. Las vistas, bootstraps y tests son excepciones deliberadas; convertirlos en clases no aportaría encapsulación.
- **JavaScript:** todos los archivos están encapsulados en clases. Las fachadas globales existentes son deuda de compatibilidad, no lógica procedural nueva; deben reducirse sólo al migrar sus consumidores HTML.
- **AJAX:** las llamadas permanecen dentro de módulos OOP. La cantidad de lecturas JSON y comprobaciones es una señal heurística, no una prueba de corrección: los contratos funcionales continúan cubiertos por smoke tests.
- **JSON:** los documentos válidos se consideran DTO/configuración. No corresponde convertir datos JSON a clases; la conversión a objetos tipados debe ocurrir en el límite PHP/JavaScript cuando el dominio lo requiera.

### Prioridades de mantenimiento

1. No añadir SQL, SDK AWS ni acceso directo a superglobales en entrypoints.
2. Centralizar gradualmente transporte AJAX repetido en colaboradores inyectables, sin romper URLs públicas.
3. Mantener las fachadas `window` como adaptadores mínimos y evitar estado de negocio global.
4. Validar todo JSON al cargarlo y versionar explícitamente los payloads federados persistentes.

## Objetivo de refactorización

```text
HTTP entrypoint -> Controller -> Application Service -> Repository/Infrastructure
                                      |
                                      +-> S3 / AWS service
                                      +-> MySQL repository

Browser -> JS App class -> DOM/HTTP services -> PHP endpoint
```

El objetivo no es envolver código procedural en una clase gigante, sino separar responsabilidades y dependencias.
