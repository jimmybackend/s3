<?php
declare(strict_types=1);

$repo = dirname(__DIR__, 2);
$appBootstrap = (string)file_get_contents($repo . '/drive/app_bootstrap.php');

function installerContract(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    fwrite(STDOUT, "OK: {$message}\n");
}

$installer = (string)file_get_contents($repo . '/drive/bin/install_arcadecloud.sh');
$serverPrep = (string)file_get_contents($repo . '/drive/bin/install_arcadecloud_server.sh');
$reconciler = (string)file_get_contents($repo . '/drive/bin/reconcile_arcadecloud_services.sh');
$uninstaller = (string)file_get_contents($repo . '/drive/bin/uninstall_arcadecloud.sh');
$updater = (string)file_get_contents($repo . '/drive/bin/arcadecloud-drive-updater.php');
$updaterInstaller = (string)file_get_contents($repo . '/drive/bin/install_arcadecloud_updater.sh');
$updaterService = (string)file_get_contents($repo . '/drive/src/Admin/ArcadeCloudUpdaterService.php');
$schemaMigrator = (string)file_get_contents($repo . '/drive/src/Federation/FederationSchemaMigrationService.php');
$officeSchemaMigrator = (string)file_get_contents($repo . '/drive/src/Office/OfficeSchemaMigrationService.php');
$catalogMigrator = (string)file_get_contents($repo . '/drive/bin/federation_catalog_migrate.php');
$updaterJs = (string)file_get_contents($repo . '/drive/js/arcadecloud-updater.js');
$mediaInstaller = (string)file_get_contents($repo . '/drive/bin/install_media_processing_worker.sh');
$workstationInstaller = (string)file_get_contents($repo . '/drive/bin/install_workstation_node.sh');
$officeGatewayInstaller = (string)file_get_contents($repo . '/drive/bin/install_office_gateway.sh');
$officeInternalInstaller = (string)file_get_contents($repo . '/drive/bin/install_workstation_internal_gateway.sh');
$bootstrap = (string)file_get_contents($repo . '/drive/bin/media_worker_node_bootstrap.sh');
$managed = (string)file_get_contents($repo . '/drive/src/Admin/ManagedRuntimeEnvironment.php');
$helper = (string)file_get_contents($repo . '/drive/bin/arcadecloud-drive-admin-helper.php');

installerContract(str_contains($installer, '--reconcile'), 'instalador ofrece reconciliación idempotente');
installerContract(str_contains($installer, '--node-role='), 'instalador distingue rol web/media-worker/combined');
installerContract(str_contains($installer, '--media-worker-instance-id='), 'instalador puede guardar la EC2 multimedia controlada');
installerContract(str_contains($installer, 'MEDIA_WORKER_IDLE_GRACE_SECONDS >= 1200'), 'instalador exige al menos veinte minutos de inactividad');
installerContract(str_contains($managed, "'min_range' => 1200"), 'runtime administrado conserva mínimo de veinte minutos');
installerContract(str_contains($installer, 'persist_node_settings'), 'instalador persiste rol y configuración de media');
installerContract(str_contains($installer, 'reconcile_services'), 'finalización invoca reconciliación de servicios');
installerContract(
    str_contains($installer, '--node-role="' . '$' . '{NODE_ROLE:-web}"'),
    'rol llega al preparador del sistema'
);
installerContract(str_contains($serverPrep, 'install_media_dependencies'), 'dependencias multimedia están encapsuladas por rol');
installerContract(str_contains($serverPrep, 'spal-release'), 'media-worker prepara SPAL');
installerContract(str_contains($serverPrep, 'ffmpeg-free'), 'media-worker instala FFmpeg desde AL2023 SPAL');
installerContract(str_contains($serverPrep, 'lame-libs'), 'media-worker instala librerías LAME');

$installerPoolPos = strpos($installer, 'pool_user_from_conf /etc/php-fpm-drive.d/arcadecloud-drive.conf');
$installerPsPos = strpos($installer, 'ps -eo user=,comm=');
installerContract(
    $installerPoolPos !== false && $installerPsPos !== false && $installerPoolPos < $installerPsPos,
    'detección prioriza el pool php-fpm-drive antes de procesos genéricos'
);

