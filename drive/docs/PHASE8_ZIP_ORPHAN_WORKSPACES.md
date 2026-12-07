# Fase 8 — espacios temporales ZIP coordinados

Base: main 7c565b695678. Complemento de INFRASTRUCTURE_OPTIMIZATION_ROADMAP.md, independiente de #645.

- Nuevas operaciones ZIP usan directorios privados por UID y operación, aleatorios, modo 0700. Lease por operación se conserva hasta terminar la respuesta; limpieza normal bajo el mismo lease. No depende sólo de mtime.
- Reaper no privilegiado, invocado por mantenimiento autorizado después de helper seguro v22 y mientras conserva el lease de mantenimiento. Sólo examina espacios del protocolo nuevo, con lease existente, no bloqueado y antigüedad mínima 24h en directorio, lease y archivos. No sigue enlaces ni borra archivos desconocidos; no procesa archivos históricos de /tmp. Límite 1024 entradas/250ms, 32 espacios por intervención y 1010 entradas por espacio; escaneo parcial informado. El tiempo es presupuesto de exploración, no garantía de latencia de syscall. No elimina locks globales. Si un espacio incompleto carece de lease válido se conserva.
- Mide bytes lógicos retirados separadamente de la medición física del helper (que ocurre antes de este reaper). Mi nodo clasifica nuevo directorio como ZIP. No se toca S3, Federation, Office, cachés ni otros UID. Falta migrar productores Federation y verificar namespace/UID real; el helper v22 debe estar instalado. No ejecutado en producción.
- Pruebas aisladas con proceso separado y SIGKILL, protección de operación activa antigua, symlink y archivo legado. CI pendiente. Incorporar al historial maestro tras reconciliar #645.
