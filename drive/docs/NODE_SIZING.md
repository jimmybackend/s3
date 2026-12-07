# Fase 11 — dimensionamiento técnico y económico

Fecha de referencia: 2026-12-07. Escenario Linux On-Demand us-east-1, 730 h/mes, sin descuentos, impuestos ni créditos. Región/tipo/volumen reales del nodo pequeño pendientes de comprobación; los datos facilitados (t3.micro, ~913 MiB RAM visible, 1 GiB swap, filesystem ~7.93 GiB) no son medición independiente. No se deduce tamaño EBS del filesystem.

## Tarifas y escenarios
Fuentes: https://aws.amazon.com/ec2/instance-types/t3/ ; https://aws.amazon.com/ec2/pricing/on-demand/ ; https://aws.amazon.com/ebs/general-purpose/ ; https://aws.amazon.com/ebs/pricing/ . Verificar nuevamente antes de ejecutar.
t3.micro: 2 vCPU, 1 GiB, 10% baseline/vCPU, 12 credits/h, USD 0.0104/h = 7.592/mes.
t3.small: 2 vCPU, 2 GiB, 20% baseline/vCPU, 24 credits/h, USD 0.0208/h = 15.184/mes.
gp3: USD 0.08/GiB-mes de referencia, 3000 IOPS y 125 MiB/s base incluidos.
Ejemplo exclusivamente si origen es 8 GiB gp3:
- micro + 8 GiB: 8.232 USD/mes.
- small + 15 GiB: 16.384 USD/mes; incremento 8.152.
- small + 20 GiB: 16.784 USD/mes; incremento 8.552.
No incluye IPv4 pública, snapshots, S3, RDS, transferencia, CloudFront, créditos excedentes T3 Unlimited, impuestos. El almacenamiento se factura incluso con instancia apagada. No asumir elegibilidad Free Tier.
FastDrive c7i.xlarge (tipo/precio facilitado por propietario, pendiente de verificación): escenario 0.1785 USD/h, 30/60/120 horas = 5.355/10.71/21.42 USD sólo cómputo; sin cambiar política de encendido/apagado.

## Presupuesto inicial RAM, no configuración aplicada
Para t3.small nominal 2048 MiB: SO y agentes 400, Nginx 80, MariaDB local 350 (si realmente local), Drive FPM 400, Chat FPM 200, Campus FPM 200, margen 418. Son objetivos de planificación, no mediciones ni límites cgroup. MemTotal efectivo puede ser inferior; recalcular con memoria visible. Si DB remota, no reasignar automáticamente margen. Medir PSS p95 de workers bajo solicitudes representativas, separar memoria compartida y base de cada master, calcular máximo agregado por presupuesto; no imponer valores de pm.max_children sin inventario efectivo y ensayo. Evitar swap sostenido. No configurar límites de PHP por esta tabla.

## Decisión y aceptación
Preferir small + 20 GiB gp3 si se confirma presión de memoria/almacenamiento o demanda multidominio y presupuesto aprobado; 15 GiB alternativa. Antes: comprobar instancia, volumen raíz, filesystem, backups restaurables, créditos CPU, métricas RAM, swap, OOM, FPM, DB y reservas durante siete días con cobertura real. Historial timer opcional no instalado; no usar ausencia como cero. Revisar costos reales del mes en Cost Explorer y restricciones de créditos. Propuesta de disparadores: RAM >=85% repetida y cola FPM o swap/OOM; disco >=80% sostenido o espacio admisible insuficiente para operaciones legítimas. No son autorización automática; un OOM requiere diagnóstico inmediato. Si cuello de botella CPU sostenido, evaluar familia no burstable, no suponer small resuelve todo. Mantener FastDrive para trabajo pesado.

## Cambio futuro, sólo previa aprobación expresa
Verificar compatibilidad de instancia, IP elástica, impacto de stop/start y ventana de mantenimiento. Respaldar y comprobar restauración; capturar configuración y estado. Cambiar tipo con instancia detenida, iniciar y verificar aplicaciones. Para EBS: identificar volumen y filesystem reales, ampliar capacidad autorizada, extender partición/filesystem con herramienta correspondiente, comprobar df/lsblk. EBS no se reduce in situ: rollback de tipo y rollback de volumen son procedimientos distintos; restaurar snapshot en volumen nuevo si necesario. No ejecutar comandos de cambio desde este documento. Fase 12: carga controlada fuera de producción, comparación antes/después, criterios de error/latencia y stop.
