# Respaldo cifrado de mensajes

Este bloque desarrolla y prueba el formato de respaldo por mensaje. El código cifra un EML y recupera su contenido en archivos locales. No consulta buzones, no instala un servicio de segundo plano y no programa tareas productivas.

## Formato y recuperación

El formato ACMAIL v1 utiliza XChaCha20-Poly1305 de sodium para autenticar bloques de hasta 64 KiB. La identidad de 32 bytes del registro se autentica como datos adicionales. El contexto del propietario, la cuenta y el ID de clave se usa para derivar una clave específica de respaldos a partir del archivo de claves protegido ya existente. El proceso no exporta contraseñas IMAP o SMTP, tokens OAuth ni la clave de configuración.

Para recuperar un archivo se necesita el ID de clave registrado al cifrarlo, el propietario, la cuenta y la misma identidad SHA-256. La cuenta y la clave han de coincidir con el manifiesto del respaldo. La restauración exige indicar --key-id. El CLI autentica y sincroniza el contenido antes de publicar la salida. El destino debe ser un nombre nuevo en un directorio local que permita enlaces duros.

La ayuda del programa se obtiene con php drive/bin/mail_cloud_backup_cipher.php --help. La prueba desechable php drive/tests/mail_cloud_phase8_backup.php verifica cifrado y recuperación de varias páginas, aislamiento entre cuentas y claves, detección de truncamiento y rechazo de datos adicionales. La prueba local usa claves sintéticas.

## Respaldos periódicos en Drive

El trabajador opcional de archivado admite respaldos incrementales cifrados de Recibidos y Enviados. El superusuario habilita el guardado en Drive y los respaldos periódicos. Cada usuario opta por cuenta desde Mis cuentas y puede elegir 24 horas, 7 días o 30 días. Primero se recorre el historial en lotes acotados. El intervalo comienza cuando se alcanza el final de cada carpeta. El temporizador se instala apagado y se activa por separado desde el servidor autorizado.

Las copias quedan en Email / Cuenta-ID / Respaldos. Cada nombre `Respaldo-IDENTIDAD-CLAVE.acmail` conserva la identidad hexadecimal y el ID de clave que requiere el CLI de restauración. El propietario y la cuenta se obtienen de la carpeta y los registros de administración de Drive. Conserva las claves anteriores mientras existan copias asociadas, y guarda una copia protegida de esas claves por separado. La tarea comparte el límite de archivo del usuario y no borra mensajes ni copias para liberar espacio.

En un reintento, el trabajador verifica el cifrado, la identidad y los bytes de un objeto S3 previamente escrito antes de completar el catálogo. Conserva el avance por carpeta y UIDVALIDITY. Los informes de ejecución se consultan en systemd.

La recuperación masiva de un buzón completo, una política automática de retención y las pruebas de restauración en la cuenta real siguen pendientes.
