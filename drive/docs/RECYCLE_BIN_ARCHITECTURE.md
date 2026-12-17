# Papelera de reciclaje de ArcadeCloud Drive

## Alcance y activación

El módulo usa el bucket configurado por Drive. Guarda operaciones y metadatos en MariaDB. Conserva las versiones en su clave S3 original y usa la misma aplicación en ArcadeCloud OS, Drive Clásico, FastDrive y Drive 3D. El control `ARCADECLOUD_RECYCLE_BIN_ENABLED` viene desactivado. Debe tener el mismo valor en todos los nodos que escriban en el catálogo o bucket.

Las entradas de eliminación son `eliminar_archivo.php`, `delete_multiple.php` y `eliminar_carpeta.php`. Incluyen los menús de Mis datos, exploradores, acciones múltiples y las superficies de Drive 3D que reutilizan el explorador. Los movimientos, las rotaciones de claves, los editores, el historial, Mail Cloud y las subidas multiparte tienen sus propios flujos. Las reversiones internas de importación federada conservan su limpieza específica.

## Persistencia y eliminación

- `DriveRecycleOperations` guarda propietario, actor, tipo de solicitud, raíz, tiempos, estado, paginación del inventario y destino de restauración.
- `DriveRecycleItems` guarda pertenencia a la operación, ID y datos del catálogo, clave exacta, versión recuperable, marcador, MIME, tamaño, estado y tiempos.
- Los catálogos de origen son `FileS3` y `S3Folders`. El manifiesto guarda las filas activas al iniciar. Para carpetas, el worker coteja páginas de objetos actuales en el prefijo exacto frente al manifiesto antes de eliminar. Los objetos activos fuera del catálogo producen una incidencia. Los archivos eliminados con anterioridad quedan en su operación previa. Las carpetas virtuales conservan su fila.
- El servicio verifica versionado y Lifecycle antes de tocar cada clave. Persiste la versión y ETag antes de `DeleteObject` condicional sin `VersionId`. Persiste el marcador que devuelve S3 y comprueba su relación con la versión anterior antes de actualizar `Found` en el catálogo. La sincronización existente puede purgar las filas ocultas. El manifiesto permite recrearlas.
- La transacción SQL cubre los cambios del catálogo y registro de estado. El bloqueo asesor por propietario serializa lotes de papelera entre nodos que usan el mismo servidor MariaDB. Los IDs de operación se generan en el servidor. Una llamada repetida o reanudada consulta primero su estado persistido.
- Las eliminaciones masivas y de carpetas usan el lanzador CLI existente. El worker procesa lotes cortos, revisa su plazo entre lotes y termina al completar el trabajo. El panel muestra el estado y permite reanudar. Los casos que requieran investigación quedan en revisión. La operación individual de archivo usa el mismo servicio en el endpoint existente.

## Restauración

El servicio verifica propietario, límites de clave y disponibilidad de la versión. Para volver a la clave original, compara el marcador más reciente y su predecesor exacto. Después elimina exclusivamente el marcador registrado y confirma mediante `HeadObject` que la versión esperada quedó activa. Una restauración interrumpida después de quitar el marcador verifica el estado S3 antes de repetir la publicación del catálogo.

Los conflictos de nombre permiten conservar ambos o indicar otro nombre. Cambiar la ubicación genera claves nuevas y usa copias internas condicionadas de la versión exacta. El mecanismo existente de copia multiparte mantiene la transferencia de bytes dentro de S3 para objetos de más de 5 GiB. Si la ruta original desapareció, la reconstrucción explícita se limita a carpetas normales con metadatos propios recuperables. La ubicación alternativa se valida en todo el árbol de ancestros. La restauración conserva la jerarquía, los metadatos disponibles y las restricciones propias del archivo o carpeta. Un archivo que estaba desbloqueado con contraseña vuelve a quedar asegurado.

Los enlaces y concesiones se rigen por sus reglas vigentes de uso. Una restauración al mismo ID o clave puede volver a habilitar un enlace previo que siga vigente. La revocación y el vencimiento de enlaces pertenecen a sus servicios existentes. Los enlaces firmados ya emitidos, las ACL particulares, las concesiones externas y los destinos KMS requieren validación de integración antes del piloto.

