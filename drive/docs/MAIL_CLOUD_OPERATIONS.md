# Esforzados Mail Cloud en ArcadeCloud Drive

Guía para una instalación de pruebas y para revisar la futura activación autorizada. La bandeja y el envío están en main. El archivador manual está en el PR #686 y el respaldo programado aún no está integrado.

## Versiones del repositorio

| Componente | Punto de referencia |
| --- | --- |
| Bandeja | PR #684. Squash d08e6b02be8c7370590c6082d696c43891786567 |
| Envío | PR #685. Squash 38383718f2bc1d7b682fe659cd710ed662c579bb |
| Archivo manual | PR #686 |
| Cifrado y restauración local | Prueba con claves desechables y archivos locales |
| Administración institucional y auditoría de producción | Pendientes |

La integración ejecutó PHP 8.5, Dovecot y Postfix en un laboratorio AL2023, MariaDB desechable y contratos de seguridad. El navegador trabajó con un servidor simulado. Las pruebas de Drive usaron el SDK de AWS con respuestas simuladas. No se ha verificado la entrega real de Gmail, Microsoft o SES ni la configuración productiva.

## Instalación y actualización en un laboratorio

1. Fija el commit de Drive que quieras probar y conserva el SHA anterior.
2. Revisa el catálogo de tablas, el esquema firmado de Users.id y los propietarios existentes. Crea una copia privada de la base y de las configuraciones protegidas.
3. Verifica las extensiones mysqli, sodium, cURL, mbstring, DOM y mailparse. Usa PHP 8.5 para la matriz validada. Comprueba el espacio de temporales y el usuario efectivo del proceso de correo.
4. Usa los modos documentados en [MAIL_CLOUD_DEPLOYMENT_GATES.md](MAIL_CLOUD_DEPLOYMENT_GATES.md) para cliente o adopción. El instalador completo de un servidor nuevo continúa pendiente.
5. Usa el actualizador autenticado de ArcadeCloud o el migrador CLI con el entorno administrado del nodo. Verifica la preparación de MariaDB en Acerca de y valida las tablas con un usuario de prueba.
6. Conserva deshabilitados los interruptores en el primer arranque. Prueba la apertura de Correo desde el icono, el aislamiento por usuario y que el escritorio pueda iniciar sin solicitar recursos del módulo.
7. Habilita cada capacidad en el laboratorio por separado. Comprueba sesiones, CSRF, carga multipart, respuesta sin caché, salida TLS restringida, concurrencia y límites de temporales. Usa credenciales sintéticas.

## Configuración operativa

La configuración vive en /etc/arcadecloud-drive/mail-cloud.json. Las claves cifradas y el material de OAuth se cargan desde mail-keys.json y mail-oauth-secrets.json, respectivamente. Los archivos permanecen fuera de la raíz web, con permisos y propiedad controlados. Mantén los secretos en el entorno o archivo autorizado del nodo. La configuración de demostración está en drive/config/mail-cloud.json.example.

| Capacidad | Controles principales |
| --- | --- |
| Registro | enabled, desktop_setup_enabled y providers |
| Configuración OAuth | desktop_oauth_enabled, proveedores y callback exacto |
| Bandeja | runtime_enabled, proveedor y, para cuentas institucionales, asignación del buzón |
| Envío | submission_enabled, identidad del remitente, proveedor, autorización SMTP y permisos de OAuth cuando correspondan |
| SES | institutional.smtp.enabled, STARTTLS, asignación del remitente y credenciales SMTP dedicadas |
| Guardado manual | archive.enabled, archive.quota_bytes y destino activo del propietario |
| Respaldo programado | backup.enabled. Conservar deshabilitado mientras se integra el trabajador |

El cliente no administra dominios, buzones ni cuotas de Dovecot. La preparación de SES y los cambios de Postfix, Dovecot, Fail2ban, Nginx o AWS corresponden a una operación autorizada por separado. Usa los límites del pool aislado y los perfiles de salida del nodo antes de activar el acceso en producción.

## Uso

