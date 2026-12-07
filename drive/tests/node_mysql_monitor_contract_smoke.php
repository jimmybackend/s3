<?php
declare(strict_types=1);

// Static contract for the existing Web OS node monitor. No DB/S3 access needed.
$root = dirname(__DIR__);
$service = file_get_contents($root . '/src/System/NodeRuntimeStatusService.php');
$js = file_get_contents($root . '/js/so-node.js');
$controller = file_get_contents($root . '/src/Http/Controller/NodeStatusController.php');
foreach ([
    'Max_used_connections', 'innodb_buffer_pool_size', 'key_buffer_size',
    'Created_tmp_disk_tables', 'peak_connections_percent', 'max_used_connections',
] as $field) {
    if (!str_contains((string)$service, $field)) {
        throw new RuntimeException('Falta diagnóstico MySQL: ' . $field);
    }
}
foreach (['Conexiones libres ahora', 'Pico desde arranque', 'Memoria procesos MariaDB/MySQL'] as $label) {
    if (!str_contains((string)$js, $label)) {
        throw new RuntimeException('Falta indicador de Mi nodo: ' . $label);
    }
}
if (!str_contains((string)$controller, 'if (!$this->app->session()->isSuperAdmin())')
    || !str_contains((string)$controller, '$local = $this->publicSnapshot($local);')) {
    throw new RuntimeException('Las métricas privadas deben permanecer sólo para superadmin.');
}
echo "OK: diagnóstico MySQL del nodo y límites de acceso presentes.\n";

$source = file_get_contents($root . '/so.php');
foreach (['ArcadeCloud Storage', '1 TB', 'Sin límite fijo', 'Capacidad de referencia informativa'] as $label) {
    if (!str_contains((string)$source, $label)) throw new RuntimeException('Falta política de almacenamiento: ' . $label);
}
foreach (['resources.vcpu ?? node.vcpu', 'memory.total ?? node.memory_total', 'disk.total ?? node.disk_total', 'resources.load_average ?? node.load_average'] as $expression) {
    if (!str_contains((string)$js, $expression)) throw new RuntimeException('Falta lectura de métrica pública: ' . $expression);
}
if (!str_contains((string)$controller, 'Sólo el superusuario puede programar mantenimiento.')
    || !str_contains((string)$controller, 'HTTP_X_SERVER_ADMIN_CSRF')) {
    throw new RuntimeException('Se perdió la protección del mantenimiento.');
}
echo "OK: resumen público y política de almacenamiento, mantenimiento protegido.\n";

$cloudCard = strpos((string)$source, '<span>Disco Cloud</span><strong>1 TB</strong>');
$osDiskCard = strpos((string)$source, '<span>Disco del SO total</span><strong data-node-field="disk_total">');
if ($cloudCard === false || $osDiskCard === false || $cloudCard >= $osDiskCard
    || !str_contains((string)$source, '<span>Disco del SO usado</span>')
    || !str_contains((string)$source, '<span>Disco del SO libre</span>')) {
    throw new RuntimeException('El resumen debe separar el almacenamiento Cloud del disco del SO.');
}
echo "OK: capacidad Cloud antes del disco local, sin alterar sus métricas.\n";
