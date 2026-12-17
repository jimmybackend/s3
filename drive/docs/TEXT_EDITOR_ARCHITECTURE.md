# Esforzados Text Editor

## Entradas y componentes

`drive/text-editor/index.php` autentica con el mismo kernel y la misma sesión de ArcadeCloud Drive. Los módulos de `text-editor/js/` administran la UI, las pestañas, el selector de Mis datos y la búsqueda. Monaco 0.44.0 se conserva en la versión ya utilizada por Drive. La pantalla independiente y el iframe usan el mismo código. `editor.php?archivo=…` redirige conservando el parámetro. `editor-legacy.php` conserva la interfaz anterior, con el mismo token CSRF requerido por el servicio de validación.

`file-applications.js` abre un iframe de origen propio en el administrador existente desde Inicio, el escritorio, Aplicaciones, Editar y Abrir con. La aplicación reutiliza una ventana por escritorio y crea pestañas para los archivos adicionales. Drive 3D usa el mismo menú de acciones y los componentes de SO en su documento. Drive Clásico usa el punto de entrada compatible. FastDrive utiliza los mismos recursos de su checkout, dentro de su propio origen y sesión. Al confirmar un guardado, el iframe notifica al padre con el identificador de ventana, el emisor y el origen validados. El escritorio refresca exploradores de la ruta afectada y Drive 3D usa esa misma notificación. El gestor de ventanas consulta al iframe antes de cerrar.

El backend conserva `leer_texto.php`, `guardar_bloques_texto.php` y `validar_php.php`. `TextEditorController` reutiliza `FileRecordLocator`, `NativeDriveService`, `UploadDestinationService`, `SingleUploadService` y `PhpLintService`. El picker lista carpetas y archivos del catálogo sin enumerar el bucket. Se validan nuevamente el dueño, el bloqueo del archivo y el destino antes de escribir. `guardar_texto.php` requiere token y ETag y también aplica concurrencia, límites y moderación. El generador histórico queda protegido contra la reescritura de los servicios migrados.

## Configuración por nodo

| Perfil | Bloque por defecto en esta rama | Comprobación |
| --- | ---: | --- |
| `web`, previsto para EC2 pequeña | 1,048,576 B | Prueba local. El código de base usaba 10,485,760 B fijos |
| `media-worker` y `combined`, previstos para FastDrive | 10,485,760 B | Prueba local. Coincide con el valor fijo del código de base |
| `ARCADECLOUD_TEXT_EDITOR_BLOCK_BYTES` | Múltiplo de 4 entre 1,048,576 y 10,485,760 B | Override válido en el runtime gestionado |

El bootstrap existente carga el archivo de entorno administrado en cada proceso. Con perfil ausente, Drive usa `web` como valor predeterminado. Antes de desplegar, verifica el perfil efectivo de FastDrive y conserva 10 MiB mediante el perfil o el override. Para diagnóstico, el estado del editor muestra los bytes del bloque que respondió el backend. La configuración del host y la del pool PHP-FPM pueden diferir de la lectura en CLI.

El último informe del puente de EC2 pequeña del 24 de octubre de 2026 a las 23:03, hora de Ciudad de México, indicó `t3.small`, `running` y SSM `Online`. El último informe de EC2 grande de ese puente, del 9 de octubre a las 21:27, indicó `c7i.xlarge`, `stopped` y SSM `NotRegistered`. El inventario CLI del 16 de diciembre en `IMAGE_EDITOR_ROADMAP.md` documenta PHP 8.5.12 en ambos nodos, 1.9 GiB de RAM en el pequeño y 7.6 GiB en el grande. Son observaciones de esas fechas. El reporte `status` del puente carece de parámetros para consultar el checkout, PHP-FPM o S3. Este trabajo no comprobó esos valores efectivos en AWS.

## Lectura, codificaciones y memoria

Cada lectura usa el catálogo, un `HEAD` y un `GET Range` con `If-Match`. Las peticiones siguientes vinculan también el `VersionId` y el tamaño de bloque. Hasta cuatro bytes de solape por extremo permiten usar límites contiguos para UTF-8, CRLF y unidades UTF-16/32. La detección automática conoce el BOM, el charset declarado, los formatos heredados seleccionables y el modo de solo lectura. Los bytes inválidos en UTF-8 se muestran como `\xNN`. El archivo vacío tiene un bloque lógico y omite el GET de datos. La lectura heredada sin bloque tiene el tope del perfil.

