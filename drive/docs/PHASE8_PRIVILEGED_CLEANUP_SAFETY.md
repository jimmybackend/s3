# Fase 8 — seguridad del helper privilegiado

Base: main 8102ff6cf595. Complementa INFRASTRUCTURE_OPTIMIZATION_ROADMAP.md; incorporar a su historial tras reconciliar #641.

- El helper v22 conserva temporales ZIP, Federation, documentos y cachés de aplicación. El root no puede probar inactividad en distintos UID/namespaces. La eliminación antigua por antigüedad queda suspendida, no sustituida por un borrado indiscriminado.
- Mantiene rotación archivada existente y journal; separa tamaño lógico retirado de variación neta del volumen raíz, incluyendo delta negativo y lectura desconocida. No atribuye delta a otras categorías.
- El cliente exige v22 y capacidad explícita tanto para cola como para consola disk-clean. El helper instalado previamente requiere actualización; no ejecutar limpieza hasta verificarlo. No se ejecutó ningún comando root, ni se modificó AWS.
- Pruebas estáticas y de medición pura en server_console_contract_smoke.php. CI pendiente. Siguiente: reaper no privilegiado con coordinación verificable, cuotas de caché sin borrar presupuesto IA, validar instalación y política de logs. No se da por concluida la fase 8.

CI inicial: 9/10 workflows aprobados; Office Gateway exigía literalmente v21. Se cambia exclusivamente a versión mínima 21, manteniendo todas las verificaciones de acciones permitidas y prohibidas. Nueva CI pendiente.
