# Respaldo cifrado de mensajes

Este bloque desarrolla y prueba el formato de respaldo por mensaje. El código cifra un EML y recupera su contenido en archivos locales. No consulta buzones, no instala un servicio de segundo plano y no programa tareas productivas.

## Formato y recuperación

El formato ACMAIL v1 utiliza XChaCha20-Poly1305 de sodium para autenticar bloques de hasta 64 KiB. La identidad de 32 bytes del registro se autentica como datos adicionales. El contexto del propietario, la cuenta y el ID de clave se usa para derivar una clave específica de respaldos a partir del archivo de claves protegido ya existente. El proceso no exporta contraseñas IMAP o SMTP, tokens OAuth ni la clave de configuración.

Para recuperar un archivo se necesita el ID de clave registrado al cifrarlo, el propietario, la cuenta y la misma identidad SHA-256. La cuenta y la clave han de coincidir con el manifiesto del respaldo. La restauración exige indicar --key-id. El CLI autentica y sincroniza el contenido antes de publicar la salida. El destino debe ser un nombre nuevo en un directorio local que permita enlaces duros.

La ayuda del programa se obtiene con php drive/bin/mail_cloud_backup_cipher.php --help. La prueba desechable php drive/tests/mail_cloud_phase8_backup.php verifica cifrado y recuperación de varias páginas, aislamiento entre cuentas y claves, detección de truncamiento y rechazo de datos adicionales. La prueba local usa claves sintéticas.

## Integración pendiente

El trabajador programado debe persistir el UIDVALIDITY, el cursor por carpeta y el ID de clave para cada parte respaldada. Debe conservar su punto de avance después de la confirmación de cada archivo y ejecutar lotes acotados bajo la misma exclusión de Mail Runtime. Los períodos autorizables por cuenta siguen siendo 24, 168 y 720 horas. Las tareas deben indicar progreso, cuota agotada, reintentos y resultado de reconciliación. El registro o manifiesto debe conservar los datos de identidad y la ruta a cada archivo cifrado.

Integrar los destinos Respaldos, tareas de Drive y verificación de restauración antes de activar el respaldo. Conservar claves anteriores mientras tengan archivos de respaldo referenciados. El guardado manual del PR #686 usa su propia ruta de archivo y sigue separado del respaldo programado. La producción no está desplegada ni habilitada.