El editor conserva un único modelo activo y como máximo seis pestañas con metadatos, estado de vista y cambios dispersos. Descarta el modelo anterior al cambiar de pestaña o bloque. Navegar cancela la solicitud desplazada y no precarga bloques. El presupuesto de parches serializados del iframe es 4 MiB y cada guardado admite hasta 10 000 cambios. El historial del modelo activo se reinicia al alcanzar su límite de instantáneas. Hay copias transitorias de cadenas, del modelo y del JSON durante el procesamiento. Los límites de payload describen sus presupuestos respectivos y no representan el heap total del navegador. El guardado automático está desactivado por defecto. Si se activa, espera un minuto sin ediciones y guarda de forma secuencial. Los borradores permanecen en memoria hasta guardar o cerrar. Exportar y recuperar requieren una acción explícita y la misma versión base.

La búsqueda global literal recorre la versión guardada por orden de bloque. Conserva el actual y el siguiente para detectar coincidencias que cruzan un límite. Muestra progreso, admite cancelación y limita la lista a 500 coincidencias. Permite reemplazar coincidencias del documento completo con offsets UTF-8 originales y escritura condicional. Los números de la canaleta pertenecen al bloque. Ir a línea global calcula el índice de manera incremental sobre la versión almacenada. Las expresiones regulares se ejecutan en un worker en el bloque activo con hasta 256 KiB, patrón de hasta 256 caracteres, tope de 1 000 resultados y plazo de 750 ms.

## Escritura, metadatos y versiones

Los parches nombran posiciones byte de la base original. La pieza JavaScript usa offsets UTF-16 para Monaco y conserva los bytes de segmentos intactos, incluso con mezcla de finales de línea. La reconstrucción del backend valida UTF-8, las uniones CRLF, el BOM, el orden de los parches y la longitud. Lee la respuesta S3 como stream en porciones de 256 KiB y escribe un único temporal. Verifica SHA-256 con S3 antes de confirmar. Asegura la limpieza del temporal y del stream bajo fallos. Cada nodo admite un guardado o validación PHP pesada a la vez. Las ediciones originales se coordinan también por clave entre nodos.

El tope heredado de escritura es 5,000,000,000 bytes, mediante PUT condicional desde disco. Los bloques de lectura son independientes de Multipart Upload. Este editor no inicia cargas multipart. La ruta del módulo de papelera permanece separada del guardado. Guardar sobre el original requiere que S3 confirme versionado activo y devuelva un nuevo VersionId. Conserva cabeceras, metadatos, las etiquetas S3 y la modalidad de cifrado devuelta por HEAD. Actualiza tamaño, fecha y huella en FileS3 después de la confirmación. Si falla el catálogo, la interfaz recibe un aviso de reconciliación pendiente. La protección del catálogo se valida antes de usar S3.

Para Guardar como y Nuevo, se valida la carpeta y se reserva una clave inequívoca con `If-None-Match: *`. Un nombre visible existente se rechaza. El original queda intacto. Una repetición de la misma operación conserva la clave reservada durante la sesión. En conflicto, pueden conservarse los parches, recargarse, exportarse el borrador o guardarse una copia desde la base si sigue disponible con su `VersionId`. Un PUT con `If-Match` protege el ETag. Una escritura externa que conserve el mismo ETag entre HEAD y PUT constituye una carrera residual de S3.

El historial acota la consulta a 50 entradas y filtra por la clave exacta. Se habilita la comparación en Monaco para versiones UTF-8 de hasta 256 KiB. Documentos no UTF-8 o comprimidos usan una vista de solo lectura. El editor no modifica Lifecycle ni IAM. La verificación de etiquetas puede requerir `s3:GetObjectTagging`, `s3:GetObjectVersionTagging` y `s3:PutObjectTagging` según la configuración. El historial requiere `s3:ListBucketVersions`. La comparación y la recuperación de la base requieren `s3:GetObjectVersion`. Revisar esos permisos y la confirmación de checksum con la identidad real en un entorno de prueba antes de desplegar.

## Pruebas y mediciones