$reconcilerPoolPos = strpos($reconciler, 'pool_user_from_conf /etc/php-fpm-drive.d/arcadecloud-drive.conf');
$reconcilerPsPos = strpos($reconciler, 'ps -eo user=,comm=');
installerContract(
    $reconcilerPoolPos !== false && $reconcilerPsPos !== false && $reconcilerPoolPos < $reconcilerPsPos,
    'reconciliador prioriza el pool php-fpm-drive'
);

installerContract(str_contains($installer, 'systemctl show -p MainPID --value php-fpm-drive.service'), 'instalador puede localizar config desde el master php-fpm-drive');
installerContract(str_contains($installer, '/proc/$pid/cmdline'), 'instalador inspecciona argumentos reales del master');
installerContract(str_contains($reconciler, 'systemctl show -p MainPID --value php-fpm-drive.service'), 'reconciliador soporta instalaciones legacy sin pool en ruta nueva');
installerContract(str_contains($reconciler, 'expanded_pool_user'), 'reconciliador expande la configuración efectiva de PHP-FPM');
installerContract(str_contains($installer, 'target_listen="${2:-127.0.0.1:9075}"'), 'instalador selecciona el pool que escucha en 9075');
installerContract(str_contains($reconciler, 'target_listen="${2:-127.0.0.1:9075}"'), 'reconciliador selecciona el pool que escucha en 9075');

installerContract(str_contains($reconciler, 'ROLE="web"'), 'rol seguro por defecto es web');
installerContract(str_contains($reconciler, 'install_media_processing_worker.sh'), 'rol multimedia instala worker');
installerContract(str_contains($reconciler, 'install_transcribe_reconcile_timer.sh'), 'rol web instala reconciliación Transcribe');
installerContract(str_contains($reconciler, 'install_polly_reconcile_timer.sh'), 'rol web instala reconciliación Polly');
installerContract(str_contains($reconciler, 'systemctl restart php-fpm-drive.service'), 'reconciliación reinicia PHP-FPM administrado');
installerContract(
    str_contains($reconciler, 'install_office_gateway.sh')
    && str_contains($reconciler, 'OFFICE_CERT_DIR')
    && str_contains($reconciler, '--upstream="$OFFICE_UPSTREAM"'),
    'updater reconcilia gateway Office público cuando existe su certificado'
);
installerContract(
    str_contains($reconciler, 'install_workstation_node.sh')
    && str_contains($reconciler, '--reconcile')
    && str_contains($reconciler, 'install_workstation_internal_gateway.sh'),
    'updater reconcilia Workstation e internal gateway cuando Office ya estaba instalado'
);
installerContract(
    str_contains($workstationInstaller, 'RECONCILE_ONLY=1')
    && str_contains($workstationInstaller, 'WAS_ACTIVE')
    && str_contains($workstationInstaller, 'no se reinicia durante la actualización')
    && str_contains($workstationInstaller, 'permanece apagada hasta que Office la solicite'),
    'reconciliación Workstation no enciende ni reinicia el escritorio durante updater'
);
installerContract(
    str_contains($officeGatewayInstaller, 'Managed by ArcadeCloud Office gateway installer')
    && str_contains($officeInternalInstaller, 'Managed by ArcadeCloud Workstation internal gateway installer'),
    'Nginx Office queda administrado por instaladores idempotentes'
);

