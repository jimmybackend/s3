# Recolector autónomo de presión — activación manual

No se instala mediante el actualizador ni se activa automáticamente. El servicio
oneshot usa exclusivamente mediciones locales, IMDSv2 para identificar la instancia
y status FPM/Nginx loopback. No usa el SDK ni CloudWatch. No abre conexión MariaDB:
las muestras autónomas dejan esa métrica en null; las web pueden medirla. Para
obtener una serie continua de BD habrá que integrar un lector de BD con permisos
mínimos y timeout comprobado. La falta de muestras no implica inactividad.

Antes de instalar, comprobar el usuario efectivo del pool Drive, el PHP CLI,
ruta de despliegue, espacio libre, configuración ARCADECLOUD_NODE_HISTORY_DIR
y ARCADECLOUD_DISK_ADMISSION_LOCK_DIR efectiva en PHP-FPM y CLI, y namespace.
No activar si web y CLI no comparten el mismo directorio privado y UID.
Si se utiliza un directorio personalizado, adaptar ReadWritePaths y ambos
entornos explícitamente. PrivateTmp=false es deliberado: no se presume que
PHP-FPM comparte /tmp; verificarlo antes de interpretar reservas.

Con autorización del administrador, copiar las plantillas de
drive/deploy/node-pressure/ a /etc/systemd/system, reemplazando
ARCADECLOUD_RUN_USER por el usuario no-root verificado y adaptando la ruta de
despliegue si procede. Crear /var/lib/arcadecloud-node-history con modo 0700
y propietario de ese usuario (no cambiar propietarios de directorios existentes
sin verificar). Si ya hay historial temporal, se conserva intacto, no se migra
automáticamente. El servicio no necesita claves AWS adicionales.

Validar systemd-analyze verify sobre las unidades instaladas; daemon-reload,
ejecutar una vez systemctl start arcadecloud-node-pressure.service, comprobar
journal y Mi nodo, y únicamente después habilitar el timer con
systemctl enable --now arcadecloud-node-pressure.timer. Para desactivar:
systemctl disable --now arcadecloud-node-pressure.timer. No borrar historial.

Cadencia cinco minutos calendario, timeout 20s, PHP memory_limit 64M (no es
límite RSS), prioridad baja; mismos límites de retención y lock del historial.
Muestras web y timer comparten intervalo mínimo de 300s; no se garantiza una
muestra de cada origen por intervalo. Los conteos de origen sólo describen
muestras conservadas, no estado del timer. Sin prueba en EC2 todavía.