## Lifecycle, conciliación y costos

El preflight lee el versionado y todas las reglas Lifecycle del bucket usando la identidad de la aplicación. Exige cobertura simple por prefijo con `NoncurrentVersionExpiration.NoncurrentDays = 30`, limpieza de marcadores expirados y aborto de subidas incompletas al día. Rechaza expiración de objetos actuales, versiones no actuales con menos de 30 días, transiciones no actuales que apliquen y MFA Delete. Las reglas con etiquetas o tamaños se evalúan de forma conservadora para operaciones incompatibles. Una versión archivada que requiere recuperación previa queda para revisión.

En la interfaz, la fecha estimada corresponde a 30 días desde el primer elemento eliminado de la operación. Lifecycle opera de forma asíncrona. El comando de conciliación comprueba lotes acotados usando `HeadObject` por clave y versión. Retira una versión recuperable tras un 404 y conserva información de auditoría. El comando puede ejecutarse con el mecanismo de tareas periódicas ya existente después de autorizar su instalación.

El preflight acepta un propietario y prefijo exactos. Puede examinar una página de 100 entradas de historial y un cursor para la siguiente. La presencia de un marcador por sí sola es insuficiente para atribuir el borrado voluntario. Se requiere correlacionar la evidencia de auditoría del propietario, la clave y la operación. El inventario histórico se reporta a administración y no se incorpora automáticamente a listados de usuario.

La eliminación y la restauración en la misma clave mantienen una copia de bytes por versión S3 ya existente. Las tarifas dependen de la región, clase, cantidad y duración de las versiones, solicitudes HEAD/LIST/COPY y partes de copias grandes. Una restauración a nueva clave crea una copia facturable. KMS y las clases con recuperación tarifada pueden añadir cargos. El tamaño lógico que muestra la interfaz corresponde a los elementos registrados y recuperables.

## Permisos

La identidad de S3 de la aplicación necesita `s3:GetBucketVersioning`, `s3:GetLifecycleConfiguration`, `s3:ListBucket` y `s3:ListBucketVersions` en el bucket autorizado. Para las claves del usuario requiere `s3:GetObject`, `s3:GetObjectVersion`, `s3:DeleteObject` y `s3:DeleteObjectVersion`. La última operación existe exclusivamente para retirar el marcador registrado en una restauración. Una copia requiere `s3:PutObject`, los permisos que requiera el ACL privado del mecanismo actual, `s3:AbortMultipartUpload` para abortar una copia interrumpida y permisos KMS cuando apliquen. El preflight prueba las consultas admitidas en la identidad efectiva. La simulación IAM y las pruebas de escritura pertenecen a un entorno desechable.

PDO usa las variables existentes `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` y `DB_PASSWORD`. Las consultas nuevas usan parámetros preparados. La cuenta de ejecución requiere lectura y escritura sobre las dos tablas nuevas, lectura sobre las tablas del catálogo y las escrituras de catálogo necesarias para ocultar y restaurar. El usuario cliente nunca envía un ID de versión ni un marcador.

## Validación e instalación manual

### Auditoría previa a la fusión

Si la identidad de la EC2 es la única vía de lectura disponible, ejecutar el preflight en un worktree temporal. El checkout usado por Nginx y la base quedan disponibles durante la consulta. El proceso usa el mismo entorno administrado y las dependencias instaladas.

```bash
cd /var/www/arcadecloud-drive
git fetch origin refs/heads/feat/drive-recycle-bin
audit_dir=$(mktemp -d /var/tmp/arcadecloud-recycle-audit.XXXXXX)
chmod 0755 "$audit_dir"
git worktree add --detach "$audit_dir" FETCH_HEAD
ln -s /var/www/arcadecloud-drive/vendor "$audit_dir/vendor"
sudo -u apache env ARCADECLOUD_RUNTIME_ENV=/etc/arcadecloud-drive/runtime-env.json \
  php "$audit_dir/drive/bin/recycle_bin_preflight.php" 1
unlink "$audit_dir/vendor"
git worktree remove "$audit_dir"
```

Repetir la inspección para los prefijos y las identidades de los nodos que participarán. En esta revisión el CLI nuevo y la consola AWS no pudieron comprobar la cuenta real desde el entorno de trabajo.