installerContract(str_contains($updater, 'reconcileServices'), 'updater web reconcilia servicios tras fast-forward');
installerContract(str_contains($updater, "'helper_in_sync' => \$helperInSync"), 'check diagnostica si helper instalado y fuente difieren');
installerContract(str_contains($updaterInstaller, 'stat -c \'%U\' "$REPO_ROOT/.git"'), 'instalador obtiene repo_user del checkout Git');
installerContract(str_contains($updaterInstaller, 'cmp -s "$SOURCE" "$TARGET"'), 'instalador verifica la copia privilegiada');
installerContract(str_contains($updater, "'--defer-php-restart'"), 'updater web solicita reinicio diferido de PHP-FPM');
installerContract(str_contains($reconciler, 'arcadecloud-drive-updater'), 'reconciliador detecta updater anterior durante la primera actualización del arreglo');
installerContract(str_contains($reconciler, 'federation_catalog_migrate.php'), 'reconciliador actualiza esquema FederationCloud después de git update');
installerContract(
    str_contains($reconciler, 'run_schema_migrator "$DRIVE_ROOT/bin/mail_cloud_migrate.php"')
    && str_contains($reconciler, 'Esquema Mail Cloud: reconciliación desde PHP-FPM'),
    'instalador conserva la migración CLI y el updater deriva Mail Cloud al runtime web'
);
installerContract(str_contains($reconciler, 'inherit_drive_fpm_environment'), 'migración hereda el entorno efectivo de php-fpm-drive');
installerContract(str_contains($reconciler, 'import_drive_fpm_pool_environment'), 'migración importa directivas env[...] del pool php-fpm-drive');
installerContract(str_contains($reconciler, 'php-fpm -tt -y "$conf"'), 'migración inspecciona la configuración efectiva del pool');
installerContract(str_contains($reconciler, 'DB_HOST DB_USER DB_PASSWORD DB_NAME'), 'migración verifica las cuatro variables DB obligatorias antes de ejecutar PHP');
installerContract(str_contains($reconciler, 'Fuentes DB para migración:'), 'updater informa sólo el origen de las variables DB');
installerContract(str_contains($reconciler, 'php-fpm-pool'), 'diagnóstico distingue variables definidas en env[...] del pool');
installerContract(str_contains($reconciler, '/proc/$pid/environ'), 'migración puede leer el entorno real del master y workers PHP-FPM sin imprimir secretos');
installerContract(str_contains($reconciler, 'migration_env_name_allowed'), 'migración limita las variables heredadas a configuración ArcadeCloud/DB/AWS');
installerContract(str_contains($reconciler, 'runuser --preserve-environment -u "$PHP_USER"'), 'migración conserva el entorno efectivo al bajar al usuario PHP-FPM');
installerContract(str_contains($reconciler, 'export ARCADECLOUD_RUNTIME_ENV="$RUNTIME_ENV"'), 'runtime administrado se aplica como override del entorno heredado');
installerContract(str_contains($reconciler, 'runuser -u "$PHP_USER" -- test -r "$RUNTIME_ENV"'), 'migración verifica lectura del runtime con el usuario PHP-FPM');
installerContract(str_contains($appBootstrap, "getenv('ARCADECLOUD_RUNTIME_ENV')"), 'bootstrap CLI acepta runtime administrado explícito');
installerContract(str_contains($appBootstrap, 'loadIntoProcess($managedRuntimePath)'), 'bootstrap carga exactamente el runtime solicitado por el reconciliador');
installerContract(str_contains($reconciler, 'Reconciliando esquema FederationCloud'), 'reconciliador hace visible la migración FederationCloud');
installerContract(str_contains($reconciler, 'UPDATER_CONTEXT="yes"'), 'reconciliador detecta contexto del updater web');
installerContract(str_contains($reconciler, 'reconciliación diferida al runtime web con conexión MySQL activa'), 'updater web no depende del entorno CLI para migrar FederationCloud');
installerContract(str_contains($updaterService, 'FederationSchemaMigrationService($this->app->db())'), 'updater reconcilia FederationCloud usando la conexión MySQL web activa');
installerContract(str_contains($updaterService, 'withFederationSchemaState($state, true)'), 'Buscar actualizaciones repara esquema faltante de forma idempotente');
installerContract(str_contains($updaterService, 'OfficeSchemaMigrationService($this->app->db())'), 'updater reconcilia esquema Office usando conexión web');
installerContract(str_contains($updaterService, 'withOfficeSchemaState($state, true)'), 'Buscar actualizaciones repara tablas Office faltantes');
installerContract(str_contains($officeSchemaMigrator, 'ARCADECLOUD:OFFICE_SCHEMA:BEGIN'), 'migrador Office usa sección marcada del SQL canónico');
installerContract(str_contains($officeSchemaMigrator, 'OfficeDocumentSessions'), 'migrador Office verifica la tabla documental');
installerContract(str_contains($updaterJs, 'ArcadeCloud Office DB:'), 'UI del updater muestra estado del esquema Office');
installerContract(str_contains($updaterService, 'withMailSchemaState($result, true)'), 'actualizar aplica el esquema Mail Cloud usando MariaDB desde PHP-FPM');
installerContract(str_contains($updaterService, 'withMailSchemaState($state, false)'), 'buscar actualizaciones consulta el esquema Mail Cloud sin escribir');
installerContract(str_contains($updaterJs, 'Mail Cloud DB:'), 'updater informa si la base de Mail Cloud está preparada');
installerContract(str_contains($schemaMigrator, 'ARCADECLOUD:FEDERATION_SCHEMA:BEGIN'), 'servicio web usa la sección FederationCloud del SQL canónico');
installerContract(str_contains($schemaMigrator, 'FederationAbuseReports'), 'servicio web verifica tablas de moderación');
installerContract(str_contains($catalogMigrator, 'FederationSchemaMigrationService'), 'CLI reutiliza el mismo migrador de esquema que la web');
installerContract(str_contains($reconciler, '--on-active=5s'), 'reconciliador programa el reinicio web después de devolver JSON');
installerContract(str_contains($reconciler, '--immediate-php-restart'), 'reconciliador conserva reinicio inmediato explícito para operación manual');
installerContract(str_contains($updater, 'array_merge($after'), 'respuesta apply incluye estado actualizado de rama y commits');
installerContract(str_contains($updaterJs, 'readJsonResponse'), 'UI controla respuestas no JSON sin exponer HTML bruto');
installerContract(str_contains($updaterJs, 'this.render(data)'), 'UI muestra inmediatamente el commit instalado tras aplicar');
installerContract(!str_contains($updater, "'--php-user=' . (string)\$config['php_user']"), 'updater no impone php_user obsoleto al reconciliador');
installerContract(str_contains($reconciler, 'DETECTED_PHP_USER="$(detect_drive_php_user || true)"'), 'reconciliador redetecta el usuario real de Drive en cada ejecución');
installerContract(str_contains($reconciler, 'no coincide con el pool real de Drive'), 'reconciliador rechaza un php_user explícito incorrecto');
installerContract(str_contains($helperInstaller = (string)file_get_contents($repo . '/drive/bin/install_arcadecloud_admin_helper.sh'), 'runuser -u "$PHP_USER" -- test -r "$RUNTIME_ENV_PATH"'), 'helper verifica lectura del runtime como el usuario PHP');
installerContract(str_contains($helperInstaller, 'runuser -u "$PHP_USER" -- test -r "$IDENTITY_PATH"'), 'helper verifica lectura de identidad como el usuario PHP');
installerContract(str_contains($updater, "'needs_attention'"), 'updater informa si código quedó actualizado pero servicios requieren atención');
installerContract(str_contains($updaterInstaller, '"php_user": php_user'), 'configuración del updater conserva usuario PHP-FPM');
installerContract(str_contains($updaterInstaller, 'NOPASSWD: %s probe, %s check, %s apply, %s apply-stash'), 'sudoers limita updater a probe/check/apply/apply-stash');
installerContract(str_contains($updaterInstaller, 'runuser -u "$PHP_USER" -- /usr/bin/sudo -n "$TARGET" probe'), 'instalador prueba NOPASSWD con el usuario web real');
installerContract(str_contains($updater, "if (" . '$' . "action === 'probe')"), 'updater ofrece probe sin tocar Git');
installerContract(str_contains($updaterService, 'perdió la autorización NOPASSWD'), 'UI traduce fallo sudo a diagnóstico ArcadeCloud');
installerContract(str_contains($updater, "'apply-stash'"), 'updater ofrece guardado local explícito antes de actualizar');
installerContract(str_contains($updater, "'stash', 'push', '--include-untracked'"), 'updater conserva cambios locales mediante git stash');
installerContract(str_contains($updater, "'dirty_files'"), 'check del updater devuelve archivos que ensucian el checkout');
installerContract(str_contains($updater, "'can_apply_with_stash'"), 'updater distingue actualización segura con stash');
installerContract(str_contains($updaterService, "'apply-stash' : 'apply'"), 'servicio web selecciona acción segura con stash');
installerContract(str_contains($updaterJs, "'apply_stash'"), 'UI permite guardar cambios y actualizar');
installerContract(str_contains($updaterJs, 'Guardar cambios y actualizar'), 'UI explica la opción de stash al superusuario');

