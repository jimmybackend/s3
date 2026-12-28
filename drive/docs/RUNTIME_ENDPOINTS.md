# Mapa de runtime y endpoints

> Generado por análisis estático de referencias. Un archivo sin referencias puede seguir siendo una URL externa conocida; antes de eliminar se valida manualmente.

## Entradas consideradas

- `drive/aws.php`
- `drive/ec2.php`
- `drive/index.php`
- `drive/login.php`
- `drive/logout.php`
- `drive/s3.php`
- `drive/up.php`

## PHP alcanzables desde el runtime principal

| Archivo | Referenciado por |
|---|---|
| `drive/activity_costs.php` | `drive/bloque_carpetas.php`, `drive/s3.php`, `drive/so.php`, `drive/src/View/ActivityCostPageRenderer.php` |
| `drive/api/upload.php` | `drive/dataword3d.php`, `drive/s3.php`, `drive/so.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/dataword3d.js`, `drive/js/mobile-capture.js`, `drive/js/so-screenshot-paste.js`, `drive/js/soportesMediaTypes.js`, `drive/js/subir-chunked.js`, `drive/js/subir-dropzone.js`, `drive/js/subir.js`, `drive/js/upload-center.js` |
| `drive/app_bootstrap.php` | `drive/activity_costs.php`, `drive/actualizar_ruta.php`, `drive/api/legal-content.php`, `drive/api/legal.php`, `drive/api/native.php`, `drive/api/upload.php`, `drive/background_tasks.php`, `drive/bin/activity_retention.php`, `drive/bin/fastdrive_safe_worker_reload.php`, `drive/bin/federation_catalog_migrate.php`, `drive/bin/federation_drop_cleanup.php`, `drive/bin/federation_endpoint_refresh.php`, `drive/bin/federation_replica_presence.php`, `drive/bin/federation_sync.php`, `drive/bin/folder_textract_worker.php`, `drive/bin/mail_cloud_archive_worker.php`, `drive/bin/mail_cloud_local_retention.php`, `drive/bin/mail_cloud_migrate.php`, `drive/bin/mail_cloud_verify_receipt.php`, `drive/bin/media_processing_worker.php`, `drive/bin/move_job_worker.php`, `drive/bin/polly_reconcile.php`, `drive/bin/production_preflight.php`, `drive/bin/recycle_bin_expiry.php`, `drive/bin/recycle_bin_preflight.php`, `drive/bin/recycle_bin_worker.php`, `drive/bin/server_maintenance_worker.php`, `drive/bin/sync_node_worker.php`, `drive/bin/sync_schema_migrate.php`, `drive/bin/sync_worker.php`, `drive/bin/transcribe_reconcile.php`, `drive/bin/upload_cleanup.php`, `drive/bin/upload_task_reconcile.php`, `drive/bin/zip_job_worker.php`, `drive/bin/zip_maintenance.php`, `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/buscar_archivo.php`, `drive/comprehend_archivo.php`, `drive/costos_aws.php`, `drive/crear_carpeta.php`, `drive/create_folder_document.php`, `drive/database-backup.php`, `drive/dataword3d.php`, `drive/delete_multiple.php`, `drive/descargar.php`, `drive/descargar_archivo.php`, `drive/descargar_zip.php`, `drive/download.php`, `drive/download_multiple.php`, `drive/drive3d-background-upload.php`, `drive/ec2-cron.php`, `drive/editor.php`, `drive/eliminar_archivo.php`, `drive/eliminar_carpeta.php`, `drive/encriptar_archivo.php`, `drive/fastdrive-control.php`, `drive/fastdrive-power.php`, `drive/fastdrive-wake.php`, `drive/federationcloud/access-request.php`, `drive/federationcloud/access-status.php`, `drive/federationcloud/access.php`, `drive/federationcloud/collection.php`, `drive/federationcloud/create.php`, `drive/federationcloud/drop-ingress.php`, `drive/federationcloud/index.php`, `drive/federationcloud/moderation-api.php`, `drive/federationcloud/moderation.php`, `drive/federationcloud/name-availability.php`, `drive/federationcloud/node-admin.php`, `drive/federationcloud/node.php`, `drive/federationcloud/nodes.php`, `drive/federationcloud/os-admin.php`, `drive/federationcloud/portal.php`, `drive/federationcloud/provider-admin.php`, `drive/federationcloud/provider-presence.php`, `drive/federationcloud/provider-request.php`, `drive/federationcloud/providers.php`, `drive/federationcloud/public-drive.php`, `drive/federationcloud/register.php`, `drive/federationcloud/replica-offer.php`, `drive/federationcloud/replica-open.php`, `drive/federationcloud/replica-resolve.php`, `drive/federationcloud/replica.php`, `drive/federationcloud/report-api.php`, `drive/federationcloud/report.php`, `drive/federationcloud/resolve.php`, `drive/federationcloud/resource.php`, `drive/federationcloud/search.php`, `drive/federationcloud/share-drive.php`, `drive/federationcloud/sync-pull.php`, `drive/federationcloud/sync-push.php`, `drive/federationcloud/sync-status.php`, `drive/federationdrop/api.php`, `drive/federationdrop/arcadelink.php`, `drive/federationdrop/d.php`, `drive/federationdrop/google-callback.php`, `drive/federationdrop/google-login.php`, `drive/federationdrop/google-logout.php`, `drive/federationdrop/index.php`, `drive/folder-suggestions.php`, `drive/generar_token.php`, `drive/generate_folder_detail.php`, `drive/guardar_bloques_texto.php`, `drive/guardar_texto.php`, `drive/image-editor/folders.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/image-editor/save.php`, `drive/image-editor/source.php`, `drive/image-rotate.php`, `drive/leer_texto.php`, `drive/listar_carpetas.php`, `drive/logout.php`, `drive/mail/admin-setup.php`, `drive/mail/inbox.php`, `drive/mail/index.php`, `drive/mail/oauth-begin.php`, `drive/mail/oauth-callback.php`, `drive/mail/remove-account.php`, `drive/mail/setup.php`, `drive/mail/submission.php`, `drive/media_playlist.php`, `drive/media_processing.php`, `drive/migrations/20260930_add_users_os_preferences.php`, `drive/mobile-capture-upload.php`, `drive/mobile_capture.php`, `drive/move_multiple.php`, `drive/move_task.php`, `drive/move_task_status.php`, `drive/mover_archivo.php`, `drive/mover_carpeta.php`, `drive/node-status.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-gateway.php`, `drive/office-launch.php`, `drive/office-viewer/api.php`, `drive/office-viewer/index.php`, `drive/os-preferences.php`, `drive/polly_cargar_texto.php`, `drive/polly_list_voices.php`, `drive/polly_task_status.php`, `drive/polly_tasks.php`, `drive/polly_tts.php`, `drive/procesar_textract.php`, `drive/procesar_textract_carpeta.php`, `drive/profile.php`, `drive/psesion.php`, `drive/recycle-bin-api.php`, `drive/recycle-bin.php`, `drive/rekognition_labels.php`, `drive/relock_file.php`, `drive/renombrar_archivo.php`, `drive/renombrar_carpeta.php`, `drive/s3.php`, `drive/server-settings.php`, `drive/set_file_security.php`, `drive/so.php`, `drive/storage_usage.php`, `drive/subir_archivo.php`, `drive/subir_publico.php`, `drive/sync_s3_to_db.php`, `drive/sync_status.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/installer_service_reconcile_contract_smoke.php`, `drive/text-editor/api.php`, `drive/text-editor/index.php`, `drive/three-lab/drive3d-lab.php`, `drive/thumb.php`, `drive/token_audio.php`, `drive/token_texto.php`, `drive/token_video.php`, `drive/traducir_archivo.php`, `drive/transcribir_estado.php`, `drive/transcribir_iniciar.php`, `drive/unlock_file.php`, `drive/up-clean.php`, `drive/up.php`, `drive/update.php`, `drive/upload.php`, `drive/upload_audio_recording.php`, `drive/upload_publico.php`, `drive/validar_php.php`, `drive/ver.php`, `drive/ver_archivo.php`, `drive/ver_pdf.php`, `drive/video-studio/catalog.php`, `drive/video-studio/index.php`, `drive/video-studio/projects.php`, `drive/workstation-control.php`, `drive/workstation-document.php`, `drive/zip_explorer.php`, `drive/zipmanager/api.php`, `drive/zipmanager/index.php`, `drive/zipmanager/jobs.php`, `drive/zoneup.php` |
| `drive/aws.php` | `drive/ec2.php`, `drive/personal_aws_bootstrap.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/PersonalAwsController.php`, `drive/tests/web_os_pending_fixes_smoke.php`, `drive/js/estilo.js`, `drive/js/os-window-manager.js` |
| `drive/bloque_archivos.php` | `drive/s3.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/media_processing_contract_smoke.php`, `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/js/archivos.js`, `drive/js/carpetas.js`, `drive/js/drive3d-scene.js`, `drive/js/elimina-multiple.js`, `drive/js/elimina-uno.js`, `drive/js/imagenes.js`, `drive/js/obtenerFiltros.js` |
| `drive/bloque_carpetas.php` | `drive/s3.php`, `drive/js/carpetas.js`, `drive/js/obtenerFiltros.js` |
| `drive/bloque_footer.php` | `drive/s3.php`, `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/costos_aws.php` | `drive/s3.php` |
| `drive/dataword3d.php` | `drive/so.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/drive3d_native_action_context_test.php`, `drive/three-lab/drive3d-lab.php`, `drive/js/drive3d-surface-placements.js` |
| `drive/delete_multiple.php` | `drive/s3.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/elimina-multiple.js`, `drive/js/file-block.js`, `drive/js/so.js`, `drive/tests/web_os_filesystem_operations_functional.js` |
| `drive/descargar_archivo.php` | `drive/bloque_archivos.php`, `drive/dataword3d.php`, `drive/so.php`, `drive/tests/arcadelink_bulk_contract_regression.php`, `drive/office-viewer/js/viewer.js`, `drive/text-editor/js/editor.js` |
| `drive/drive3d-background-upload.php` | `drive/dataword3d.php`, `drive/js/dataword3d.js` |
| `drive/ec2.php` | `drive/personal_aws_bootstrap.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Admin/ServerConsoleService.php`, `drive/src/View/PersonalAwsPageRenderer.php`, `drive/tests/server_console_contract_smoke.php`, `drive/tests/system_panel_fixture.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_pending_fixes_smoke.php`, `drive/js/estilo.js` |
| `drive/editor.php` | `drive/bloque_archivos.php`, `drive/so.php`, `drive/js/editar-txt.js` |
| `drive/fastdrive-power.php` | `drive/so.php`, `drive/tests/fastdrive_control_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/so-power.js` |
| `drive/federationcloud/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/federationcloud/moderation.php` | `drive/bloque_footer.php`, `drive/src/Admin/ProductionPreflightService.php`, `drive/src/View/FederationOsAdminRenderer.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/so-federation.js` |
| `drive/federationcloud/portal.php` | `drive/bloque_carpetas.php`, `drive/so.php`, `drive/src/Federation/FederationService.php`, `drive/src/View/FederationDropPageRenderer.php`, `drive/src/View/FederationPageRenderer.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/arcadelink-share.js` |
| `drive/federationdrop/d.php` | `drive/app_bootstrap.php`, `drive/dataword3d.php`, `drive/index.php`, `drive/login.php`, `drive/personal_aws_bootstrap.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Federation/FederationDropService.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/tests/catalog_folder_paths_regression.php`, `drive/tests/chunked_upload_cleanup_regression.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/drive3d_native_action_context_test.php`, `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/federationcloud_smoke.php`, `drive/tests/file_copy_regression.php`, `drive/tests/file_mutation_csrf_regression.php`, `drive/tests/folder_deletion_regression.php`, `drive/tests/folder_textract_background_task_contract.php`, `drive/tests/fresh_install_contract_smoke.php`, `drive/tests/idle_stop_office_regression.php`, `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/mail_cloud_phase5_input.php`, `drive/tests/media_processing_contract_smoke.php`, `drive/tests/media_worker_behavior_regression.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_conditional_save_regression.php`, `drive/tests/public_upload_rollback_regression.php`, `drive/tests/recycle_bin_sdk_contract.php`, `drive/tests/setup_entry_guard_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/upload/drivers/Chunked15MBUploader.php`, `drive/upload/drivers/DropboxUploader.php`, `drive/upload/drivers/LocalPresignedPutUploader.php`, `drive/upload/drivers/RemoteUrlUploader.php`, `drive/js/dataword3d.js`, `drive/js/drive3d-surface-placements.js`, `drive/js/mobile-capture.js`, `drive/js/so-screenshot-paste.js`, `drive/js/soportesMediaTypes.js`, `drive/js/subir-chunked.js`, `drive/js/subir-dropzone.js`, `drive/js/subir.js`, `drive/js/upload-center.js` |
| `drive/federationdrop/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/image-editor/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/image-editor/picker.php` | `drive/image-editor/index.php`, `drive/tests/web_os_remote_applications_smoke.php` |
| `drive/image-editor/source.php` | `drive/image-editor/index.php`, `drive/src/Admin/ProductionPreflightService.php`, `drive/tests/image_original_ui_functional.js` |
| `drive/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/login-error.php` | `drive/src/Http/Controller/AuthController.php`, `drive/src/Security/LoginPageGuard.php` |
| `drive/login.php` | `drive/src/Federation/FederationDropGoogleAuthService.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/View/FederationDropPageRenderer.php` |
| `drive/logout.php` | `drive/dataword3d.php`, `drive/notebook.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Federation/FederationDropGoogleAuthService.php`, `drive/src/View/FederationDropPageRenderer.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/mail/admin-setup-view.php` | `drive/mail/index.php` |
| `drive/mail/archive-preferences-view.php` | `drive/mail/index.php` |
| `drive/mail/compose-view.php` | `drive/mail/index.php` |
| `drive/mail/custom-setup-view.php` | `drive/mail/index.php`, `drive/tests/mail_cloud_phase5_preview.js` |
| `drive/mail/desktop-window.php` | `drive/so.php`, `drive/tests/mail_cloud_phase5_desktop.js` |
| `drive/mail/inbox-view.php` | `drive/mail/index.php`, `drive/tests/mail_cloud_phase5_preview.js` |
| `drive/mail/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/mail/institutional-setup-view.php` | `drive/mail/index.php` |
| `drive/mail/oauth-setup-view.php` | `drive/mail/index.php` |
| `drive/node-status.php` | `drive/so.php`, `drive/src/Admin/ProductionPreflightService.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/so-node.js` |
| `drive/notebook.php` | `drive/so.php`, `drive/tests/notebook_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/os-window-manager.js` |
| `drive/office-launch.php` | `drive/so.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_audio_persistence_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/office_kde_chrome_launch_smoke.php`, `drive/tests/office_user_container_identity_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/tests/web_os_desktop_shell_functional.js` |
| `drive/office-viewer/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/os-preferences.php` | `drive/dataword3d.php`, `drive/so.php`, `drive/js/dataword3d.js` |
| `drive/personal_aws_bootstrap.php` | `drive/aws.php`, `drive/ec2.php`, `drive/server-console.php`, `drive/tests/server_console_contract_smoke.php` |
| `drive/psesion.php` | `drive/index.php`, `drive/login.php`, `drive/tests/index_federation_drop_smoke.php` |
| `drive/recycle-bin.php` | `drive/dataword3d.php`, `drive/s3.php`, `drive/so.php` |
| `drive/s3.php` | `drive/app_bootstrap.php`, `drive/ec2.php`, `drive/fastdrive-control.php`, `drive/personal_aws_bootstrap.php`, `drive/so.php`, `drive/src/Http/Controller/AbstractJsonController.php`, `drive/src/View/ActivityCostPageRenderer.php`, `drive/src/View/FederationModerationPageRenderer.php`, `drive/src/View/FederationPortalRenderer.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/src/View/PersonalAwsPageRenderer.php`, `drive/tests/drive3d_native_action_context_test.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/media_processing_contract_smoke.php`, `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/up.php`, `drive/js/archivos.js`, `drive/js/carpetas.js`, `drive/js/federation-share-drive.js`, `drive/js/so.js`, `drive/js/subir.js`, `drive/tests/classic_mutation_csrf_functional.js` |
| `drive/server-console.php` | `drive/ec2.php`, `drive/so.php`, `drive/tests/server_console_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php` |
| `drive/setup/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/so.php` | `drive/bloque_archivos.php`, `drive/dataword3d.php`, `drive/mobile_capture.php`, `drive/recycle-bin.php`, `drive/s3.php`, `drive/src/Admin/ProductionPreflightService.php`, `drive/src/Http/Controller/AbstractJsonController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/View/FederationPageRenderer.php`, `drive/tests/database_backup_contract_smoke.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/drive3d_native_action_context_test.php`, `drive/tests/node_diagnostics_contract_smoke.php`, `drive/tests/node_mysql_monitor_contract_smoke.php`, `drive/tests/notebook_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_audio_persistence_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/office_kde_chrome_launch_smoke.php`, `drive/tests/server_console_contract_smoke.php`, `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_desktop_shell_smoke.php`, `drive/tests/web_os_file_applications_smoke.php`, `drive/tests/web_os_interactions_theme_smoke.php`, `drive/tests/web_os_multiwindow_smoke.php`, `drive/tests/web_os_pending_fixes_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/tests/web_os_theme_contract_smoke.php`, `drive/js/dataword3d.js`, `drive/js/drive3d-actions.js`, `drive/js/notebook.js`, `drive/js/os-window-manager.js`, `drive/js/so-appearance.js`, `drive/js/so.js`, `drive/tests/background_tasks_refresh_functional.js`, `drive/text-editor/js/editor.js` |
| `drive/src/Admin/ManagedRuntimeEnvironment.php` | `drive/app_bootstrap.php`, `drive/personal_aws_bootstrap.php`, `drive/setup/api.php`, `drive/tests/fastdrive_control_contract_smoke.php`, `drive/tests/installer_service_reconcile_contract_smoke.php`, `drive/tests/server_admin_config_smoke.php` |
| `drive/src/Http/Controller/LoginErrorController.php` | `drive/login-error.php` |
| `drive/src/Security/LoginPageGuard.php` | `drive/index.php`, `drive/login.php`, `drive/src/Http/Controller/LoginErrorController.php` |
| `drive/src/Security/LoginRateLimiter.php` | `drive/src/Security/LoginPageGuard.php`, `drive/tests/login_lockout_regression.php`, `drive/tests/security_hardening_smoke.php` |
| `drive/src/Security/SessionManager.php` | `drive/src/Security/LoginPageGuard.php`, `drive/tests/native_authentication_regression.php`, `drive/tests/native_session_revocation_regression.php` |
| `drive/src/Setup/BootstrapSetupAuth.php` | `drive/setup/api.php`, `drive/setup/index.php`, `drive/tests/setup_bootstrap_smoke.php` |
| `drive/src/Setup/SetupEntryGuard.php` | `drive/index.php`, `drive/tests/setup_entry_guard_smoke.php` |
| `drive/text-editor/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/thumb.php` | `drive/bloque_archivos.php`, `drive/dataword3d.php`, `drive/image-editor/picker.php`, `drive/so.php`, `drive/src/Http/Controller/Drive3dBackgroundUploadController.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/file-applications.js`, `drive/js/imagenes.js`, `drive/video-studio/js/studio.js`, `drive/video-studio/js/visual-editor.js` |
| `drive/up.php` | `drive/so.php`, `drive/src/Admin/ProductionPreflightService.php`, `drive/src/Http/Controller/UploadCleanupController.php`, `drive/src/Upload/AdminMultipartUploadService.php`, `drive/tests/database_backup_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/upload_catalog_registration_regression.php`, `drive/tests/upload_task_center_contract.php`, `drive/tests/web_os_contract_smoke.php`, `drive/zoneup.php`, `drive/js/estilo.js`, `drive/js/so-node.js`, `drive/js/zoneup.js`, `drive/mail/js/admin-setup.js`, `drive/mail/js/custom-setup.js`, `drive/tests/mail_cloud_phase5_custom_form.js` |
| `drive/upload.php` | `drive/dataword3d.php`, `drive/s3.php`, `drive/so.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/dataword3d.js`, `drive/js/mobile-capture.js`, `drive/js/so-screenshot-paste.js`, `drive/js/soportesMediaTypes.js`, `drive/js/subir-chunked.js`, `drive/js/subir-dropzone.js`, `drive/js/subir.js`, `drive/js/upload-center.js` |
| `drive/ver_archivo.php` | `drive/bloque_archivos.php`, `drive/dataword3d.php`, `drive/so.php`, `drive/src/Http/Controller/Drive3dBackgroundUploadController.php`, `drive/src/Media/MediaPlaylistService.php`, `drive/src/Security/Drive3dPreferenceSanitizer.php`, `drive/tests/drive3d_surface_picture_test.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/archivos.js`, `drive/js/imagenes.js`, `drive/js/so-appearance.js` |
| `drive/video-studio/desktop-window.php` | `drive/so.php`, `drive/tests/mail_cloud_phase5_desktop.js` |
| `drive/video-studio/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/zipmanager/index.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/zipmanager/index.php` | `drive/bloque_archivos.php`, `drive/bloque_carpetas.php`, `drive/dataword3d.php`, `drive/fastdrive-control.php`, `drive/folder-suggestions.php`, `drive/image-editor/index.php`, `drive/image-editor/picker.php`, `drive/mobile_capture.php`, `drive/notebook-api.php`, `drive/notebook.php`, `drive/office-launch.php`, `drive/s3.php`, `drive/so.php`, `drive/src/Http/Controller/ActivityCostController.php`, `drive/src/Http/Controller/AuthController.php`, `drive/src/Http/Controller/FederationModerationController.php`, `drive/src/Http/Controller/FederationOsAdminController.php`, `drive/src/Http/Controller/LoginErrorController.php`, `drive/src/Http/Controller/TextEditorController.php`, `drive/src/Security/SessionManager.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/index_federation_drop_smoke.php`, `drive/tests/mobile_capture_contract_smoke.php`, `drive/tests/office_dedicated_launcher_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_remote_applications_smoke.php`, `drive/three-lab/drive3d-lab.php`, `drive/js/file-applications.js`, `drive/js/os-window-manager.js`, `drive/mail/js/desktop.js`, `drive/mail/js/mail.js`, `drive/tests/image_editor_layout_functional.js`, `drive/tests/image_original_ui_functional.js`, `drive/tests/mail_cloud_phase5_desktop.js`, `drive/tests/mail_cloud_phase5_preview.js`, `drive/video-studio/js/desktop.js` |
| `drive/zoneup.php` | `drive/so.php`, `drive/src/Upload/AdminMultipartUploadService.php`, `drive/js/zoneup.js` |

