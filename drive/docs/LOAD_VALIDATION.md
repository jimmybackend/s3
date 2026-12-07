# Fase 12 — validación de carga controlada

## Herramienta aislada
drive/tests/load/load_ladder.py sólo acepta puerto 1024–65535, loopback fijo,
ruta sintética fija y cabecera de identificación de fixture. No acepta URL,
credenciales, redirecciones ni dominios reales. GET, máximo un request en vuelo
por usuario, aproximadamente uno por segundo, timeout 2s, máximo 30s por etapa,
parada ante primer error observado y sin ascenso si p95 >500ms. La prueba unitaria
crea un HTTP server efímero en localhost, ejecuta 5 y 10 usuarios, comprueba
rechazos y percentiles. No certifica capacidad PHP/FPM/DB. Ejecutar:
python3 drive/tests/load/test_load_ladder.py

## Protocolo real pendiente de autorización
Entorno aislado representativo, datos y cuentas sintéticas, bucket de prueba,
sin Bedrock/Polly/Transcribe ni servicios pagados salvo aprobación específica.
No exponer endpoints de diagnóstico. Comparar micro y small con mismo código,
dataset, configuración documentada y generador separado; medir baseline 5min,
calentamiento 2min, etapas 5/10/25/50/100 usuarios virtuales durante 10min cada
una, recuperación 5min entre etapas. 200 sólo con aprobación independiente.
Mezcla representativa de navegación, listados, búsquedas, descargas pequeñas
y subidas sintéticas directas; separar ZIP/Federation/Office y pruebas de escrituras.
No usar fixture como prueba de aplicación real.

Criterios iniciales ajustables antes del ensayo: p95 <=500ms para lectura ligera,
errores <1%, cero errores de integridad o autorización, RAM disponible >15%,
disco utilizado <80%, FPM sin cola sostenida, DB <80% conexiones, sin OOM ni
swap sostenido, créditos CPU sin agotamiento. Registrar throughput, p50/p95/p99,
errores por clase, CPU por intervalo, RAM y swap, FPM busy/queue, MariaDB
threads, espacio libre/reservado, créditos y costos. Si hay métrica esencial
desconocida, resultado inconcluso; no afirmar capacidad. Abortar ante OOM,
corrupción, error de autorización, RAM disponible <=8%, disco >=90%, errores
>=1% sostenidos o latencia fuera de umbral sostenida. No lanzar etapas mayores
tras incumplimiento. Recuperación debe comprobar ausencia de tareas activas,
limpieza segura de datos sintéticos y retorno a baseline.

## Evidencia de aceptación
Por etapa guardar fecha UTC, commit, instancia/tipo, volumen, versión y pool,
mezcla de operaciones, duración, VUs, requests, errores, latencias, máximos de
recursos, cobertura de muestras y resultado. Capacidad validada = mayor etapa
que cumple todas las condiciones, sólo para entorno/carga medidos. No actualizar
validated_users en Mi nodo sin evidencia y revisión. Los datos del timer de 5min
no bastan para capturar picos de pruebas: medir localmente con cadencia adecuada.
No se ejecuta carga en AWS ni se amplían instancias mediante CI.