installerContract(str_contains($uninstaller, 'arcadecloud-media-worker.service'), 'desinstalador retira worker multimedia');
installerContract(str_contains($uninstaller, 'arcadecloud-media-node-bootstrap.service'), 'desinstalador retira bootstrap multimedia');
installerContract(str_contains($uninstaller, '/var/lib/arcadecloud-media'), 'desinstalador retira temporales locales multimedia');

installerContract(str_contains($mediaInstaller, 'ARCADECLOUD_RUNTIME_ENV'), 'worker usa runtime administrado canónico');
installerContract(str_contains($mediaInstaller, 'php ffmpeg ffprobe lame'), 'worker exige herramientas multimedia completas');
installerContract(str_contains($mediaInstaller, 'systemctl enable --now arcadecloud-media-worker.service') && str_contains($mediaInstaller, 'systemctl restart arcadecloud-media-worker.service'), 'reconciliación deja worker habilitado, activo y recarga código nuevo');
installerContract(strpos($mediaInstaller, 'systemctl restart arcadecloud-media-worker.service') > strpos($mediaInstaller, 'systemctl enable --now arcadecloud-media-worker.service'), 'instalador reinicia el worker después de asegurar que quedó habilitado y activo');
installerContract(
    !str_contains($mediaInstaller, 'chmod 0755 "${DRIVE_ROOT}/bin/media_worker_node_bootstrap.sh"'),
    'reconciliación multimedia no modifica el modo Git del bootstrap rastreado'
);
installerContract(
    str_contains($mediaInstaller, 'ExecStart=/usr/bin/bash ${DRIVE_ROOT}/bin/media_worker_node_bootstrap.sh'),
    'bootstrap multimedia se ejecuta mediante bash sin requerir bit ejecutable'
);
installerContract(!str_contains($mediaInstaller, 'User=nginx'), 'worker no fija nginx como usuario universal');
installerContract(str_contains($bootstrap, 'runtime-env.json'), 'bootstrap de réplica usa runtime-env.json');
installerContract(str_contains($bootstrap, 'arcadecloud-drive-admin'), 'bootstrap actualiza configuración mediante helper privilegiado');
installerContract(str_contains($bootstrap, 'ARCADECLOUD_TLS_TERMINATION'), 'bootstrap multimedia conoce el modo de terminación TLS');
installerContract(str_contains($bootstrap, 'TLS termina en gateway'), 'bootstrap multimedia no reemplaza dominio gateway por IP dinámica');
installerContract(str_contains($installer, 'verify_gateway_https'), 'instalador verifica el gateway HTTPS antes de registrar FederationCloud');
installerContract(str_contains($installer, 'systemctl disable --now arcadecloud-federation-https.timer'), 'modo gateway desactiva reconciliación TLS local');

foreach ([
    'ARCADECLOUD_NODE_ROLE',
    'ARCADECLOUD_MEDIA_WORKER_INSTANCE_ID',
    'ARCADECLOUD_MEDIA_WORKER_REGION',
    'ARCADECLOUD_MEDIA_WORKER_HOURLY_USD',
    'ARCADECLOUD_MEDIA_WORKER_IDLE_GRACE_SECONDS',
    'ARCADECLOUD_FEDERATION_DYNAMIC_IP',
    'ARCADECLOUD_TLS_TERMINATION',
] as $name) {
    installerContract(str_contains($managed, "'{$name}'"), "runtime administrado permite {$name}");
    installerContract(str_contains($helper, "'{$name}'"), "helper privilegiado permite {$name}");
}

fwrite(STDOUT, "Installer/service reconciliation contract: OK\n");
