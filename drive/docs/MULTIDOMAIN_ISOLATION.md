# Fase 10 — convivencia multidominio

## Evidencia y alcance
El instalador drive/bin/install_arcadecloud_server.sh conserva un pool Drive existente compatible en 127.0.0.1:9075. Para instalaciones nuevas configura ondemand, max_children=12, idle timeout 20s y max_requests=500. No demuestra que producción tenga estos valores. El repositorio Campus no devolvió coincidencias nginx en la búsqueda; no se inventan sus rutas. Chat y Campus no tienen pool confirmado. FastDrive y Office conservan su arquitectura de nodo separado. No se modifica ningún otro repositorio ni configuración activa.

## Inventario previo a cambios
En terminal autorizada, consultar systemctl list-units --type=service, ss -ltnp, configuración efectiva Nginx mediante nginx -T, configuración FPM efectiva mediante su binario y archivo obtenidos de systemctl cat. Revisar localmente: pueden contener secretos, rutas e IP; no publicar salida completa. Registrar sólo nombre del dominio, servicio, socket/puerto, UID/GID, modo pm, max_children, RSS/PSS observado, tamaño máximo de petición, timeouts, volumen temporal, base de datos y estado de verificación. Confirmar IPv4/IPv6, certificados y rutas sin alterar DNS ni CloudFront.

## Diseño objetivo, no configuración ejecutada
- Nginx frontal compartido, vhosts separados y host canónico validado; conservar TLS, proxy y redirecciones existentes.
- Pool FPM por aplicación con UID, socket privado, credenciales, sesiones y directorios temporales separados cuando resulte viable. No cambiar 9075 de Drive. No asignar puertos a Chat/Campus hasta inventario.
- Limitar el conjunto de pools por presupuesto real de RAM, no copiar max_children=12 a cada aplicación. Estimar PSS p95 por worker y reservar SO, Nginx, MariaDB y margen; validar con pruebas de carga. No usar suma de RSS como memoria física exacta.
- MariaDB: usuarios y permisos por aplicación, sin conceder privilegios nuevos; medir conexiones compartidas. S3: mantener flujos directos y autorizaciones existentes.
- Aplicar límites por dominio sólo tras medir solicitudes legítimas; no imponer límites globales que rompan cargas, sesiones o APIs. No mover multimedia/Office al nodo pequeño.
- Métricas por pool con endpoint privado; no exponer status FPM público ni asumir que loopback es frontera contra código local no confiable. Presencia por aplicación con identidades separadas; no sumar IDs de BD distintas.

## Aceptación y reversión
Guardar respaldo de configuraciones con permisos privados, verificar sintaxis Nginx/FPM, probar login, subida/descarga, Campus, Chat, TLS y rutas IPv6 en entorno controlado. Autorizar recargas por separado, mantener rollback probado. No ejecutar carga en producción sin autorización. El monitor actual sólo inventaría el archivo fijo de Drive y muestra desconocido para los demás; no certifica routing ni aislamiento.