## PHP no alcanzables por referencias internas

| Archivo | Referencias encontradas |
|---|---|
| `drive/actualizar_ruta.php` | `drive/js/carpetas.js`, `drive/js/obtenerFiltros.js` |
| `drive/api/legal-content.php` | `drive/tests/fixtures/legal_api_router.php` |
| `drive/api/legal.php` | ninguna |
| `drive/api/native.php` | ninguna |
| `drive/background_tasks.php` | `drive/js/background-tasks.js`, `drive/zipmanager/zipmanager.js` |
| `drive/bin/activity_retention.php` | ninguna |
| `drive/bin/arcadecloud-drive-admin-helper.php` | `drive/tests/fastdrive_control_contract_smoke.php`, `drive/tests/installer_service_reconcile_contract_smoke.php`, `drive/tests/local_container_capabilities_regression.php`, `drive/tests/mail_cloud_phase5_admin_setup.php`, `drive/tests/node_diagnostics_control_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/server_console_contract_smoke.php`, `drive/tests/setup_finalize_contract_smoke.php`, `drive/tests/web_os_pending_fixes_smoke.php` |
| `drive/bin/arcadecloud-drive-updater.php` | `drive/tests/installer_service_reconcile_contract_smoke.php` |
| `drive/bin/fastdrive_safe_worker_reload.php` | ninguna |
| `drive/bin/federation_catalog_migrate.php` | `drive/src/Admin/ProductionPreflightService.php`, `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/installer_service_reconcile_contract_smoke.php`, `drive/tests/setup_finalize_contract_smoke.php` |
| `drive/bin/federation_drop_cleanup.php` | ninguna |
| `drive/bin/federation_endpoint_refresh.php` | `drive/bin/federation_https_reconcile.php`, `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_https_contract_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php`, `drive/tests/media_processing_contract_smoke.php`, `drive/tests/setup_finalize_contract_smoke.php` |
| `drive/bin/federation_https_reconcile.php` | `drive/tests/federation_https_contract_smoke.php` |
| `drive/bin/federation_identity_backup.php` | ninguna |
| `drive/bin/federation_identity_init.php` | ninguna |
| `drive/bin/federation_identity_name.php` | ninguna |
| `drive/bin/federation_identity_restore.php` | ninguna |
| `drive/bin/federation_provider_request.php` | `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/bin/federation_replica_presence.php` | ninguna |
| `drive/bin/federation_sync.php` | `drive/src/Admin/ProductionPreflightService.php`, `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/bin/folder_textract_worker.php` | `drive/src/Application/BackgroundWorkerLauncher.php`, `drive/tests/folder_textract_background_task_contract.php` |
| `drive/bin/mail_cloud_archive_worker.php` | ninguna |
| `drive/bin/mail_cloud_backup_cipher.php` | ninguna |
| `drive/bin/mail_cloud_backup_restore_directory.php` | ninguna |
| `drive/bin/mail_cloud_local_retention.php` | ninguna |
| `drive/bin/mail_cloud_migrate.php` | `drive/tests/installer_service_reconcile_contract_smoke.php` |
| `drive/bin/mail_cloud_verify_receipt.php` | ninguna |
| `drive/bin/media_processing_worker.php` | ninguna |
| `drive/bin/move_job_worker.php` | `drive/src/Application/BackgroundWorkerLauncher.php` |
| `drive/bin/node_pressure_collect.php` | ninguna |
| `drive/bin/polly_reconcile.php` | `drive/src/Application/BackgroundWorkerLauncher.php`, `drive/tests/transcribe_s3_recovery_contract_smoke.php` |
| `drive/bin/production_preflight.php` | `drive/tests/production_preflight_contract_smoke.php` |
| `drive/bin/recycle_bin_expiry.php` | ninguna |
| `drive/bin/recycle_bin_preflight.php` | ninguna |
| `drive/bin/recycle_bin_worker.php` | `drive/src/Application/BackgroundWorkerLauncher.php` |
| `drive/bin/server_maintenance_worker.php` | `drive/src/Application/BackgroundWorkerLauncher.php` |
| `drive/bin/sync_node_worker.php` | ninguna |
| `drive/bin/sync_schema_migrate.php` | ninguna |
| `drive/bin/sync_worker.php` | `drive/src/Application/BackgroundWorkerLauncher.php` |
| `drive/bin/transcribe_reconcile.php` | `drive/src/Application/BackgroundWorkerLauncher.php`, `drive/tests/transcribe_s3_recovery_contract_smoke.php` |
| `drive/bin/upload_cleanup.php` | `drive/src/Http/Controller/UploadCleanupController.php` |
| `drive/bin/upload_task_reconcile.php` | ninguna |
| `drive/bin/workstation_health.php` | `drive/tests/workstation_phase1_contract_smoke.php` |
| `drive/bin/zip_job_worker.php` | `drive/src/Application/BackgroundWorkerLauncher.php` |
| `drive/bin/zip_maintenance.php` | ninguna |
| `drive/buscar_archivo.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/ai-search.js`, `drive/js/archivos.js`, `drive/js/so-search.js`, `drive/tests/web_os_search_location_functional.js` |
| `drive/comprehend_archivo.php` | `drive/js/aws-comprehend.js` |
| `drive/crear_carpeta.php` | `drive/js/carpetas.js`, `drive/tests/classic_mutation_csrf_functional.js` |
| `drive/create_folder_document.php` | `drive/js/folder-document.js`, `drive/js/so-new-text-file.js` |
| `drive/database-backup.php` | `drive/src/Admin/ProductionPreflightService.php`, `drive/tests/database_backup_contract_smoke.php`, `drive/js/so-node.js` |
| `drive/descargar.php` | `drive/js/descarga-uno.js` |
| `drive/descargar_zip.php` | `drive/js/descarga-multiple.js`, `drive/js/file-block.js` |
| `drive/download.php` | ninguna |
| `drive/download_multiple.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/so.js` |
| `drive/ec2-cron.php` | ninguna |
| `drive/editor-legacy.php` | ninguna |
| `drive/eliminar_archivo.php` | `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/js/archivos.js`, `drive/js/elimina-uno.js`, `drive/js/so-clipboard.js`, `drive/tests/classic_mutation_csrf_functional.js` |
| `drive/eliminar_carpeta.php` | `drive/js/carpetas.js` |
| `drive/encriptar_archivo.php` | `drive/js/archivos.js` |
| `drive/fastdrive-control.php` | `drive/tests/fastdrive_control_contract_smoke.php` |
| `drive/fastdrive-wake.php` | `drive/tests/fastdrive_control_contract_smoke.php` |
| `drive/federationcloud/access-request.php` | `drive/src/Federation/FederationAccessService.php`, `drive/src/Federation/FederationHttpClient.php` |
| `drive/federationcloud/access-status.php` | `drive/src/Federation/FederationAccessService.php`, `drive/src/Federation/FederationHttpClient.php` |
| `drive/federationcloud/access.php` | `drive/js/federation-portal.js` |
| `drive/federationcloud/collection.php` | `drive/tests/arcadelink_bulk_contract_regression.php`, `drive/tests/arcadelink_collection_regression.php`, `drive/js/arcadelink-share.js` |
| `drive/federationcloud/create.php` | `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/arcadelink-share.js` |
| `drive/federationcloud/drop-ingress.php` | `drive/src/Federation/FederationDropIngressService.php`, `drive/src/Federation/FederationHttpClient.php` |
| `drive/federationcloud/moderation-api.php` | `drive/src/View/FederationModerationPageRenderer.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js` |
| `drive/federationcloud/name-availability.php` | `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationNodeAdminService.php` |
| `drive/federationcloud/node-admin.php` | `drive/js/federation-footer.js` |
| `drive/federationcloud/node.php` | `drive/bin/federation_provider_request.php`, `drive/src/Admin/ProductionPreflightService.php`, `drive/src/Federation/FederationCustomsService.php`, `drive/src/Federation/FederationDirectoryService.php`, `drive/src/Federation/FederationDropIngressService.php`, `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationProviderAuthorizationService.php`, `drive/src/Federation/FederationReplicaPresenceService.php`, `drive/src/Federation/FederationResolverService.php`, `drive/tests/federation_customs_contract_smoke.php`, `drive/js/so-node.js` |
| `drive/federationcloud/nodes.php` | `drive/src/Federation/FederationHttpClient.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js`, `drive/js/so-node.js` |
| `drive/federationcloud/os-admin.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/so-federation.js` |
| `drive/federationcloud/provider-admin.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js` |
| `drive/federationcloud/provider-presence.php` | `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationReplicaPresenceService.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/federationcloud/provider-request.php` | `drive/bin/federation_provider_request.php`, `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationProviderAuthorizationService.php`, `drive/src/Federation/FederationReplicaPresenceService.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/federationcloud/providers.php` | `drive/src/Federation/FederationHttpClient.php` |
| `drive/federationcloud/public-drive.php` | `drive/js/federation-portal.js` |
| `drive/federationcloud/register.php` | `drive/src/Federation/FederationCustomsService.php`, `drive/src/Federation/FederationDirectoryService.php`, `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationNodeAdminService.php`, `drive/src/Http/Controller/FederationProviderController.php`, `drive/tests/federation_customs_contract_smoke.php` |
| `drive/federationcloud/replica-offer.php` | `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationReplicaService.php` |
| `drive/federationcloud/replica-open.php` | `drive/src/Federation/FederationService.php`, `drive/js/federation-portal.js` |
| `drive/federationcloud/replica-resolve.php` | `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationReplicaResolverService.php`, `drive/tests/federation_public_download_failover_smoke.php` |
| `drive/federationcloud/replica.php` | `drive/src/Admin/ProductionPreflightService.php`, `drive/js/federation-portal.js` |
| `drive/federationcloud/report-api.php` | `drive/src/View/FederationReportPageRenderer.php` |
| `drive/federationcloud/report.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/js/federation-drop.js`, `drive/js/federation-portal.js`, `drive/mail/js/admin-setup.js` |
| `drive/federationcloud/resolve.php` | `drive/src/Federation/FederationHttpClient.php`, `drive/src/Federation/FederationReplicaResolverService.php`, `drive/src/Federation/FederationResolverService.php`, `drive/tests/federation_public_download_failover_smoke.php` |
| `drive/federationcloud/resource.php` | `drive/src/Admin/ProductionPreflightService.php` |
| `drive/federationcloud/search.php` | `drive/src/Admin/ProductionPreflightService.php`, `drive/js/federation-portal.js` |
| `drive/federationcloud/share-drive.php` | `drive/js/federation-share-drive.js` |
| `drive/federationcloud/sync-pull.php` | `drive/src/Federation/FederationGossipService.php`, `drive/src/Federation/FederationHttpClient.php` |
| `drive/federationcloud/sync-push.php` | `drive/src/Federation/FederationGossipService.php`, `drive/src/Federation/FederationHttpClient.php` |
| `drive/federationcloud/sync-status.php` | ninguna |
| `drive/federationdrop/api.php` | `drive/src/View/FederationModerationPageRenderer.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/fresh_install_contract_smoke.php`, `drive/tests/notebook_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-drop.js`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js`, `drive/js/notebook.js`, `drive/js/recycle-bin.js`, `drive/js/setup.js`, `drive/office-viewer/js/viewer.js`, `drive/text-editor/js/api.js`, `drive/text-editor/js/editor.js`, `drive/zipmanager/zipmanager.js` |
| `drive/federationdrop/arcadelink.php` | `drive/src/Federation/FederationDropService.php` |
| `drive/federationdrop/google-callback.php` | `drive/src/Federation/FederationDropGoogleAuthConfig.php`, `drive/tests/federation_drop_google_oidc_smoke.php` |
| `drive/federationdrop/google-login.php` | `drive/src/Federation/FederationDropGoogleAuthService.php`, `drive/src/View/FederationDropPageRenderer.php` |
| `drive/federationdrop/google-logout.php` | `drive/src/Federation/FederationDropGoogleAuthService.php`, `drive/src/View/FederationDropPageRenderer.php` |
| `drive/folder-suggestions.php` | `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_multiwindow_smoke.php`, `drive/js/os-window-manager.js` |
| `drive/generar_token.php` | `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/archivos.js`, `drive/js/so-share.js` |
| `drive/generate_folder_detail.php` | `drive/js/so-folders.js` |
| `drive/guardar_bloques_texto.php` | `drive/editor-legacy.php`, `drive/text-editor/js/api.js` |
| `drive/guardar_texto.php` | ninguna |
| `drive/image-editor/folders.php` | `drive/image-editor/image-editor.js` |
| `drive/image-editor/save.php` | `drive/image-editor/image-editor.js` |
| `drive/image-rotate.php` | `drive/js/file-applications.js` |
| `drive/leer_texto.php` | `drive/editor-legacy.php`, `drive/text-editor/js/api.js` |
| `drive/listar_carpetas.php` | `drive/js/carpetas.js` |
| `drive/mail/admin-setup.php` | `drive/mail/js/admin-setup.js` |
| `drive/mail/inbox.php` | `drive/mail/js/archive-preferences.js`, `drive/mail/js/inbox.js`, `drive/tests/mail_cloud_phase5_inbox.js` |
| `drive/mail/oauth-begin.php` | `drive/mail/js/oauth-setup.js` |
| `drive/mail/oauth-callback.php` | `drive/src/Mail/Setup/MailOAuthDesktopProfile.php`, `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/mail_cloud_phase5_oauth_profile.php`, `drive/tests/mail_cloud_phase5_oauth_secret.php` |
| `drive/mail/remove-account.php` | `drive/mail/js/mail.js`, `drive/tests/mail_cloud_phase5_preview.js` |
| `drive/mail/setup.php` | `drive/mail/js/admin-setup.js`, `drive/mail/js/custom-setup.js`, `drive/tests/mail_cloud_phase5_custom_form.js` |
| `drive/mail/submission.php` | `drive/mail/js/compose.js`, `drive/tests/mail_cloud_phase7_compose.js` |
| `drive/media_playlist.php` | `drive/js/media-floating.js`, `drive/js/os-media-cloud.js` |
| `drive/media_processing.php` | `drive/tests/media_processing_contract_smoke.php`, `drive/js/background-tasks.js`, `drive/js/compute-node-idle.js`, `drive/js/media-processing.js`, `drive/video-studio/js/studio.js` |
| `drive/migrations/20260930_add_users_os_preferences.php` | ninguna |
| `drive/mobile-capture-upload.php` | `drive/tests/mobile_capture_contract_smoke.php`, `drive/js/mobile-capture.js` |
| `drive/mobile_capture.php` | `drive/tests/mobile_capture_contract_smoke.php` |
| `drive/move_multiple.php` | ninguna |
| `drive/move_task.php` | `drive/js/move-tasks.js` |
| `drive/move_task_status.php` | `drive/js/move-tasks.js`, `drive/js/so-clipboard.js` |
| `drive/mover_archivo.php` | `drive/js/archivos.js` |
| `drive/mover_carpeta.php` | `drive/js/carpetas.js` |
| `drive/notebook-api.php` | `drive/tests/notebook_contract_smoke.php`, `drive/js/notebook.js` |
| `drive/office-gateway.php` | `drive/tests/compute_admission_lock_contract_smoke.php`, `drive/tests/office_gateway_audio_ui_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/office_kde_chrome_launch_smoke.php`, `drive/tests/office_kde_pam_clock_smoke.php`, `drive/tests/office_user_container_identity_smoke.php` |
| `drive/office-viewer/api.php` | `drive/src/View/FederationModerationPageRenderer.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/fresh_install_contract_smoke.php`, `drive/tests/notebook_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-drop.js`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js`, `drive/js/notebook.js`, `drive/js/recycle-bin.js`, `drive/js/setup.js`, `drive/office-viewer/js/viewer.js`, `drive/text-editor/js/api.js`, `drive/text-editor/js/editor.js`, `drive/zipmanager/zipmanager.js` |
| `drive/office-viewer/worker.php` | `drive/bin/mail_cloud_archive_worker.php`, `drive/src/Application/BackgroundWorkerLauncher.php`, `drive/tests/folder_textract_background_task_contract.php`, `drive/office-viewer/js/document.js` |
| `drive/polly_cargar_texto.php` | `drive/js/polly.js` |
| `drive/polly_list_voices.php` | `drive/js/polly.js` |
| `drive/polly_task_status.php` | ninguna |
| `drive/polly_tasks.php` | ninguna |
| `drive/polly_tts.php` | `drive/js/polly-background.js`, `drive/js/polly.js` |
| `drive/procesar_textract.php` | `drive/js/polly.js` |
| `drive/procesar_textract_carpeta.php` | `drive/tests/folder_textract_contract_smoke.php`, `drive/js/so-folders.js` |
| `drive/profile.php` | `drive/js/profile.js` |
| `drive/recycle-bin-api.php` | `drive/js/recycle-bin.js` |
| `drive/rekognition_labels.php` | `drive/js/polly.js` |
| `drive/relock_file.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/archivos.js`, `drive/js/file-security.js` |
| `drive/renombrar_archivo.php` | `drive/js/archivos.js`, `drive/js/so.js` |
| `drive/renombrar_carpeta.php` | `drive/js/carpetas.js` |
| `drive/server-settings.php` | `drive/src/View/FederationOsAdminRenderer.php`, `drive/js/server-admin.js` |
| `drive/set_file_security.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/archivos.js`, `drive/js/file-security.js`, `drive/tests/classic_mutation_csrf_functional.js` |
| `drive/setup/api.php` | `drive/src/View/FederationModerationPageRenderer.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/fresh_install_contract_smoke.php`, `drive/tests/notebook_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-drop.js`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js`, `drive/js/notebook.js`, `drive/js/recycle-bin.js`, `drive/js/setup.js`, `drive/office-viewer/js/viewer.js`, `drive/text-editor/js/api.js`, `drive/text-editor/js/editor.js`, `drive/zipmanager/zipmanager.js` |
| `drive/src/Activity/AccountingProfile.php` | `drive/tests/accounting_profile_smoke.php` |
| `drive/src/Activity/ActivityCostRecorder.php` | ninguna |
| `drive/src/Activity/ActivityCostRepository.php` | ninguna |
| `drive/src/Activity/ActivityCostService.php` | ninguna |
| `drive/src/Activity/ActivityRetentionService.php` | `drive/tests/activity_retention_regression.php` |
| `drive/src/Activity/AwsUnitPriceCatalog.php` | `drive/tests/aws_cost_attribution_safety_smoke.php` |
| `drive/src/Activity/PollyTaskReconciler.php` | `drive/tests/transcribe_s3_recovery_contract_smoke.php` |
| `drive/src/Activity/TranscriptionCostAttribution.php` | ninguna |
| `drive/src/Activity/TranscriptionReconciler.php` | `drive/tests/transcribe_s3_recovery_contract_smoke.php` |
| `drive/src/Activity/UserAwsAccounting.php` | `drive/tests/user_aws_accounting_smoke.php` |
| `drive/src/Admin/ArcadeCloudUpdaterService.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/installer_service_reconcile_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Admin/DatabaseBackupService.php` | `drive/tests/database_backup_contract_smoke.php` |
| `drive/src/Admin/DatabaseSqlDumpWriter.php` | `drive/src/Admin/ProductionPreflightService.php`, `drive/tests/database_backup_contract_smoke.php`, `drive/tests/database_backup_encoding_regression.php`, `drive/tests/database_dump_full_integration.php` |
| `drive/src/Admin/FastDriveControlService.php` | `drive/tests/compute_admission_lock_contract_smoke.php`, `drive/tests/fastdrive_control_contract_smoke.php` |
| `drive/src/Admin/FastDriveWakeService.php` | `drive/tests/fastdrive_control_contract_smoke.php` |
| `drive/src/Admin/NodeServiceControlService.php` | `drive/tests/node_diagnostics_control_smoke.php` |
| `drive/src/Admin/PrivilegedServerHelper.php` | `drive/setup/api.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/server_console_contract_smoke.php`, `drive/tests/setup_finalize_contract_smoke.php` |
| `drive/src/Admin/ProductionPreflightService.php` | `drive/tests/production_preflight_contract_smoke.php` |
| `drive/src/Admin/ServerConsoleService.php` | `drive/tests/server_console_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Admin/ServerMaintenanceJobStore.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Admin/ServerMaintenanceService.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Admin/ServerSettingsAdminService.php` | ninguna |
| `drive/src/Admin/ServerTaskActivityProbe.php` | `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_pending_fixes_smoke.php` |
| `drive/src/Application/AiFileSearchService.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Application/ArchiveFormat.php` | `drive/tests/archive_format_smoke.php`, `drive/tests/zip_compression_receipt_smoke.php`, `drive/tests/zip_maintenance_smoke.php` |
| `drive/src/Application/BackgroundWorkerLauncher.php` | `drive/tests/folder_textract_background_task_contract.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Application/Drive3dBackgroundFolderService.php` | `drive/tests/drive3d_background_folder_test.php` |
| `drive/src/Application/DrivePageService.php` | ninguna |
| `drive/src/Application/DrivePageViewModel.php` | ninguna |
| `drive/src/Application/FileAccessService.php` | `drive/tests/arcadelink_bulk_contract_regression.php` |
| `drive/src/Application/FileKeyRotationService.php` | ninguna |
| `drive/src/Application/FileListService.php` | `drive/tests/large_folder_regression.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Application/FileMutationService.php` | `drive/tests/storage_object_name_codec_regression.php`, `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Application/FileSearchService.php` | `drive/tests/large_folder_regression.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Application/FolderDetailCatalogService.php` | ninguna |
| `drive/src/Application/FolderDocumentService.php` | `drive/tests/folder_document_sanitizer.php` |
| `drive/src/Application/FolderMutationService.php` | `drive/tests/storage_object_name_codec_regression.php`, `drive/tests/web_os_clipboard_contract_smoke.php` |
| `drive/src/Application/FolderQueryService.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Application/MoveJobService.php` | `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Application/NativeDrivePolicy.php` | `drive/tests/native_drive_policy_regression.php` |
| `drive/src/Application/NativeDriveService.php` | ninguna |
| `drive/src/Application/OfficeViewerPolicy.php` | `drive/office-viewer/worker.php` |
| `drive/src/Application/PhpLintService.php` | `drive/tests/text_editor_range_regression.php` |
| `drive/src/Application/TemporaryZip.php` | ninguna |
| `drive/src/Application/TextBlockDecoder.php` | `drive/tests/text_editor_range_regression.php` |
| `drive/src/Application/TextFileReconstruction.php` | `drive/tests/text_editor_range_regression.php` |
| `drive/src/Application/TextFileService.php` | `drive/tests/text_editor_range_regression.php` |
| `drive/src/Application/UploadDestinationService.php` | ninguna |
| `drive/src/Application/ZipCleanupPolicy.php` | `drive/tests/archive_format_smoke.php`, `drive/tests/zip_maintenance_smoke.php` |
| `drive/src/Application/ZipCompressionPlan.php` | ninguna |
| `drive/src/Application/ZipCompressionPublisher.php` | ninguna |
| `drive/src/Application/ZipCompressionReceipt.php` | `drive/tests/archive_format_smoke.php`, `drive/tests/zip_compression_receipt_smoke.php` |
| `drive/src/Application/ZipDownloadService.php` | ninguna |
| `drive/src/Application/ZipExplorerService.php` | `drive/tests/native_zip_json_authorization.php`, `drive/tests/zip_lambda_integration_contract_smoke.php`, `drive/tests/zip_large_archive_contract_smoke.php` |
| `drive/src/Application/ZipExtractionPublicationPlan.php` | `drive/tests/zip_extraction_publication_plan_smoke.php` |
| `drive/src/Application/ZipExtractionPublisher.php` | ninguna |
| `drive/src/Application/ZipJobReconciler.php` | ninguna |
| `drive/src/Application/ZipJobRequest.php` | ninguna |
| `drive/src/Application/ZipJobStore.php` | `drive/tests/zip_job_store_integration.php` |
| `drive/src/Application/ZipJobWorker.php` | ninguna |
| `drive/src/Application/ZipLambdaExplorerService.php` | `drive/tests/native_zip_json_authorization.php`, `drive/tests/zip_lambda_integration_contract_smoke.php`, `drive/tests/zip_large_archive_contract_smoke.php` |
| `drive/src/Application/ZipManagerCatalog.php` | ninguna |
| `drive/src/Application/ZipRecoveryInspector.php` | ninguna |
| `drive/src/Application/ZipRecoveryPolicy.php` | `drive/tests/zip_maintenance_smoke.php` |
| `drive/src/Application/ZipRecoveryService.php` | ninguna |
| `drive/src/Application/ZipTaskPresenter.php` | `drive/tests/zip_task_presenter_smoke.php` |
| `drive/src/Application/ZipTemporaryCleanup.php` | ninguna |
| `drive/src/Application/ZipWorkerLambda.php` | ninguna |
| `drive/src/Aws/AwsCostService.php` | ninguna |
| `drive/src/Aws/ComprehendFileService.php` | ninguna |
| `drive/src/Aws/CostCacheBudget.php` | `drive/tests/cost_cache_budget_test.php` |
| `drive/src/Aws/CostExplorerGateway.php` | ninguna |
| `drive/src/Aws/Ec2CostGuardService.php` | ninguna |
| `drive/src/Aws/Ec2CronLogger.php` | ninguna |
| `drive/src/Aws/Ec2Gateway.php` | ninguna |
| `drive/src/Aws/FileMetadataRepository.php` | ninguna |
| `drive/src/Aws/FileRecordLocator.php` | `drive/tests/media_processing_contract_smoke.php` |
| `drive/src/Aws/FolderTextractJobStore.php` | `drive/tests/folder_textract_background_task_contract.php` |
| `drive/src/Aws/FolderTextractService.php` | `drive/tests/folder_textract_background_task_contract.php`, `drive/tests/folder_textract_contract_smoke.php` |
| `drive/src/Aws/GeneratedFileRepository.php` | `drive/tests/media_processing_contract_smoke.php` |
| `drive/src/Aws/PersonalAwsConfig.php` | ninguna |
| `drive/src/Aws/PersonalAwsRuntime.php` | ninguna |
| `drive/src/Aws/PersonalTotpService.php` | ninguna |
| `drive/src/Aws/PollyFileService.php` | ninguna |
| `drive/src/Aws/RdsGateway.php` | ninguna |
| `drive/src/Aws/RekognitionFileService.php` | ninguna |
| `drive/src/Aws/SesEmailService.php` | ninguna |
| `drive/src/Aws/TextractFileService.php` | ninguna |
| `drive/src/Aws/TranscriptionFileService.php` | `drive/tests/transcribe_s3_recovery_contract_smoke.php` |
| `drive/src/Aws/TranslateFileService.php` | ninguna |
| `drive/src/Book/BookAiLayoutService.php` | ninguna |
| `drive/src/Book/BookLayout.php` | `drive/tests/book_ai_layout.php` |
| `drive/src/Book/BookLayoutStore.php` | `drive/tests/book_ai_layout.php` |
| `drive/src/Console/ActivityRetentionCommand.php` | ninguna |
| `drive/src/Console/FolderTextractWorkerCommand.php` | `drive/tests/folder_textract_background_task_contract.php` |
| `drive/src/Console/MediaProcessingWorkerCommand.php` | `drive/tests/fresh_install_contract_smoke.php`, `drive/tests/media_processing_contract_smoke.php` |
| `drive/src/Console/MoveJobWorkerCommand.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Console/ServerMaintenanceWorkerCommand.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Console/SyncWorkerCommand.php` | ninguna |
| `drive/src/Console/UploadCleanupCommand.php` | ninguna |
| `drive/src/Core/ApplicationKernel.php` | ninguna |
| `drive/src/Core/BackgroundWorkerLease.php` | ninguna |
| `drive/src/Core/DriveApplication.php` | ninguna |
| `drive/src/Federation/ArcadeLinkFileFormat.php` | `drive/tests/arcadelink_collection_regression.php` |
| `drive/src/Federation/ArcadeLinkService.php` | `drive/bin/federation_provider_request.php`, `drive/tests/arcadelink_collection_regression.php`, `drive/tests/federationcloud_smoke.php` |
| `drive/src/Federation/FederatedCatalogRepository.php` | `drive/tests/federation_delivery_history_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederatedResourceRepository.php` | `drive/tests/arcadelink_bulk_contract_regression.php` |
| `drive/src/Federation/FederationAccessMessageCodec.php` | `drive/tests/federation_access_message_smoke.php` |
| `drive/src/Federation/FederationAccessRepository.php` | ninguna |
| `drive/src/Federation/FederationAccessService.php` | ninguna |
| `drive/src/Federation/FederationCatalogService.php` | `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_delivery_history_contract_smoke.php` |
| `drive/src/Federation/FederationCodec.php` | `drive/bin/federation_identity_backup.php`, `drive/bin/federation_identity_init.php`, `drive/bin/federation_identity_name.php`, `drive/bin/federation_identity_restore.php`, `drive/bin/federation_provider_request.php`, `drive/tests/federation_access_message_smoke.php`, `drive/tests/federation_catalog_event_smoke.php`, `drive/tests/federation_directory_smoke.php`, `drive/tests/federation_drop_ingress_smoke.php`, `drive/tests/federation_node_name_admin_smoke.php`, `drive/tests/federation_provider_smoke.php`, `drive/tests/federation_replica_smoke.php`, `drive/tests/federationcloud_smoke.php` |
| `drive/src/Federation/FederationConfig.php` | `drive/bin/federation_provider_request.php`, `drive/tests/federation_directory_smoke.php`, `drive/tests/federation_node_name_admin_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php`, `drive/tests/federationcloud_smoke.php` |
| `drive/src/Federation/FederationContentFingerprintService.php` | `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationCustomsService.php` | `drive/tests/federation_customs_contract_smoke.php` |
| `drive/src/Federation/FederationDirectoryService.php` | `drive/tests/federation_customs_contract_smoke.php` |
| `drive/src/Federation/FederationDownloadAuditRepository.php` | `drive/tests/federation_download_audit_contract_smoke.php` |
| `drive/src/Federation/FederationDropAccountRepository.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Federation/FederationDropConfig.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Federation/FederationDropEncryptedCookie.php` | `drive/tests/federation_drop_google_oidc_smoke.php` |
| `drive/src/Federation/FederationDropGoogleAuthConfig.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Federation/FederationDropGoogleAuthService.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Federation/FederationDropGoogleOidcClient.php` | `drive/tests/federation_drop_google_oidc_smoke.php` |
| `drive/src/Federation/FederationDropIngressCodec.php` | `drive/tests/federation_drop_ingress_smoke.php` |
| `drive/src/Federation/FederationDropIngressDownloader.php` | ninguna |
| `drive/src/Federation/FederationDropIngressRepository.php` | `drive/tests/federation_drop_ingress_smoke.php` |
| `drive/src/Federation/FederationDropIngressService.php` | `drive/tests/federation_drop_ingress_smoke.php` |
| `drive/src/Federation/FederationDropRepository.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Federation/FederationDropService.php` | `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationDropStorageService.php` | `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationDropStripeCheckoutService.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Federation/FederationDropStripeClient.php` | `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/federation_drop_stripe_smoke.php` |
| `drive/src/Federation/FederationDropStripeWebhookVerifier.php` | `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/federation_drop_stripe_smoke.php` |
| `drive/src/Federation/FederationDropWorkerService.php` | ninguna |
| `drive/src/Federation/FederationEndpointResolver.php` | `drive/bin/federation_https_reconcile.php`, `drive/tests/federation_endpoint_resolver_smoke.php` |
| `drive/src/Federation/FederationEventCodec.php` | `drive/tests/federation_catalog_event_smoke.php`, `drive/tests/federation_delivery_history_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationEventStore.php` | `drive/tests/federation_sequence_allocator_contract.php` |
| `drive/src/Federation/FederationException.php` | `drive/bin/federation_https_reconcile.php`, `drive/bin/federation_identity_backup.php`, `drive/bin/federation_identity_init.php`, `drive/bin/federation_identity_name.php`, `drive/bin/federation_identity_restore.php`, `drive/bin/federation_provider_request.php`, `drive/tests/federation_access_message_smoke.php`, `drive/tests/federation_catalog_event_smoke.php`, `drive/tests/federation_directory_smoke.php`, `drive/tests/federation_drop_google_oidc_smoke.php`, `drive/tests/federation_drop_ingress_smoke.php`, `drive/tests/federation_drop_stripe_smoke.php`, `drive/tests/federation_endpoint_resolver_smoke.php`, `drive/tests/federation_node_name_admin_smoke.php`, `drive/tests/federation_provider_smoke.php`, `drive/tests/federation_public_download_failover_smoke.php`, `drive/tests/federation_replica_smoke.php`, `drive/tests/federationcloud_smoke.php` |
| `drive/src/Federation/FederationGossipService.php` | ninguna |
| `drive/src/Federation/FederationHttpClient.php` | `drive/bin/federation_provider_request.php`, `drive/tests/federation_public_download_failover_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/src/Federation/FederationIngressQueueRepository.php` | `drive/tests/federation_customs_contract_smoke.php` |
| `drive/src/Federation/FederationLocationSelector.php` | `drive/tests/federation_public_download_failover_smoke.php`, `drive/tests/federation_replica_smoke.php` |
| `drive/src/Federation/FederationModerationRepository.php` | `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationModerationSchemaService.php` | `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationModerationService.php` | `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationMultiSourceDownloader.php` | `drive/tests/federation_delivery_history_contract_smoke.php`, `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/federation_replica_smoke.php` |
| `drive/src/Federation/FederationNodeAdminService.php` | `drive/tests/setup_finalize_contract_smoke.php` |
| `drive/src/Federation/FederationNodeDescriptorValidator.php` | `drive/bin/federation_provider_request.php`, `drive/tests/federation_directory_smoke.php` |
| `drive/src/Federation/FederationNodeRepository.php` | `drive/tests/federation_customs_contract_smoke.php` |
| `drive/src/Federation/FederationOriginStorageResolver.php` | `drive/tests/federation_public_download_failover_smoke.php` |
| `drive/src/Federation/FederationPeerSyncRepository.php` | ninguna |
| `drive/src/Federation/FederationProviderAuthorizationRepository.php` | `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/src/Federation/FederationProviderAuthorizationService.php` | `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/src/Federation/FederationProviderGrant.php` | `drive/bin/federation_provider_request.php`, `drive/tests/federation_provider_smoke.php`, `drive/tests/federation_replica_smoke.php` |
| `drive/src/Federation/FederationPublicImportRepository.php` | ninguna |
| `drive/src/Federation/FederationPublicImportService.php` | ninguna |
| `drive/src/Federation/FederationReplicaDownloader.php` | `drive/tests/federation_drop_ingress_smoke.php`, `drive/tests/federation_public_download_failover_smoke.php` |
| `drive/src/Federation/FederationReplicaMessageCodec.php` | `drive/tests/federation_replica_smoke.php` |
| `drive/src/Federation/FederationReplicaPresenceService.php` | `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/src/Federation/FederationReplicaRepository.php` | `drive/tests/federation_replica_smoke.php` |
| `drive/src/Federation/FederationReplicaResolverService.php` | `drive/tests/federation_delivery_history_contract_smoke.php`, `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/federation_public_download_failover_smoke.php`, `drive/tests/federation_replica_smoke.php` |
| `drive/src/Federation/FederationReplicaService.php` | `drive/tests/federation_public_download_failover_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php`, `drive/tests/federation_replica_smoke.php` |
| `drive/src/Federation/FederationResolverService.php` | ninguna |
| `drive/src/Federation/FederationResourceDeliveryRepository.php` | `drive/tests/federation_delivery_history_contract_smoke.php` |
| `drive/src/Federation/FederationResourceDeliveryService.php` | `drive/tests/federation_delivery_history_contract_smoke.php` |
| `drive/src/Federation/FederationSchemaMigrationService.php` | `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/installer_service_reconcile_contract_smoke.php` |
| `drive/src/Federation/FederationSeedConfig.php` | `drive/tests/federation_directory_smoke.php` |
| `drive/src/Federation/FederationService.php` | `drive/tests/arcadelink_bulk_contract_regression.php`, `drive/tests/arcadelink_collection_regression.php`, `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Federation/FederationShareDownloader.php` | ninguna |
| `drive/src/Federation/FederationShareDriveRepository.php` | ninguna |
| `drive/src/Federation/FederationShareDriveService.php` | ninguna |
| `drive/src/Federation/FederationSourceFailover.php` | `drive/tests/federation_public_download_failover_smoke.php` |
| `drive/src/Federation/FederationSyncConfig.php` | ninguna |
| `drive/src/Federation/FederationSyncCycleService.php` | `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/src/Federation/NodeIdentityBackupService.php` | `drive/bin/federation_identity_backup.php`, `drive/bin/federation_identity_restore.php`, `drive/tests/federation_directory_smoke.php` |
| `drive/src/Federation/NodeIdentityService.php` | `drive/bin/federation_identity_backup.php`, `drive/bin/federation_identity_init.php`, `drive/bin/federation_identity_name.php`, `drive/bin/federation_identity_restore.php`, `drive/bin/federation_provider_request.php`, `drive/tests/federation_access_message_smoke.php`, `drive/tests/federation_catalog_event_smoke.php`, `drive/tests/federation_directory_smoke.php`, `drive/tests/federation_drop_ingress_smoke.php`, `drive/tests/federation_node_name_admin_smoke.php`, `drive/tests/federation_provider_smoke.php`, `drive/tests/federation_replica_smoke.php`, `drive/tests/federationcloud_smoke.php` |
| `drive/src/Http/BinaryResponse.php` | ninguna |
| `drive/src/Http/ByteRange.php` | ninguna |
| `drive/src/Http/Controller/AbstractJsonController.php` | ninguna |
| `drive/src/Http/Controller/ActivityCostController.php` | ninguna |
| `drive/src/Http/Controller/ArcadeCloudUpdateController.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/AudioRecordingUploadController.php` | ninguna |
| `drive/src/Http/Controller/AuthController.php` | `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/AwsCostController.php` | ninguna |
| `drive/src/Http/Controller/AwsFileController.php` | `drive/tests/folder_textract_background_task_contract.php`, `drive/tests/folder_textract_contract_smoke.php` |
| `drive/src/Http/Controller/BackgroundTaskCompatibilityController.php` | ninguna |
| `drive/src/Http/Controller/BackgroundTaskController.php` | `drive/tests/folder_textract_background_task_contract.php`, `drive/tests/media_processing_contract_smoke.php`, `drive/tests/transcribe_s3_recovery_contract_smoke.php`, `drive/tests/upload_task_center_contract.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/DatabaseBackupController.php` | `drive/tests/database_backup_contract_smoke.php` |
| `drive/src/Http/Controller/Drive3dBackgroundUploadController.php` | `drive/tests/dataword3d_contract_smoke.php` |
| `drive/src/Http/Controller/FederationAccessController.php` | ninguna |
| `drive/src/Http/Controller/FederationCatalogController.php` | ninguna |
| `drive/src/Http/Controller/FederationCollectionController.php` | `drive/tests/arcadelink_bulk_contract_regression.php`, `drive/tests/arcadelink_collection_regression.php` |
| `drive/src/Http/Controller/FederationController.php` | `drive/tests/arcadelink_collection_regression.php` |
| `drive/src/Http/Controller/FederationDirectoryController.php` | ninguna |
| `drive/src/Http/Controller/FederationDropController.php` | `drive/tests/arcadelink_collection_regression.php`, `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Http/Controller/FederationDropGoogleAuthController.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Http/Controller/FederationDropIngressController.php` | `drive/tests/federation_drop_ingress_smoke.php` |
| `drive/src/Http/Controller/FederationModerationController.php` | `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Http/Controller/FederationNodeAdminController.php` | ninguna |
| `drive/src/Http/Controller/FederationOsAdminController.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/FederationPortalController.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/FederationProviderController.php` | `drive/tests/federation_customs_contract_smoke.php`, `drive/tests/federation_replica_reconnect_contract_smoke.php` |
| `drive/src/Http/Controller/FederationPublicImportController.php` | ninguna |
| `drive/src/Http/Controller/FederationReplicaController.php` | `drive/tests/federation_delivery_history_contract_smoke.php`, `drive/tests/federation_public_download_failover_smoke.php` |
| `drive/src/Http/Controller/FederationShareDriveController.php` | ninguna |
| `drive/src/Http/Controller/FileAccessController.php` | `drive/tests/arcadelink_bulk_contract_regression.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/FileKeyRotationController.php` | ninguna |
| `drive/src/Http/Controller/FileMutationController.php` | ninguna |
| `drive/src/Http/Controller/FileSearchController.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/FileSecurityController.php` | ninguna |
| `drive/src/Http/Controller/FolderDetailCatalogController.php` | ninguna |
| `drive/src/Http/Controller/FolderDocumentController.php` | ninguna |
| `drive/src/Http/Controller/FolderMutationController.php` | ninguna |
| `drive/src/Http/Controller/FolderQueryController.php` | ninguna |
| `drive/src/Http/Controller/ImageEditorSaveController.php` | `drive/tests/image_export_policy_smoke.php` |
| `drive/src/Http/Controller/ImageEditorSourceController.php` | ninguna |
| `drive/src/Http/Controller/ImageRotationController.php` | ninguna |
| `drive/src/Http/Controller/LegacyUploadController.php` | ninguna |
| `drive/src/Http/Controller/LegalDriveController.php` | ninguna |
| `drive/src/Http/Controller/MailAdminSetupController.php` | ninguna |
| `drive/src/Http/Controller/MediaPlaylistController.php` | ninguna |
| `drive/src/Http/Controller/MediaProcessingController.php` | `drive/tests/media_processing_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/MoveJobController.php` | `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/NativeDriveController.php` | ninguna |
| `drive/src/Http/Controller/NavigationController.php` | ninguna |
| `drive/src/Http/Controller/NodeStatusController.php` | `drive/tests/local_disk_admission_test.php`, `drive/tests/node_concurrency_contract.php`, `drive/tests/node_diagnostics_contract_smoke.php`, `drive/tests/node_diagnostics_control_smoke.php`, `drive/tests/node_mysql_monitor_contract_smoke.php`, `drive/tests/node_storage_breakdown_contract.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_multiwindow_smoke.php`, `drive/tests/web_os_pending_fixes_smoke.php` |
| `drive/src/Http/Controller/OfficeDocumentController.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Http/Controller/OfficeViewerController.php` | ninguna |
| `drive/src/Http/Controller/OfficeViewerWorkerController.php` | `drive/office-viewer/worker.php` |
| `drive/src/Http/Controller/OsPreferencesController.php` | `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/PersonalAwsController.php` | `drive/tests/web_os_pending_fixes_smoke.php` |
| `drive/src/Http/Controller/PollyTaskController.php` | ninguna |
| `drive/src/Http/Controller/PublicShareController.php` | ninguna |
| `drive/src/Http/Controller/PublicSharedBrowserController.php` | ninguna |
| `drive/src/Http/Controller/PublicUploadController.php` | ninguna |
| `drive/src/Http/Controller/RecycleBinController.php` | ninguna |
| `drive/src/Http/Controller/ServerConsoleController.php` | `drive/tests/server_console_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/ServerSettingsAdminController.php` | ninguna |
| `drive/src/Http/Controller/ShareController.php` | ninguna |
| `drive/src/Http/Controller/StorageUsageController.php` | ninguna |
| `drive/src/Http/Controller/SyncController.php` | ninguna |
| `drive/src/Http/Controller/TextEditorController.php` | ninguna |
| `drive/src/Http/Controller/ThumbnailController.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Http/Controller/TranscriptionController.php` | `drive/tests/transcribe_s3_recovery_contract_smoke.php` |
| `drive/src/Http/Controller/UploadCleanupController.php` | ninguna |
| `drive/src/Http/Controller/UploadController.php` | `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/upload_task_center_contract.php` |
| `drive/src/Http/Controller/UserProfileController.php` | ninguna |
| `drive/src/Http/Controller/ZipJobController.php` | ninguna |
| `drive/src/Http/JsonResponse.php` | `drive/tests/native_zip_json_authorization.php` |
| `drive/src/Http/Request.php` | `drive/tests/mail_cloud_phase5_input.php`, `drive/tests/mail_cloud_phase5_oauth_profile.php`, `drive/tests/mail_cloud_phase5_oauth_secret.php`, `drive/tests/native_authentication_regression.php` |
| `drive/src/Http/ZipCapacityNotice.php` | `drive/tests/local_disk_admission_test.php` |
| `drive/src/Integration/LegalApiConfig.php` | `drive/tests/legal_api_config_test.php` |
| `drive/src/Integration/LegalCatalogRepository.php` | ninguna |
| `drive/src/Integration/LegalDriveService.php` | ninguna |
| `drive/src/Integration/LegalFileGrantRepository.php` | ninguna |
| `drive/src/Mail/Accounts/MailAccountRepository.php` | ninguna |
| `drive/src/Mail/Accounts/MailAccountResetRepository.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Accounts/MailArchivePreferencesRepository.php` | ninguna |
| `drive/src/Mail/Accounts/MailCredentialCipher.php` | `drive/tests/mail_cloud_phase3_cipher.php`, `drive/tests/mail_cloud_phase3_keyring.php`, `drive/tests/mail_cloud_phase8_backup.php` |
| `drive/src/Mail/Accounts/MailCredentialKeyFile.php` | ninguna |
| `drive/src/Mail/Accounts/MailCredentialKeyring.php` | `drive/tests/mail_cloud_phase3_keyring.php`, `drive/tests/mail_cloud_phase8_backup.php` |
| `drive/src/Mail/Accounts/MailCredentialRepository.php` | ninguna |
| `drive/src/Mail/Accounts/MailCredentialRotationRepository.php` | ninguna |
| `drive/src/Mail/Accounts/MailEndpointRepository.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Accounts/MailRuntimeAdmission.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Accounts/MailRuntimeImap.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Accounts/MailRuntimeSnapshotRepository.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Archive/MailArchiveJobRepository.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Archive/MailArchiveObjectRepository.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Archive/MailArchiveStore.php` | ninguna |
| `drive/src/Mail/Archive/MailBackupCipher.php` | `drive/tests/mail_cloud_phase8_backup.php` |
| `drive/src/Mail/Archive/MailBackupDirectoryRestore.php` | ninguna |
| `drive/src/Mail/Archive/MailBackupObjectReader.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Archive/MailHistoryIndex.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Archive/MailLocalRetention.php` | ninguna |
| `drive/src/Mail/Archive/MailLocalRetentionRepository.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Archive/MailScheduledArchivePreferences.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Archive/MailScheduledArchiveWorker.php` | ninguna |
| `drive/src/Mail/MailAccountRemovalController.php` | ninguna |
| `drive/src/Mail/MailArchiveLayout.php` | `drive/tests/mail_cloud_phase1_archive_layout.php` |
| `drive/src/Mail/MailArchivePreferences.php` | `drive/tests/mail_cloud_phase1_archive_preferences.php`, `drive/tests/mail_cloud_phase3_database.php` |
| `drive/src/Mail/MailDesktopLaunch.php` | `drive/tests/mail_cloud_phase5_launch.php` |
| `drive/src/Mail/MailInboxController.php` | ninguna |
| `drive/src/Mail/MailInboxRequest.php` | `drive/tests/mail_cloud_phase5_input.php` |
| `drive/src/Mail/MailLaunchPolicy.php` | `drive/tests/mail_cloud_phase1_launch_policy.php`, `drive/tests/mail_cloud_phase5_launch.php` |
| `drive/src/Mail/MailReaderUnavailable.php` | ninguna |
| `drive/src/Mail/MailRuntimeCapacity.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailAccessProbe.php` | `drive/tests/mail_cloud_phase4_probe.php` |
| `drive/src/Mail/Setup/MailCloudSchemaMigrationService.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailCustomAccountSetup.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailCustomSetupInput.php` | `drive/tests/mail_cloud_phase5_input.php` |
| `drive/src/Mail/Setup/MailDesktopConfig.php` | `drive/tests/mail_cloud_phase5_admin_setup.php`, `drive/tests/mail_cloud_phase5_launch.php` |
| `drive/src/Mail/Setup/MailImapActivation.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailInstitutionalAccountSetup.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailInstitutionalEntitlements.php` | `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/mail_cloud_phase5_admin_setup.php`, `drive/tests/mail_cloud_phase5_institutional.php` |
| `drive/src/Mail/Setup/MailOAuthAccountLock.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailOAuthClientSecretFile.php` | `drive/tests/mail_cloud_phase5_oauth_secret.php` |
| `drive/src/Mail/Setup/MailOAuthDesktopAccount.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailOAuthDesktopProfile.php` | `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/mail_cloud_phase5_oauth_profile.php` |
| `drive/src/Mail/Setup/MailOAuthExchangeCoordinator.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailOAuthHttpTransport.php` | ninguna |
| `drive/src/Mail/Setup/MailOAuthRefreshCoordinator.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailOAuthRequest.php` | `drive/tests/mail_cloud_phase5_oauth_profile.php`, `drive/tests/mail_cloud_phase5_oauth_secret.php` |
| `drive/src/Mail/Setup/MailOAuthSetupAuthorization.php` | ninguna |
| `drive/src/Mail/Setup/MailOAuthState.php` | ninguna |
| `drive/src/Mail/Setup/MailOAuthTokenClient.php` | `drive/tests/mail_cloud_phase5_oauth_secret.php` |
| `drive/src/Mail/Setup/MailOAuthTokenRepository.php` | `drive/tests/mail_cloud_phase3_database.php`, `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailPasswordSetupVerification.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailProviderCatalog.php` | `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Mail/Setup/MailSetupAvailability.php` | `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/mail_cloud_phase5_oauth_profile.php` |
| `drive/src/Mail/Setup/MailSetupHttpGuard.php` | `drive/tests/mail_cloud_phase5_input.php` |
| `drive/src/Mail/SmtpConfig.php` | `drive/tests/smtp_config_smoke.php` |
| `drive/src/Mail/SmtpEmailService.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/Mail/Submission/MailComposePreferencesRepository.php` | ninguna |
| `drive/src/Mail/Submission/MailDraftRepository.php` | ninguna |
| `drive/src/Mail/Submission/MailDriveAttachments.php` | ninguna |
| `drive/src/Mail/Submission/MailMimeComposer.php` | `drive/tests/mail_cloud_phase2_mime.php` |
| `drive/src/Mail/Submission/MailRuntimeSmtp.php` | ninguna |
| `drive/src/Mail/Submission/MailSendCoordinator.php` | ninguna |
| `drive/src/Mail/Submission/MailSmtpAdmission.php` | ninguna |
| `drive/src/Mail/Submission/MailSubmissionController.php` | ninguna |
| `drive/src/Mail/Submission/MailSubmissionRepository.php` | ninguna |
| `drive/src/Mail/Transport/ExternalMailAddressPolicy.php` | `drive/tests/mail_cloud_phase2_address_policy.php` |
| `drive/src/Mail/Transport/ExternalMailConnector.php` | `drive/tests/mail_cloud_phase2_address_policy.php` |
| `drive/src/Mail/Transport/ImapTransport.php` | `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/mail_cloud_phase5_input.php` |
| `drive/src/Mail/Transport/InstitutionalImapConnector.php` | ninguna |
| `drive/src/Mail/Transport/MailEndpoint.php` | `drive/tests/mail_cloud_phase2_address_policy.php`, `drive/tests/mail_cloud_phase2_endpoint.php`, `drive/tests/mail_cloud_phase3_database.php`, `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/mail_cloud_phase5_input.php` |
| `drive/src/Mail/Transport/MailHtmlSanitizer.php` | `drive/tests/mail_cloud_phase2_mime.php` |
| `drive/src/Mail/Transport/MailMessageReader.php` | `drive/tests/mail_cloud_phase2_mime.php` |
| `drive/src/Mail/Transport/MailSasl.php` | ninguna |
| `drive/src/Mail/Transport/MailTlsSessionGuard.php` | ninguna |
| `drive/src/Mail/Transport/MailWire.php` | ninguna |
| `drive/src/Mail/Transport/MailparseMimeDecoder.php` | `drive/tests/mail_cloud_phase2_mime.php` |
| `drive/src/Mail/Transport/MimeDecoder.php` | `drive/tests/mail_cloud_phase2_mime.php` |
| `drive/src/Mail/Transport/ReadOnlyImapSession.php` | `drive/tests/mail_cloud_phase5_input.php` |
| `drive/src/Mail/Transport/SmtpSubmissionSession.php` | ninguna |
| `drive/src/Mail/Transport/SmtpTransport.php` | ninguna |
| `drive/src/Mail/Transport/StartTlsNegotiator.php` | ninguna |
| `drive/src/Mail/Transport/WritableImapSession.php` | `drive/tests/mail_cloud_phase5_input.php` |
| `drive/src/Media/DerivedImageAssetService.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Media/ImageEditor/ImageContainerPolicy.php` | `drive/tests/image_container_policy_smoke.php`, `drive/tests/image_export_policy_smoke.php` |
| `drive/src/Media/ImageEditor/ImageExportPolicy.php` | `drive/tests/image_export_policy_smoke.php` |
| `drive/src/Media/ImageEditor/ImageFormatRegistry.php` | `drive/tests/image_container_policy_smoke.php`, `drive/tests/image_export_policy_smoke.php`, `drive/tests/image_format_registry_smoke.php`, `drive/tests/node_image_capabilities_smoke.php` |
| `drive/src/Media/ImageEditor/ImageRecoveryRepository.php` | ninguna |
| `drive/src/Media/ImageEditor/ImageReplacementCoordinator.php` | ninguna |
| `drive/src/Media/ImageEditor/ImageVersionedReplacement.php` | ninguna |
| `drive/src/Media/MediaPlaylistRepository.php` | ninguna |
| `drive/src/Media/MediaPlaylistService.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Media/MediaProcessingJobRepository.php` | `drive/tests/media_processing_contract_smoke.php` |
| `drive/src/Media/MediaProcessingService.php` | `drive/tests/compute_admission_lock_contract_smoke.php`, `drive/tests/media_processing_contract_smoke.php` |
| `drive/src/Media/MediaWorkerNodeService.php` | `drive/tests/compute_admission_lock_contract_smoke.php`, `drive/tests/media_processing_contract_smoke.php`, `drive/tests/office_gateway_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Media/MediaWorkerNodeSessionRepository.php` | `drive/tests/media_processing_contract_smoke.php` |
| `drive/src/Media/ThumbnailCacheBudget.php` | `drive/tests/thumbnail_cache_budget_test.php` |
| `drive/src/Media/ThumbnailService.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Media/VideoStudioCatalogService.php` | ninguna |
| `drive/src/Media/VideoStudioDiagnostic.php` | ninguna |
| `drive/src/Media/VideoStudioPlan.php` | `drive/tests/video_studio_ffmpeg_smoke.php` |
| `drive/src/Media/VideoStudioProjectService.php` | ninguna |
| `drive/src/Media/VideoStudioTextPlan.php` | `drive/tests/video_studio_ffmpeg_smoke.php` |
| `drive/src/Media/VideoStudioTextRenderer.php` | `drive/tests/video_studio_ffmpeg_smoke.php` |
| `drive/src/Media/VideoStudioVisualPlan.php` | `drive/tests/video_studio_ffmpeg_smoke.php` |
| `drive/src/Media/VideoStudioVisualRenderer.php` | `drive/tests/video_studio_ffmpeg_smoke.php` |
| `drive/src/Notebook/NotebookAiImproveService.php` | `drive/tests/notebook_contract_smoke.php` |
| `drive/src/Notebook/NotebookService.php` | `drive/tests/notebook_contract_smoke.php` |
| `drive/src/Office/OfficeActivityProbe.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeDocumentSessionRepository.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeDocumentStorageService.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeGatewayService.php` | `drive/tests/compute_admission_lock_contract_smoke.php`, `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeLaunchTokenRepository.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeSchemaMigrationService.php` | `drive/tests/installer_service_reconcile_contract_smoke.php`, `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeSessionLeaseRepository.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeSessionReconciler.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/Office/OfficeUserContainerIdentity.php` | `drive/tests/office_user_container_identity_smoke.php` |
| `drive/src/Office/OfficeWorkstationClient.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/src/RecycleBin/RecycleBinException.php` | ninguna |
| `drive/src/RecycleBin/RecycleBinService.php` | ninguna |
| `drive/src/RecycleBin/RecycleCatalog.php` | ninguna |
| `drive/src/RecycleBin/VersionedObjects.php` | `drive/tests/recycle_bin_sdk_contract.php` |
| `drive/src/Security/AuthenticationRepository.php` | `drive/tests/fastdrive_control_contract_smoke.php` |
| `drive/src/Security/AuthenticationService.php` | `drive/tests/native_authentication_regression.php` |
| `drive/src/Security/Drive3dPreferenceSanitizer.php` | `drive/tests/dataword3d_contract_smoke.php`, `drive/tests/drive3d_surface_picture_test.php` |
| `drive/src/Security/FileSecurityRepository.php` | ninguna |
| `drive/src/Security/FileSecurityService.php` | ninguna |
| `drive/src/Security/OsPreferenceNodeResolver.php` | `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_theme_contract_smoke.php` |
| `drive/src/Security/PasswordChangeService.php` | ninguna |
| `drive/src/Security/PasswordCredentialVerifier.php` | `drive/tests/native_authentication_regression.php`, `drive/tests/password_credential_verifier_smoke.php` |
| `drive/src/Security/PersonalToolAccessService.php` | ninguna |
| `drive/src/Security/SuperAdminReauthenticationService.php` | ninguna |
| `drive/src/Security/UserDirectoryRepository.php` | ninguna |
| `drive/src/Security/UserOsPreferencesRepository.php` | `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_theme_contract_smoke.php` |
| `drive/src/Security/UserOsPreferencesSchemaService.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Security/UserProfileRepository.php` | ninguna |
| `drive/src/Security/UserProfileService.php` | ninguna |
| `drive/src/Security/UserProfileValidator.php` | `drive/tests/user_profile_validator_smoke.php` |
| `drive/src/Setup/CanonicalDatabaseSchemaService.php` | `drive/setup/api.php`, `drive/tests/fresh_install_contract_smoke.php` |
| `drive/src/Setup/SetupApiController.php` | `drive/setup/api.php` |
| `drive/src/Setup/SetupConfigurationService.php` | `drive/setup/api.php`, `drive/tests/fresh_install_contract_smoke.php` |
| `drive/src/Setup/SuperAdminBootstrapService.php` | `drive/setup/api.php`, `drive/tests/setup_finalize_contract_smoke.php` |
| `drive/src/Sharing/ShareAccessService.php` | ninguna |
| `drive/src/Sharing/ShareException.php` | `drive/tests/legal_timed_token_store_test.php`, `drive/tests/public_upload_invitation_regression.php` |
| `drive/src/Sharing/ShareFileRepository.php` | ninguna |
| `drive/src/Sharing/ShareLinkService.php` | ninguna |
| `drive/src/Sharing/ShareObjectStorage.php` | ninguna |
| `drive/src/Sharing/ShareTokenStore.php` | `drive/tests/legal_timed_token_store_test.php`, `drive/tests/public_upload_invitation_regression.php` |
| `drive/src/Storage/FileRecordRepository.php` | `drive/tests/web_os_clipboard_contract_smoke.php` |
| `drive/src/Storage/FolderMutationRepository.php` | `drive/tests/web_os_clipboard_contract_smoke.php` |
| `drive/src/Storage/FolderRepository.php` | `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_multiwindow_smoke.php` |
| `drive/src/Storage/MoveJobStore.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Storage/S3ObjectCopyService.php` | `drive/tests/recycle_bin_sdk_contract.php`, `drive/tests/storage_object_name_codec_regression.php` |
| `drive/src/Storage/StorageObjectNameCodec.php` | `drive/tests/chunked_upload_cleanup_regression.php`, `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/public_upload_invitation_regression.php`, `drive/tests/recycle_bin_sdk_contract.php`, `drive/tests/storage_object_name_codec_regression.php`, `drive/tests/zip_extraction_publication_plan_smoke.php` |
| `drive/src/Storage/StorageUsageService.php` | ninguna |
| `drive/src/Storage/UserStoragePath.php` | `drive/tests/chunked_upload_cleanup_regression.php`, `drive/tests/mail_cloud_phase1_archive_layout.php`, `drive/tests/native_drive_policy_regression.php` |
| `drive/src/Storage/UserStorageProvisioner.php` | ninguna |
| `drive/src/Sync/NodeSyncService.php` | ninguna |
| `drive/src/Sync/S3SyncService.php` | ninguna |
| `drive/src/Sync/SyncJobStore.php` | `drive/tests/web_os_contract_smoke.php` |
| `drive/src/Sync/SyncRepository.php` | `drive/tests/scoped_sync_repository_regression.php`, `drive/tests/sync_repository_regression.php` |
| `drive/src/Sync/SyncSchemaMigrator.php` | `drive/tests/sync_schema_migrator_regression.php` |
| `drive/src/System/ComputeNodeAdmissionLock.php` | `drive/tests/compute_admission_lock_contract_smoke.php` |
| `drive/src/System/Ec2InstanceIdentityService.php` | `drive/tests/fastdrive_control_contract_smoke.php`, `drive/tests/media_processing_contract_smoke.php` |
| `drive/src/System/LocalContainerCapabilityService.php` | `drive/tests/local_container_capabilities_regression.php` |
| `drive/src/System/LocalDiskAdmission.php` | `drive/tests/local_disk_admission_test.php` |
| `drive/src/System/NodeCapabilityService.php` | `drive/tests/node_diagnostics_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/System/NodeConcurrencyService.php` | `drive/tests/node_concurrency_contract.php` |
| `drive/src/System/NodeDomainInventory.php` | `drive/tests/node_concurrency_contract.php` |
| `drive/src/System/NodeImageCapabilityService.php` | `drive/tests/node_image_capabilities_smoke.php` |
| `drive/src/System/NodeOperationCounts.php` | `drive/tests/node_concurrency_contract.php` |
| `drive/src/System/NodeOperationalPressure.php` | `drive/tests/node_concurrency_contract.php` |
| `drive/src/System/NodePresenceStore.php` | `drive/tests/node_concurrency_contract.php` |
| `drive/src/System/NodePressureHistory.php` | `drive/tests/node_concurrency_contract.php` |
| `drive/src/System/NodeRuntimeStatusService.php` | `drive/tests/local_disk_admission_test.php`, `drive/tests/node_diagnostics_contract_smoke.php`, `drive/tests/node_diagnostics_control_smoke.php`, `drive/tests/node_mysql_monitor_contract_smoke.php`, `drive/tests/node_storage_breakdown_contract.php` |
| `drive/src/System/NodeServiceCatalog.php` | `drive/tests/node_diagnostics_control_smoke.php` |
| `drive/src/System/NodeStorageBreakdownService.php` | `drive/tests/node_storage_breakdown_contract.php` |
| `drive/src/System/ZipWorkDirectory.php` | `drive/tests/zip_work_directory_test.php` |
| `drive/src/Upload/AdminMultipartUploadService.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/upload_task_center_contract.php` |
| `drive/src/Upload/ChunkedUploadCleanupService.php` | `drive/tests/chunked_upload_cleanup_regression.php` |
| `drive/src/Upload/PublicDropzoneUploadService.php` | `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/Upload/PublicMultipartUploadService.php` | ninguna |
| `drive/src/Upload/PublicSharedBrowserRepository.php` | ninguna |
| `drive/src/Upload/PublicSharedBrowserService.php` | ninguna |
| `drive/src/Upload/PublicUploadInvitation.php` | `drive/tests/public_upload_invitation_regression.php` |
| `drive/src/Upload/SingleUploadService.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/mail_cloud_phase4_database.php` |
| `drive/src/Upload/UploadCatalogRepository.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/mail_cloud_phase4_database.php`, `drive/tests/upload_catalog_registration_regression.php` |
| `drive/src/Upload/UploadCleanupService.php` | `drive/tests/chunked_upload_cleanup_regression.php` |
| `drive/src/Upload/UploadTaskReconciler.php` | ninguna |
| `drive/src/Upload/UploadTaskStore.php` | `drive/tests/upload_task_center_contract.php`, `drive/tests/upload_task_reconcile_contract.php`, `drive/tests/upload_task_terminal_regression.php` |
| `drive/src/View/ActivityCostPageRenderer.php` | ninguna |
| `drive/src/View/Drive3dActionContextView.php` | `drive/tests/drive3d_native_action_context_test.php` |
| `drive/src/View/Ec2PanelHelper.php` | `drive/tests/system_panel_fixture.php` |
| `drive/src/View/ExtractedTextReader.php` | `drive/tests/shared_transcript_reader.php` |
| `drive/src/View/FederationDropPageRenderer.php` | `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/View/FederationModerationPageRenderer.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/system_panel_fixture.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/View/FederationOsAdminRenderer.php` | `drive/tests/system_panel_fixture.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/View/FederationPageRenderer.php` | `drive/tests/arcadelink_collection_regression.php`, `drive/tests/federation_drop_contract_smoke.php` |
| `drive/src/View/FederationPortalRenderer.php` | `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php` |
| `drive/src/View/FederationReportPageRenderer.php` | `drive/tests/federation_moderation_contract_smoke.php` |
| `drive/src/View/FileIconResolver.php` | ninguna |
| `drive/src/View/FileViewHelper.php` | `drive/tests/federation_public_download_failover_smoke.php`, `drive/tests/large_folder_regression.php`, `drive/tests/native_drive_policy_regression.php` |
| `drive/src/View/FolderTreeRenderer.php` | ninguna |
| `drive/src/View/PersonalAwsPageRenderer.php` | ninguna |
| `drive/src/View/PublicSharedPageRenderer.php` | ninguna |
| `drive/src/View/SharePageRenderer.php` | `drive/tests/shared_transcript_reader.php` |
| `drive/src/View/SyncStatusRenderer.php` | ninguna |
| `drive/src/View/TranscriptReader.php` | `drive/tests/shared_transcript_reader.php` |
| `drive/src/View/UserIdentityPresenter.php` | `drive/tests/user_identity_presenter_smoke.php` |
| `drive/src/View/UserProfileModalRenderer.php` | ninguna |
| `drive/storage_usage.php` | `drive/js/storage-usage.js` |
| `drive/subir_archivo.php` | ninguna |
| `drive/subir_publico.php` | ninguna |
| `drive/sync_s3_to_db.php` | `drive/js/sincronizar.js`, `drive/tests/classic_mutation_csrf_functional.js` |
| `drive/sync_status.php` | `drive/js/sincronizar.js` |
| `drive/tests/accounting_profile_smoke.php` | ninguna |
| `drive/tests/activity_costs_smoke.php` | ninguna |
| `drive/tests/activity_retention_regression.php` | ninguna |
| `drive/tests/arcadelink_bulk_contract_regression.php` | ninguna |
| `drive/tests/arcadelink_collection_regression.php` | ninguna |
| `drive/tests/archive_format_smoke.php` | ninguna |
| `drive/tests/aws_cost_attribution_safety_smoke.php` | ninguna |
| `drive/tests/book_ai_layout.php` | ninguna |
| `drive/tests/catalog_folder_paths_regression.php` | ninguna |
| `drive/tests/chunked_upload_cleanup_regression.php` | ninguna |
| `drive/tests/compute_admission_lock_contract_smoke.php` | ninguna |
| `drive/tests/cost_cache_budget_test.php` | ninguna |
| `drive/tests/database_backup_contract_smoke.php` | ninguna |
| `drive/tests/database_backup_encoding_regression.php` | ninguna |
| `drive/tests/database_dump_full_integration.php` | ninguna |
| `drive/tests/database_schema_contract_smoke.php` | ninguna |
| `drive/tests/dataword3d_contract_smoke.php` | ninguna |
| `drive/tests/drive3d_background_folder_test.php` | ninguna |
| `drive/tests/drive3d_native_action_context_test.php` | ninguna |
| `drive/tests/drive3d_surface_picture_test.php` | ninguna |
| `drive/tests/fastdrive_control_contract_smoke.php` | ninguna |
| `drive/tests/federation_access_message_smoke.php` | ninguna |
| `drive/tests/federation_catalog_event_smoke.php` | ninguna |
| `drive/tests/federation_customs_contract_smoke.php` | ninguna |
| `drive/tests/federation_delivery_history_contract_smoke.php` | ninguna |
| `drive/tests/federation_directory_smoke.php` | ninguna |
| `drive/tests/federation_download_audit_contract_smoke.php` | ninguna |
| `drive/tests/federation_drop_contract_smoke.php` | ninguna |
| `drive/tests/federation_drop_google_oidc_smoke.php` | ninguna |
| `drive/tests/federation_drop_ingress_smoke.php` | ninguna |
| `drive/tests/federation_drop_stripe_smoke.php` | ninguna |
| `drive/tests/federation_endpoint_resolver_smoke.php` | ninguna |
| `drive/tests/federation_https_contract_smoke.php` | ninguna |
| `drive/tests/federation_moderation_contract_smoke.php` | ninguna |
| `drive/tests/federation_node_name_admin_smoke.php` | ninguna |
| `drive/tests/federation_provider_smoke.php` | ninguna |
| `drive/tests/federation_public_download_failover_smoke.php` | ninguna |
| `drive/tests/federation_replica_reconnect_contract_smoke.php` | ninguna |
| `drive/tests/federation_replica_smoke.php` | ninguna |
| `drive/tests/federation_sequence_allocator_contract.php` | ninguna |
| `drive/tests/federationcloud_smoke.php` | ninguna |
| `drive/tests/file_copy_regression.php` | ninguna |
| `drive/tests/file_mutation_csrf_regression.php` | ninguna |
| `drive/tests/fixtures/legal_api_router.php` | ninguna |
| `drive/tests/folder_deletion_regression.php` | ninguna |
| `drive/tests/folder_document_sanitizer.php` | ninguna |
| `drive/tests/folder_textract_background_task_contract.php` | ninguna |
| `drive/tests/folder_textract_contract_smoke.php` | ninguna |
| `drive/tests/fresh_install_contract_smoke.php` | ninguna |
| `drive/tests/idle_stop_office_regression.php` | ninguna |
| `drive/tests/image_container_policy_smoke.php` | ninguna |
| `drive/tests/image_export_policy_smoke.php` | ninguna |
| `drive/tests/image_format_registry_smoke.php` | ninguna |
| `drive/tests/image_versioned_replacement_smoke.php` | ninguna |
| `drive/tests/index_federation_drop_smoke.php` | ninguna |
| `drive/tests/installer_service_reconcile_contract_smoke.php` | ninguna |
| `drive/tests/large_folder_regression.php` | ninguna |
| `drive/tests/legal_api_config_test.php` | ninguna |
| `drive/tests/legal_timed_token_store_test.php` | ninguna |
| `drive/tests/local_container_capabilities_regression.php` | ninguna |
| `drive/tests/local_disk_admission_test.php` | ninguna |
| `drive/tests/login_lockout_regression.php` | ninguna |
| `drive/tests/mail_cloud_phase1_archive_layout.php` | ninguna |
| `drive/tests/mail_cloud_phase1_archive_preferences.php` | ninguna |
| `drive/tests/mail_cloud_phase1_launch_policy.php` | ninguna |
| `drive/tests/mail_cloud_phase2_address_policy.php` | ninguna |
| `drive/tests/mail_cloud_phase2_al2023.php` | ninguna |
| `drive/tests/mail_cloud_phase2_endpoint.php` | ninguna |
| `drive/tests/mail_cloud_phase2_mime.php` | ninguna |
| `drive/tests/mail_cloud_phase2_protocol.php` | ninguna |
| `drive/tests/mail_cloud_phase2_sasl.php` | ninguna |
| `drive/tests/mail_cloud_phase2_submission.php` | ninguna |
| `drive/tests/mail_cloud_phase2_tls.php` | ninguna |
| `drive/tests/mail_cloud_phase3_cipher.php` | ninguna |
| `drive/tests/mail_cloud_phase3_database.php` | ninguna |
| `drive/tests/mail_cloud_phase3_keyfile.php` | ninguna |
| `drive/tests/mail_cloud_phase3_keyring.php` | ninguna |
| `drive/tests/mail_cloud_phase4_database.php` | ninguna |
| `drive/tests/mail_cloud_phase4_oauth.php` | ninguna |
| `drive/tests/mail_cloud_phase4_probe.php` | ninguna |
| `drive/tests/mail_cloud_phase4_profiles.php` | ninguna |
| `drive/tests/mail_cloud_phase4_tokens.php` | ninguna |
| `drive/tests/mail_cloud_phase5_admin_setup.php` | ninguna |
| `drive/tests/mail_cloud_phase5_input.php` | ninguna |
| `drive/tests/mail_cloud_phase5_institutional.php` | ninguna |
| `drive/tests/mail_cloud_phase5_launch.php` | ninguna |
| `drive/tests/mail_cloud_phase5_oauth_profile.php` | ninguna |
| `drive/tests/mail_cloud_phase5_oauth_secret.php` | ninguna |
| `drive/tests/mail_cloud_phase8_backup.php` | ninguna |
| `drive/tests/mail_cloud_phase8_directory_restore.php` | ninguna |
| `drive/tests/media_processing_contract_smoke.php` | ninguna |
| `drive/tests/media_worker_behavior_regression.php` | ninguna |
| `drive/tests/mobile_capture_contract_smoke.php` | ninguna |
| `drive/tests/native_api_authorization_regression.php` | ninguna |
| `drive/tests/native_authentication_regression.php` | ninguna |
| `drive/tests/native_drive_policy_regression.php` | ninguna |
| `drive/tests/native_session_revocation_regression.php` | ninguna |
| `drive/tests/native_zip_json_authorization.php` | ninguna |
| `drive/tests/node_concurrency_contract.php` | ninguna |
| `drive/tests/node_diagnostics_contract_smoke.php` | ninguna |
| `drive/tests/node_diagnostics_control_smoke.php` | ninguna |
| `drive/tests/node_image_capabilities_smoke.php` | ninguna |
| `drive/tests/node_mysql_monitor_contract_smoke.php` | ninguna |
| `drive/tests/node_storage_breakdown_contract.php` | ninguna |
| `drive/tests/notebook_contract_smoke.php` | ninguna |
| `drive/tests/office_conditional_save_regression.php` | ninguna |
| `drive/tests/office_dedicated_launcher_smoke.php` | ninguna |
| `drive/tests/office_gateway_audio_persistence_smoke.php` | ninguna |
| `drive/tests/office_gateway_audio_ui_smoke.php` | ninguna |
| `drive/tests/office_gateway_contract_smoke.php` | ninguna |
| `drive/tests/office_kde_chrome_launch_smoke.php` | ninguna |
| `drive/tests/office_kde_pam_clock_smoke.php` | ninguna |
| `drive/tests/office_novnc_cold_start_smoke.php` | ninguna |
| `drive/tests/office_pipewire_startup_smoke.php` | ninguna |
| `drive/tests/office_user_container_identity_smoke.php` | ninguna |
| `drive/tests/password_credential_verifier_smoke.php` | ninguna |
| `drive/tests/production_preflight_contract_smoke.php` | ninguna |
| `drive/tests/public_upload_invitation_regression.php` | ninguna |
| `drive/tests/public_upload_rollback_regression.php` | ninguna |
| `drive/tests/recycle_bin_integration.php` | ninguna |
| `drive/tests/recycle_bin_sdk_contract.php` | ninguna |
| `drive/tests/scoped_sync_repository_regression.php` | ninguna |
| `drive/tests/security_hardening_smoke.php` | ninguna |
| `drive/tests/server_admin_config_smoke.php` | ninguna |
| `drive/tests/server_console_contract_smoke.php` | ninguna |
| `drive/tests/setup_bootstrap_smoke.php` | ninguna |
| `drive/tests/setup_entry_guard_smoke.php` | ninguna |
| `drive/tests/setup_finalize_contract_smoke.php` | ninguna |
| `drive/tests/shared_transcript_reader.php` | ninguna |
| `drive/tests/smtp_config_smoke.php` | ninguna |
| `drive/tests/storage_object_name_codec_regression.php` | ninguna |
| `drive/tests/sync_repository_regression.php` | ninguna |
| `drive/tests/sync_schema_migrator_regression.php` | ninguna |
| `drive/tests/system_panel_fixture.php` | ninguna |
| `drive/tests/text_editor_range_regression.php` | ninguna |
| `drive/tests/text_editor_stream_memory.php` | ninguna |
| `drive/tests/thumbnail_cache_budget_test.php` | ninguna |
| `drive/tests/transcribe_s3_recovery_contract_smoke.php` | ninguna |
| `drive/tests/upload_catalog_registration_regression.php` | ninguna |
| `drive/tests/upload_task_center_contract.php` | ninguna |
| `drive/tests/upload_task_reconcile_contract.php` | ninguna |
| `drive/tests/upload_task_terminal_regression.php` | ninguna |
| `drive/tests/user_aws_accounting_smoke.php` | ninguna |
| `drive/tests/user_identity_presenter_smoke.php` | ninguna |
| `drive/tests/user_profile_validator_smoke.php` | ninguna |
| `drive/tests/video_studio_ffmpeg_smoke.php` | ninguna |
| `drive/tests/web_os_clipboard_contract_smoke.php` | ninguna |
| `drive/tests/web_os_contract_smoke.php` | ninguna |
| `drive/tests/web_os_desktop_shell_smoke.php` | ninguna |
| `drive/tests/web_os_file_applications_smoke.php` | ninguna |
| `drive/tests/web_os_interactions_theme_smoke.php` | ninguna |
| `drive/tests/web_os_multiwindow_smoke.php` | ninguna |
| `drive/tests/web_os_pending_fixes_smoke.php` | ninguna |
| `drive/tests/web_os_remote_applications_smoke.php` | ninguna |
| `drive/tests/web_os_theme_contract_smoke.php` | ninguna |
| `drive/tests/workstation_pdf_archive_contract_smoke.php` | ninguna |
| `drive/tests/workstation_phase1_contract_smoke.php` | ninguna |
| `drive/tests/zip_compression_receipt_smoke.php` | ninguna |
| `drive/tests/zip_extraction_publication_plan_smoke.php` | ninguna |
| `drive/tests/zip_job_store_integration.php` | ninguna |
| `drive/tests/zip_lambda_integration_contract_smoke.php` | ninguna |
| `drive/tests/zip_large_archive_contract_smoke.php` | ninguna |
| `drive/tests/zip_maintenance_smoke.php` | ninguna |
| `drive/tests/zip_task_presenter_smoke.php` | ninguna |
| `drive/tests/zip_work_directory_test.php` | ninguna |
| `drive/text-editor/api.php` | `drive/src/View/FederationModerationPageRenderer.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/fresh_install_contract_smoke.php`, `drive/tests/notebook_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-drop.js`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js`, `drive/js/notebook.js`, `drive/js/recycle-bin.js`, `drive/js/setup.js`, `drive/office-viewer/js/viewer.js`, `drive/text-editor/js/api.js`, `drive/text-editor/js/editor.js`, `drive/zipmanager/zipmanager.js` |
| `drive/three-lab/drive3d-lab.php` | ninguna |
| `drive/token_audio.php` | `drive/src/Sharing/ShareLinkService.php`, `drive/tests/fixtures/legal_api_router.php`, `drive/js/media-processing.js` |
| `drive/token_texto.php` | `drive/src/Sharing/ShareLinkService.php`, `drive/tests/federation_access_message_smoke.php`, `drive/tests/fixtures/legal_api_router.php` |
| `drive/token_video.php` | `drive/src/Sharing/ShareLinkService.php`, `drive/tests/fixtures/legal_api_router.php`, `drive/js/audiovideo.js`, `drive/js/media-processing.js`, `drive/video-studio/js/studio.js` |
| `drive/traducir_archivo.php` | `drive/js/polly.js` |
| `drive/transcribir_estado.php` | `drive/js/polly.js`, `drive/js/transcribe-background.js` |
| `drive/transcribir_iniciar.php` | `drive/js/polly.js`, `drive/js/transcribe-background.js` |
| `drive/unlock_file.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/archivos.js`, `drive/js/file-security.js` |
| `drive/up-clean.php` | ninguna |
| `drive/update.php` | `drive/js/arcadecloud-updater.js` |
| `drive/upload/ModerationUploadGuard.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/upload/drivers/Chunked15MBUploader.php`, `drive/upload/drivers/DropboxUploader.php`, `drive/upload/drivers/LocalPresignedPutUploader.php`, `drive/upload/drivers/RemoteUrlUploader.php` |
| `drive/upload/UploadFactory.php` | `drive/src/Core/DriveApplication.php` |
| `drive/upload/core/UploadResponse.php` | ninguna |
| `drive/upload/core/UploaderInterface.php` | `drive/tests/security_hardening_smoke.php`, `drive/upload/UploadFactory.php`, `drive/upload/drivers/Chunked15MBUploader.php`, `drive/upload/drivers/DropboxUploader.php`, `drive/upload/drivers/LocalPresignedPutUploader.php`, `drive/upload/drivers/RemoteUrlUploader.php` |
| `drive/upload/drivers/Chunked15MBUploader.php` | `drive/tests/chunked_upload_cleanup_regression.php`, `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/web_os_clipboard_contract_smoke.php`, `drive/upload/UploadFactory.php` |
| `drive/upload/drivers/DropboxUploader.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/upload/UploadFactory.php` |
| `drive/upload/drivers/LocalPresignedPutUploader.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/upload/UploadFactory.php` |
| `drive/upload/drivers/RemoteUrlUploader.php` | `drive/tests/federation_moderation_contract_smoke.php`, `drive/tests/security_hardening_smoke.php`, `drive/upload/UploadFactory.php` |
| `drive/upload/repositories/FileS3Repository.php` | `drive/tests/security_hardening_smoke.php`, `drive/upload/drivers/Chunked15MBUploader.php`, `drive/upload/drivers/DropboxUploader.php`, `drive/upload/drivers/LocalPresignedPutUploader.php`, `drive/upload/drivers/RemoteUrlUploader.php` |
| `drive/upload/storage/UploadStateStore.php` | `drive/src/Upload/ChunkedUploadCleanupService.php`, `drive/src/Upload/UploadCleanupService.php`, `drive/upload/UploadFactory.php`, `drive/upload/drivers/Chunked15MBUploader.php` |
| `drive/upload_audio_recording.php` | ninguna |
| `drive/upload_publico.php` | `drive/src/View/PublicSharedPageRenderer.php` |
| `drive/validar_php.php` | `drive/editor-legacy.php`, `drive/text-editor/js/editor.js` |
| `drive/ver.php` | `drive/bin/federation_https_reconcile.php`, `drive/tests/federation_endpoint_resolver_smoke.php`, `drive/tests/federation_public_download_failover_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/tests/web_os_theme_contract_smoke.php` |
| `drive/ver_pdf.php` | `drive/tests/web_os_contract_smoke.php`, `drive/js/file-applications.js`, `drive/js/so.js`, `drive/js/ver-pdf.js` |
| `drive/video-studio/catalog.php` | `drive/video-studio/js/studio.js`, `drive/video-studio/js/visual-editor.js` |
| `drive/video-studio/projects.php` | `drive/video-studio/js/studio.js` |
| `drive/workstation-control.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/workstation-document.php` | `drive/tests/office_gateway_contract_smoke.php` |
| `drive/zip_explorer.php` | `drive/src/Application/ZipLambdaExplorerService.php`, `drive/js/so.js`, `drive/zipmanager/zipmanager.js` |
| `drive/zipmanager/api.php` | `drive/src/View/FederationModerationPageRenderer.php`, `drive/src/View/FederationReportPageRenderer.php`, `drive/tests/federation_drop_contract_smoke.php`, `drive/tests/fresh_install_contract_smoke.php`, `drive/tests/notebook_contract_smoke.php`, `drive/tests/web_os_contract_smoke.php`, `drive/js/federation-drop.js`, `drive/js/federation-footer.js`, `drive/js/federation-os-admin.js`, `drive/js/notebook.js`, `drive/js/recycle-bin.js`, `drive/js/setup.js`, `drive/office-viewer/js/viewer.js`, `drive/text-editor/js/api.js`, `drive/text-editor/js/editor.js`, `drive/zipmanager/zipmanager.js` |
| `drive/zipmanager/jobs.php` | `drive/zipmanager/zipmanager.js` |
