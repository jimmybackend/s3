# Fase 8. Archivo y respaldos

La fase 7 quedó fusionada en 38383718f2bc1d7b682fe659cd710ed662c579bb. Esta fase comienza en feature/mail-cloud-phase8-archive.

## Guardado manual

La bandeja permite guardar un EML o un adjunto desde el lector. El usuario puede elegir su carpeta desde el catálogo o utilizar la ruta lógica Email / Cuenta-ID / Correos / Recibidos o Enviados. Los adjuntos usan Email / Cuenta-ID / Adjuntos. Se reutilizan UserStoragePath, FolderMutationService, UploadDestinationService, StorageObjectNameCodec y SingleUploadService. Las rutas visibles se resuelven con las carpetas existentes de ArcadeCloud.

La operación comprueba el propietario y la revisión de la cuenta, la carpeta de correo, UIDVALIDITY y UID. La extracción del correo no cambia su estado de lectura. Los destinos se comprueban contra el catálogo del propietario, incluida la protección de carpetas y ancestros. El guardado conserva el contenido en una copia privada y mantiene el correo original en el buzón.

## Cuotas, repetición y recuperación

La migración 20261210_mail_cloud_archive.sql registra una reserva por mensaje o parte MIME y destino. Se guarda la identidad del objeto, la huella, el tamaño y la referencia a FileS3. La cuota de bytes y un máximo de 5,000 reservas por propietario incluyen los registros en curso. La reserva ocurre en una transacción breve y la aplicación escribe en S3 después de cerrarla.

Si se interrumpe una carga antes de registrar FileS3, volver a guardar el mismo objeto y destino conserva la clave. La escritura se condiciona a que la clave no exista. Si S3 informa que ya existe, se comprueban los bytes y la huella de la reserva antes de reconciliar el catálogo. Un objeto con datos diferentes o una carpeta protegida se rechaza. Los archivos existentes no se sobrescriben.

El superusuario puede activar el guardado manual desde Herramientas → Configurar el alta de correo. La opción comienza deshabilitada. Cuando el archivo de configuración carece de una cuota, se establece un máximo de 500 MiB por propietario. La cuota del archivo en Drive se contabiliza por separado de la del buzón. Quitar una cuenta de Correo conserva las copias de Drive y sus reservas de cuota. El esquema se prepara mediante el migrador idempotente de Mail Cloud.

## Verificación y estado

- Programado. Guardado individual, selección de carpeta, comprobación de alcance y tamaño y reconciliación al repetir el guardado manual.
- Probado localmente. Sintaxis PHP y JavaScript, contrato TLS, cursor y validación de la solicitud. Chromium verificó el selector y la acción de guardado a 1280 y 390 px con una API simulada.
- En validación. La suite de MariaDB verifica la reserva estable, la cuota, los propietarios y la finalización idempotente. El mock del SDK de S3 comprueba escritura condicional y reconciliación con una sola fila en el catálogo.
- Pendiente. Archivado automático de recibidos y enviados, respaldos de 24 horas, 7 días y 30 días, cifrado y restauración de respaldos, trabajador CLI con arrendamiento y puntos de avance, reconciliación periódica y registro en Tareas. Mantener las funciones automáticas apagadas hasta probar los escenarios de fallo y autorización.
- Fases 9 y 10. Administración institucional, instalador de servidor nuevo, auditoría de operación, recuperación y documentación final siguen pendientes. Las pruebas reales de correo, AWS y servidor requieren autorización antes de ejecutarse.

Este trabajo no aplica migraciones, no mueve correos de producción y no despliega el módulo.

### Continuación

El PR #686 incorpora el guardado manual y la integración de reconciliación. La consulta del hijo por nombre visible queda dentro del archivador. Los demás consumidores conservan su repositorio de carpetas de siempre. Los resultados anteriores en 1f1780c13c22eca5f10eb25307a52a41e0bcf153 incluyeron MariaDB, S3 simulado y los contratos de almacenamiento. El filtro de Android se activó en ese commit debido al archivo compartido FolderRepository.php. El diff actualizado de este PR deja fuera ese archivo sin cambiar filtros de validación.