### Actualización después de autorizar la activación

Primero confirmar en el PR qué revisión quedó autorizada y que su SHA está en `main`. Ejecutar en cada nodo autorizado con el checkout limpio.

```bash
cd /var/www/arcadecloud-drive
git status --short
git fetch origin main
git log -1 --oneline origin/main
git merge --ff-only origin/main
git rev-parse HEAD
php -r 'foreach (["mysqli", "pdo_mysql", "xmlwriter"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Falta $ext\n"); exit(1); } }'
sudo -u apache env ARCADECLOUD_RUNTIME_ENV=/etc/arcadecloud-drive/runtime-env.json \
  php drive/bin/recycle_bin_preflight.php 1
```

Aplicar la migración una sola vez por base de datos después de validar y respaldar. En una instalación estándar, este comando toma la configuración administrada y evita pasar credenciales por argumentos.

```bash
cd /var/www/arcadecloud-drive
sudo env ARCADECLOUD_RUNTIME_ENV=/etc/arcadecloud-drive/runtime-env.json php -r '
require "drive/app_bootstrap.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$sql = file_get_contents("drive/migrations/20261217_drive_recycle_bin.sql");
if ($sql === false) { throw new RuntimeException("Migración ilegible"); }
$db_connection->multi_query($sql);
while ($db_connection->more_results()) { $db_connection->next_result(); }
echo "Migración aplicada", PHP_EOL;
'
sudo -u apache env ARCADECLOUD_RUNTIME_ENV=/etc/arcadecloud-drive/runtime-env.json \
  php drive/bin/recycle_bin_preflight.php 1
```

La salida debe incluir las cuatro tablas y una política compatible para los prefijos activos. Probar primero con fixtures de un entorno aislado. Tras autorización, activar `ARCADECLOUD_RECYCLE_BIN_ENABLED=1` en la configuración administrada de ambos nodos. El comando de conciliación se puede ejecutar en lotes en un nodo activo.

```bash
cd /var/www/arcadecloud-drive
sudo -u apache env ARCADECLOUD_RUNTIME_ENV=/etc/arcadecloud-drive/runtime-env.json \
  php drive/bin/recycle_bin_expiry.php 30
```

## Pruebas y límites

La prueba `drive/tests/recycle_bin_integration.php` usa MariaDB desechable, las definiciones de catálogo del repositorio y un cliente S3 simulado. Verifica borrado, restauración exacta, aislamiento, reanudación, árboles, carpetas vacías, conflictos, destino alternativo, expiración, protección de versiones posteriores, filtros y política incompatible. Los demás resultados se registran en el PR. El dump del proyecto se usó para verificar columnas y tipos, sin importar datos reales.

- S3 y MariaDB carecen de una transacción común. Si se pierde la respuesta de S3 antes de guardar el marcador, el sistema comprueba si la versión esperada sigue activa. Una situación ambigua se deja en revisión y exige investigación.
- La condición S3 de borrado compara ETag. Un escritor externo que publique simultáneamente otra versión con el mismo ETag puede generar una incidencia. La comprobación posterior conserva ambas versiones. Las escrituras externas y los workers de sincronización tienen sus propios mecanismos de coordinación.
- La restauración del marcador cerca del vencimiento requiere validar nuevamente la versión. S3 puede haber programado la expiración mientras la versión era no actual. El preflight y las pruebas en un bucket aislado siguen siendo requisitos de activación.
- El catálogo usa claves físicas, algunos nombres se resuelven a partir del manifiesto y la pantalla de selección de destino consulta cada nivel en páginas de 25 carpetas. Las filas históricas ambiguas permanecen para revisión.
- El puente OIDC existente consulta EC2 y SSM, y el workflow de permisos compara una asignación IAM. El bucket, las reglas efectivas, las políticas de la identidad de PHP y los datos reales del catálogo siguen pendientes de verificación en producción.

## Reversión

Desactivar el control en los nodos autorizados y esperar a que terminen los lotes en ejecución. Respaldar ambas tablas y el detalle de las operaciones en curso. Conservar las tablas y el manifiesto para investigar o restaurar elementos previamente registrados. La reversión del código se realiza con un revert revisado en Git y el procedimiento normal de actualización del nodo. El ciclo de vida del bucket se administra por separado.