Abre Correo desde ArcadeCloud OS. Elige una cuenta y verifica su IMAP si está pendiente. Selecciona una carpeta o la bandeja unificada. La búsqueda consulta el proveedor por tramos. La selección y las operaciones de marca, archivo y papelera se aplican a los mensajes seleccionados de una cuenta y una carpeta.

En Redactar, selecciona la cuenta remitente y completa Para, CC o CCO. Puedes guardar el cuerpo como borrador, usar contactos y una firma por cuenta y añadir hasta diez adjuntos de un total de 18 MiB. Al volver a abrir un borrador, selecciona nuevamente sus adjuntos. Usa Consultar resultado si el envío se interrumpe. Revisa el resultado y Enviados antes de preparar otro mensaje con el mismo contenido. Aceptación SMTP indica que el servidor aceptó el mensaje, y el resultado de los destinatarios o de la copia en Enviados puede ser parcial.

En el commit que incluya el archivador, abre un mensaje y usa Guardar en Drive para almacenar el EML o uno de sus adjuntos. Selecciona una carpeta propia o la ruta predeterminada de Email. Una repetición utiliza la misma reserva de objeto. El cifrado local de prueba está descrito en [MAIL_CLOUD_BACKUP.md](MAIL_CLOUD_BACKUP.md).

## Preflight de DNS y del disparador en el nodo

La auditoría usa `dig` y consulta los registros publicados para el dominio remitente. Indica si está el MX esperado, si hay un único SPF, qué política DMARC aparece y si los selectores DKIM que el operador indica tienen una clave. La presencia de registros se valida por separado de la firma y de la entrega real.

```bash
python3 drive/bin/mail_cloud_dns_audit.py --domain escuela.example \
  --expected-mx mail.escuela.example --dkim-selector SELECTOR_REAL

sudo python3 drive/bin/mail_cloud_institutional_inventory.py \
  --mailbox inf@escuela.example --receipt-path
```

Usa la ruta resultante únicamente si Dovecot confirma el Maildir efectivo y el directorio ya existe. Antes de activar la retención local, confirma que el correo de prueba aparece en IMAP y en Historial en S3 y ejecuta el comando de retención sin `--apply`.


## Despliegue y rollback después de autorización

Prepara una ventana, fija el SHA y toma respaldo de los datos y permisos. Despliega con la configuración deshabilitada. Activa solamente los proveedores y capacidades cuyo flujo haya pasado el laboratorio y una prueba real expresamente aprobada. Mide memoria, CPU, disco, latencia, solicitudes S3 y errores en el nodo que vaya a servir Correo. Confirma los paquetes de Mailparse y TLS de ese nodo. Mantén apagado el respaldo periódico hasta validar la restauración y el consumo.

Para volver atrás, deshabilita los interruptores del módulo autorizados para la operación, restaura el SHA anterior y verifica el escritorio. Conserva las migraciones y sus datos durante el rollback de código hasta que se evalúe su retención. Conserva el registro de intentos SMTP para evitar duplicados después de un resultado incierto, y los IDs de claves que todavía aparezcan en respaldos. No elimines archivos S3 ni buzones como parte de una reversión de la interfaz.

## Siguiente verificación

1. Completar el archivado automático y el trabajador CLI de respaldos por cuenta. Guardar puntos por carpeta y UID, retención, recuperación de revocaciones y registro en Tareas.
2. Implementar el administrador institucional con operaciones permitidas y privilegios mínimos. Ejercitarlo en un servidor desechable antes de exponerlo.
3. Completar la auditoría de seguridad y consumo en EC2 pequeña. Preparar la prueba real de correo, DNS y SES, junto con un ensayo documentado de rollback y de restauración.

## Verificar y restaurar una carpeta de respaldos

Descarga los archivos `.acmail` de una sola cuenta a una carpeta local y conserva sus nombres. El operador necesita el archivo protegido de claves de Mail Cloud, el ID de usuario de ArcadeCloud y el ID de cuenta que aparece en la carpeta Cuenta-ID. Primero verifica todas las copias sin generar archivos de salida:

```bash
php drive/bin/mail_cloud_backup_restore_directory.php --input /ruta/copias --owner 7 --account 13 --verify
```

Para recuperar los EML, cambia `--verify` por `--output /ruta/carpeta-nueva`. El comando crea un directorio privado nuevo, autentica cada archivo y conserva el contenido original. Si falla un archivo o falta una clave, retira las salidas creadas por ese lote. El comando no importa mensajes a Dovecot. La importación al buzón se valida por separado.

## Copia tras recepción institucional

El disparador opcional de systemd observa la carpeta `Maildir/new` del buzón institucional existente. Ejecuta un lote inmediato de mensajes recientes mediante el mismo conector IMAP y las mismas reservas privadas de Drive. La preferencia del usuario para guardar recibidos sigue siendo obligatoria. El temporizador normal recupera entregas agrupadas, fallos de conexión y mensajes previos sin duplicar copias.

Verifica el Maildir efectivo de Dovecot, sus IDs de propietario y cuenta en Mail Cloud y el usuario del pool antes de generar las unidades. El instalador las deja apagadas:

```bash
sudo bash drive/bin/install_mail_cloud_receipt_trigger.sh \
  --run-user=USUARIO_PHP_FPM --owner=7 --account=13 \
  --maildir-new=/ruta/real/Maildir/new
```

Las unidades trabajan sobre el buzón institucional que usa Maildir. Las cuentas externas permanecen en el temporizador IMAP normal. El disparador no cambia la entrega de Postfix ni Dovecot y no borra correos.

## Inventario de un buzón institucional

El operador puede consultar un buzón concreto antes de habilitar otras funciones o preparar su administración:

```bash
sudo python3 drive/bin/mail_cloud_institutional_inventory.py --mailbox inf@example.org
```

El resultado informa si Postfix lista el dominio, si la consulta al mapa institucional encontró el destinatario y si Dovecot reconoce al usuario y reporta su cuota. Expresa la cuota en KiB y omite rutas, credenciales y mensajes. Un mapa alternativo queda como no verificado y debe identificarse en el servidor antes de incorporar altas o cambios de cuota.

## Administrar el perfil institucional de Postfix y Dovecot

El comando institucional trabaja con el mapa dedicado `esforzados-mailboxes`, el archivo `esforzados-users` y la entrega LMTP del perfil documentado. Verifica los backends activos y se detiene ante un mapa alternativo. Por defecto muestra si la operación es admisible. Solo una ejecución con `--apply` publica los cambios.

```bash
sudo python3 drive/bin/mail_cloud_institutional_admin.py domain escuela.example
sudo python3 drive/bin/mail_cloud_institutional_admin.py add inf@escuela.example --quota-mib 500
sudo python3 drive/bin/mail_cloud_institutional_admin.py quota inf@escuela.example --quota-mib 400
```

El alta solicita la contraseña por terminal al aplicar y valida el mapa temporal antes de publicar el destinatario. El cambio de cuota conserva el hash y los demás campos simples del usuario. Cambiar un dominio en Postfix no modifica el MX público. Verifica el DNS autorizado y la cuenta en Dovecot antes de anunciar el buzón.

## Confirmar una entrega en S3

Ejecuta el verificador con el entorno administrado de Drive y un usuario que pueda leer las copias privadas. Primero conserva el `cursor` devuelto. Después de la entrega de un correo de prueba al buzón institucional, repite con `--after` y ese valor.

```bash
php drive/bin/mail_cloud_verify_receipt.php --owner 7 --account 13
php drive/bin/mail_cloud_verify_receipt.php --owner 7 --account 13 --after ID_PREVIO
```

`verified_s3` confirma que existe una copia recibida posterior, que pertenece al usuario y pasa la comparación de tamaño y huella. `no_new_archive` indica que aún no se encontró un archivo posterior. Si la cuenta recibe otros mensajes durante el ensayo, confirma el asunto del mensaje de prueba en **Historial en S3**. El comando no imprime asuntos ni cuerpos, no envía mensajes y no activa el disparador.