El cifrado y la restauración local por mensaje están en feature/mail-cloud-phase8-backup, commit 41d0a29be00fe73989e535cd0609c9b9a6abb21d. Sus pruebas usan claves sintéticas y son reproducibles con drive/tests/mail_cloud_phase8_backup.php. Para continuar, integrar la rama de cifrado con el trabajador de respaldo y su manifiesto, reutilizar la coordinación CLI de ArcadeCloud y guardar los puntos de avance por carpeta. Ver MAIL_CLOUD_BACKUP.md en esa rama. La prueba de restauración debe verificar tanto los bytes como el registro de identidad de cada objeto antes de habilitar la programación.

La fase 8 sigue abierta. Los tres intervalos de respaldo, las tareas periódicas, la reconciliación automática y las fases 9 y 10 quedan pendientes.

## Archivado programado de EML

El trabajador guarda recibidos y enviados por cuenta usando la misma ubicación, reserva y cuota del guardado manual. Incluye los mensajes históricos y los nuevos. Solo consulta la bandeja de entrada y la carpeta que el servidor IMAP identifica como Enviados. Guarda el EML íntegro. El interruptor independiente de adjuntos guarda archivos MIME en la carpeta Adjuntos, con su propio avance para no repetir el recorrido de mensajes al activarse. Cada ejecución de adjuntos guarda hasta tres partes de un mensaje y reanuda las partes siguientes en otro lote.

Cada llamada atiende una cuenta y una carpeta, busca en un tramo de hasta 500 UID y guarda hasta tres mensajes en orden ascendente. Registra el avance después de confirmar cada copia y conserva el cursor en un reintento. Un cambio de UIDVALIDITY comienza un recorrido nuevo. La exclusión por propietario coincide con Correo y el envío, y las reservas completadas se reutilizan también para guardados manuales. Cuando la cuenta alcanza la cuota se aplaza la tarea una hora. Las cuentas sin autorización activa quedan fuera de la cola. Cada ejecución informa el resultado en el servicio systemd, sin imprimir direcciones, contenido ni secretos.

Para una instalación autorizada, aplica el esquema idempotente y prueba la ejecución CLI como el usuario efectivo de PHP-FPM con el entorno administrado de Drive. El instalador requiere ese usuario explícitamente y escribe las unidades apagadas:

```bash
sudo bash drive/bin/install_mail_cloud_archive_timer.sh --run-user=USUARIO_PHP_FPM
sudo systemctl enable --now arcadecloud-mail-archive.timer
```

Activa **Permitir que cada usuario programe copias de recibidos y enviados** desde el panel de superusuario de Correo, junto con la bandeja y el guardado en Drive. Cada usuario elige sus carpetas en **Mis cuentas → Archivado automático**. El trabajador requiere ambas autorizaciones. Usa `journalctl -u arcadecloud-mail-archive.service` para revisar las ejecuciones. Se puede detener el temporizador o desactivar la opción global sin perder los puntos de avance.

El respaldo cifrado programado y la integración con Tareas quedan pendientes.

## Consultar copias desde Correo

Con el guardado en Drive habilitado, **Correo → Historial en S3** muestra las copias EML indexadas. Abrir una copia usa el catálogo privado de Drive y verifica el tamaño y la huella antes de mostrar el mensaje o extraer un adjunto. Las copias no dependen de que el original siga en IMAP. La lista identifica la cuenta a la que pertenecía cada copia, incluso después de desvincularla. Los archivos movidos o protegidos desde Drive se consultan mediante los permisos normales de Drive.

Las copias antiguas anteriores a este índice siguen disponibles en Drive. Volver a guardar un mensaje con el mismo destino recupera su reserva y lo incorpora al historial. Los adjuntos individuales y los respaldos cifrados se conservan en sus carpetas correspondientes.

## Retención del buzón local

El comando de retención trabaja con una cuenta institucional y un único UID de INBOX por invocación. La edad se cuenta desde que se registró la copia EML en Drive. Por defecto, compara la copia de S3 con los bytes que aún devuelve IMAP, sin cambiar flags ni eliminar nada:

```bash
php drive/bin/mail_cloud_local_retention.php --owner 7 --account 13 --days 30
```

El modo explícito `--apply` exige una versión S3 con Object Lock en modo COMPLIANCE vigente. Protege la copia durante la operación, registra la versión en MariaDB y verifica UIDVALIDITY y contenido antes de usar UID EXPUNGE sobre ese UID. La lectura del historial utiliza la versión registrada si existe. No modifica el objeto ni configura Object Lock. El operador debe verificar la política y los permisos S3 para la versión y autorizar la aplicación en su instalación. Ningún temporizador ejecuta el borrado.
