# Capacidad y concurrencia del nodo

La sección de Mi nodo es exclusiva del superusuario. No modifica servicios ni ejecuta pruebas de carga.

- Presencia: usuarios únicos observados por SessionManager en los últimos 120/300 segundos; incluye polling, no implica actividad humana ni cubre otros dominios. Sesiones recientes se cuentan separadamente; los registros locales caducan.
- TCP: conexiones establecidas hacia puertos 80/443 del host, no equivalen a usuarios.
- Nginx: stub_status global de la instancia Nginx, incluye todos sus vhosts y la propia consulta.
- FPM: un pool Drive; el máximo se lee del archivo administrado por el instalador, no es el total de todos los pools ni garantiza que la configuración esté cargada.
- MariaDB: servidor compartido según la conexión configurada; no es un contador de usuarios.
- Capacidad validada: requiere prueba de carga controlada; no se infiere de max_connections.

## Habilitación manual privada (administrador Linux)

No publicar endpoints en los vhosts públicos. Verificar que 9086 y 9087 estén libres y revisar todos los includes antes de cambiar configuración. En el pool Drive existente, añadir si no existen:

```ini
pm.status_path = /fpm-status
pm.status_listen = 127.0.0.1:9087
```

El listener de status separado permite consultar incluso cuando el pool está ocupado. Si el pool ya tiene status configurado, adaptar explícitamente; no duplicar directivas. Crear un archivo de configuración Nginx incluido en el contexto http:

```nginx
server {
    listen 127.0.0.1:9086;
    server_name localhost;
    access_log off;
    allow 127.0.0.1;
    deny all;
    location = /nginx-status { stub_status; }
    location = /fpm-status {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /fpm-status;
        fastcgi_pass 127.0.0.1:9087;
    }
    location / { return 404; }
}
```

Validar con el binario y archivo de configuración del servicio php-fpm-drive (consultar systemctl cat), y sudo nginx -t. Sólo tras validar, recargar ambos servicios con autorización. Verificar curl --fail http://127.0.0.1:9086/nginx-status y curl --fail 'http://127.0.0.1:9086/fpm-status?json'. No abrir estos puertos en Security Groups. Los procesos locales de confianza pueden acceder al listener; no es una frontera frente a código local no confiable.

## CloudWatch opcional

Habilitar ARCADECLOUD_NODE_CLOUDWATCH=1 en el entorno PHP-FPM existente, con APCu activo y rol de instancia autorizado únicamente a cloudwatch:GetMetricData. Usa el ID de instancia local y región de su zona estándar, no credenciales de S3. Caché de 300 segundos por instancia de FPM; las consultas pueden generar costos. No añadir permisos administrativos ni claves. Si no hay métricas o permisos, se informa no disponible. Los créditos se muestran como última muestra de cinco minutos, no acumulado histórico.

## Otros dominios y pruebas

Cada aplicación (incluido Campus Vida Plena) necesita instrumentar sus propias sesiones autenticadas con una identidad de aplicación separada; no sumar IDs de diferentes bases de datos. No se incluye modificación a otros repositorios. Para capacidad validada, probar en entorno representativo escalando usuarios virtuales, con límites de errores, p95, RAM, CPU y créditos; no lanzar carga automáticamente en producción.