- Los tests PHP cubren rangos alineados, las dos configuraciones, archivos vacíos, BOM, caracteres Unicode en límites, CRLF, UTF-16/32, bytes inválidos, cambios de longitud, etiquetas, checksum, conflicto, acceso de otro usuario, copia de la reconstrucción y sintaxis PHP.
- Los tests JavaScript cubren búsqueda incremental, cancelación, coincidencias entre bloques, posiciones de reemplazo, controles móviles y las asociaciones de aplicaciones del escritorio.
- Chromium ejecutó Monaco 0.44.0 y el administrador de ventanas real con respuestas HTTP simuladas. El flujo cubrió Inicio, Editar, Abrir con, minimizar, maximizar, pestañas, versión en conflicto, reemplazo entre bloques, cambios de longitud en varios bloques, guardado, crear, copiar y confirmación al cerrar. La vista móvil y la selección se probaron mediante emulación Android.
- Prueba sintética con archivos locales de 0 B, 1 KiB, 1, 5, 10, 50, 100 y 500 MiB con tope PHP de 64 MiB. Se compararon el SHA-256 de toda la lectura y el del resultado escrito. S3, IAM y latencias de red fueron simulados. Los picos son asignación de PHP en CLI, no RSS de PHP-FPM. La columna de 10 MiB reproduce el tamaño anterior con la misma implementación de lectura para aislar el tamaño de bloque.

| Archivo | Pico PHP con 10 MiB | Pico PHP con 1 MiB | GET Range con 10 / 1 MiB |
| --- | ---: | ---: | ---: |
| 1 MiB | 4 MiB | 4 MiB | 1 / 1 |
| 10 MiB | 14 MiB | 6 MiB | 1 / 10 |
| 100 MiB | 24 MiB | 6 MiB | 10 / 100 |
| 500 MiB | 24 MiB | 6 MiB | 50 / 500 |

Con 500 MiB, el guardado de la prueba usó 4 MiB de pico PHP y un temporal del tamaño del resultado. El recorrido local completo de 500 MiB tomó aproximadamente 1.3 s con bloques de 10 MiB y 1.4 s con los de 1 MiB. La escritura local tomó alrededor de 1.8–2.2 s. En AWS, una búsqueda completa agrega un HEAD por bloque y las solicitudes adicionales pueden dominar latencia y costo. Abrir un archivo o saltar a otro bloque mantiene una sola solicitud de datos por bloque, con una sonda de BOM adicional si el charset aún se desconoce. Las mediciones de concurrencia, heap móvil, ancho de banda, latencia real y tiempo de guardado bajo PHP-FPM requieren un piloto aislado.

## Actualización y reversión

Ejecutar únicamente una vez que el PR esté integrado, validado y el despliegue haya sido autorizado. La ruta está documentada en FastDrive y en el runbook de la papelera. Sustituir `EDITOR_RELEASE_SHA` por el commit de fusión revisado. Usar el propietario del checkout y un directorio de trabajo limpio.

```bash
cd /var/www/arcadecloud-drive
EDITOR_RELEASE_SHA='<sha-fusion-verificado>'
git fetch origin main
git switch main
test -z "$(git status --porcelain -uno)" &&
git merge-base --is-ancestor "$EDITOR_RELEASE_SHA" origin/main &&
git rev-parse HEAD &&
git merge --ff-only "$EDITOR_RELEASE_SHA"
php -l drive/text-editor/index.php
php -l drive/src/Application/TextFileService.php
php -r 'require "drive/app_bootstrap.php"; printf("%s %d bytes\n", getenv("ARCADECLOUD_NODE_ROLE") ?: "web", \ArcadeCloud\Drive\Application\TextFileService::blockBytes());'
```

Antes de habilitar el piloto, usar un usuario y prefijo de pruebas. El preflight existente `php drive/bin/recycle_bin_preflight.php ID_USUARIO PREFIJO_PRUEBA` consulta versionado, Lifecycle y condiciones de la papelera. Mantener su salida de diagnóstico en el nodo. Probar la edición y la comparación sin emplear objetos reales. Verificar el valor de bloque en el navegador de ambos nodos. Si FastDrive está apagado, programar esa prueba cuando ya esté en servicio.

Para una reversión compartida, abrir un PR con `git revert SHA_DE_FUSION` y actualizar por avance rápido al commit de reversión tras revisión. La interfaz anterior sigue disponible en `editor-legacy.php` para navegación directa mientras se verifica el piloto. La versión anterior de un archivo guardado se conserva según la política de S3. La reversión del código deja esas versiones bajo su política vigente.
