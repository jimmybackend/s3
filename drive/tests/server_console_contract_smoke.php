<?php
declare(strict_types=1);

$root = dirname(__DIR__);

$files = [
    'ec2' => $root . '/ec2.php',
    'endpoint' => $root . '/server-console.php',
    'controller' => $root . '/src/Http/Controller/ServerConsoleController.php',
    'service' => $root . '/src/Admin/ServerConsoleService.php',
    'helper_client' => $root . '/src/Admin/PrivilegedServerHelper.php',
    'helper' => $root . '/bin/arcadecloud-drive-admin-helper.php',
    'web_os' => $root . '/so.php',
    'web_os_terminal' => $root . '/js/so-terminal.js',
];

foreach ($files as $name => $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "Falta archivo de contrato: {$name}\n");
        exit(1);
    }
    $files[$name] = (string)file_get_contents($path);
}

$requiredCommands = [
    'help',
    'clear',
    'pwd',
    'ls -lah',
    'git status',
    'git log -10 --oneline',
    'du -sh .',
    'uname -a',
    'free -h',
    'df -h',
    'uptime',
    'ps aux --sort=-%mem',
    'systemctl status nginx',
    'systemctl status php-fpm-drive',
    'arcadecloud services',
    'arcadecloud timers',
    'systemctl status arcadecloud-media-worker',
    'media tools',
    'logs drive',
    'logs nginx',
    'logs federation',
    'logs polly',
    'logs transcribe',
    'logs drop',
    'logs media',
    'memory-clear',
];

foreach ($requiredCommands as $command) {
    if (!str_contains($files['service'], "'{$command}'")) {
        fwrite(STDERR, "Falta comando permitido: {$command}\n");
        exit(1);
    }
}

$contracts = [
    [$files['controller'], 'isSuperAdmin()', 'control superadmin'],
    [$files['controller'], "session->get('csrf'", 'CSRF'],
    [$files['service'], 'password_verify', 'revalidación memory-clear'],
    [$files['service'], "if (\$command === 'help')", 'help local'],
    [$files['service'], "'client_action' => 'clear'", 'clear local'],
    [$files['helper_client'], "version'] ?? 0) >= 11", 'helper v11'],
    [$files['helper_client'], "run(['server-console', \$commandId])", 'ID interno helper'],
    [$files['helper'], "'version' => 22", 'helper versión 22'],
    [$files['helper'], "'repo-pwd'", 'pwd local'],
    [$files['helper'], "'repo-status'", 'git status local'],
    [$files['helper'], "'arcadecloud-services'", 'servicios locales'],
    [$files['helper'], "'arcadecloud-timers'", 'timers locales'],
    [$files['helper'], "'logs-federation'", 'logs federation'],
    [$files['helper'], "'media-worker-status'", 'estado worker multimedia'],
    [$files['helper'], "'media-tools'", 'herramientas multimedia'],
    [$files['helper'], "'logs-media'", 'logs multimedia'],
    [$files['helper'], "'memory-clear'", 'drop caches allowlisted'],
    [$files['helper'], "'disk-clean'", 'limpieza de disco allowlisted'],
    [$files['helper'], "'disk_cleanup' => true", 'capacidad de limpieza de disco'],
    [$files['helper'], 'cleanupDiskSafely()', 'limpieza de disco encapsulada'],
    [$files['helper'], "'disk_cleanup_preserves_work_files' => true", 'helper conserva temporales de aplicación'],
    [$files['helper_client'], "version'] ?? 0) >= 22", 'rechaza helper anterior para disk-clean'],
    [$files['helper'], 'measuredRootFreeDelta', 'separa variación física de tamaño lógico'],
    [$files['helper'], "'/var/log/nginx'", 'sólo directorio nginx conocido'],
    [$files['helper'], "'/var/log/php-fpm-drive'", 'sólo directorio php-fpm conocido'],
    [$files['helper'], "'--vacuum-time=14d'", 'journal sólo archivado antiguo'],
    [$files['helper'], "'--vacuum-size=128M'", 'journal con cota segura'],
    [$files['helper'], "safe.directory=", 'git safe directory local'],
    [$files['helper'], "['bypass_shell' => true]", 'bypass shell'],
    [$files['helper'], '/proc/sys/vm/drop_caches', 'drop_caches'],
    [$files['helper'], '/var/log/php-fpm-drive/error.log', 'log php-fpm local'],
    [$files['helper'], '/var/log/nginx/error.log', 'log nginx local'],
    [$files['ec2'], '$isServerConsoleSuperAdmin', 'visibilidad superadmin'],
    [$files['ec2'], 'data-console-command="clear"', 'botón clear'],
    [$files['ec2'], 'data-console-command="git status"', 'botón git status'],
    [$files['ec2'], 'data-console-command="arcadecloud timers"', 'botón timers'],
    [$files['ec2'], 'data-console-command="logs federation"', 'botón logs federation'],
    [$files['ec2'], 'data-console-command="systemctl status arcadecloud-media-worker"', 'botón media worker'],
    [$files['ec2'], 'data-console-command="media tools"', 'botón FFmpeg/FFprobe'],
    [$files['ec2'], 'data-console-command="logs media"', 'botón logs multimedia'],
    [$files['endpoint'], 'personal_aws_bootstrap.php', 'bootstrap sin DB'],
    [$files['web_os'], 'id="terminalWindow"', 'ventana terminal en Web OS'],
    [$files['web_os'], 'ARCADECLOUD_OS_SERVER_CONSOLE', 'configuración terminal Web OS'],
    [$files['web_os'], "if (\$isSuperAdmin):", 'visibilidad terminal Web OS sólo superadmin'],
    [$files['web_os_terminal'], "endpoint", 'Web OS reutiliza endpoint restringido'],
    [$files['web_os_terminal'], "body.append('csrf'", 'Web OS envía CSRF'],
    [$files['web_os_terminal'], "command === 'memory-clear'", 'Web OS revalida mantenimiento sensible'],
];

foreach ($contracts as [$haystack, $needle, $label]) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Contrato ausente: {$label}\n");
        exit(1);
    }
}

if (
    str_contains($files['helper'], '$argv[2] ??')
    && !str_contains($files['helper'], 'runServerConsoleCommand($commandId, $appRoot)')
) {
    fwrite(STDERR, "El comando web no está encapsulado por la lista blanca local.\n");
    exit(1);
}

foreach (['shell_exec', 'exec', 'system', 'passthru', 'popen'] as $forbidden) {
    // Match complete callable names (and whitespace), not curl_exec/proc_* suffixes.
    $pattern = '/(?<![A-Za-z0-9_])' . preg_quote($forbidden, '/') . '\s*\(/i';
    if (preg_match($pattern, $files['helper']) === 1) {
        fwrite(STDERR, "Helper contiene ejecución de shell prohibida: {$forbidden}\n");
        exit(1);
    }
    if (preg_match($pattern, $files['web_os_terminal']) === 1) {
        fwrite(STDERR, "Terminal Web OS contiene ejecución local prohibida: {$forbidden}\n");
        exit(1);
    }
}

$shellPattern = '/(?<![A-Za-z0-9_])(?:shell_exec|exec|system|passthru|popen)\s*\(/i';
if (preg_match($shellPattern, 'curl_exec($curl);') !== 0
    || preg_match($shellPattern, '\exec ("id");') !== 1
    || preg_match($shellPattern, 'shell_exec("id");') !== 1) {
    throw new RuntimeException('La detección de llamadas shell no cumple su contrato.');
}
// Exercise only pure measurement logic; never execute root commands or cleanup.
require_once $root . '/bin/arcadecloud-drive-admin-helper.php';
$measure = new ReflectionMethod(ArcadeCloudDriveAdminHelper::class, 'measuredRootFreeDelta');
foreach ([[100.0, 200.0, 100], [200.0, 100.0, -100], [100.0, 100.0, 0], [false, 100.0, null]] as [$before, $after, $expected]) {
    if ($measure->invoke(null, $before, $after) !== $expected) throw new RuntimeException('Medición incorrecta');
}
$start = strpos($files['helper'], 'private function cleanupDiskSafely()');
$end = strpos($files['helper'], 'private static function measuredRootFreeDelta', $start);
$cleanup = substr($files['helper'], $start, $end - $start);
foreach (['glob(', 'sys_get_temp_dir()', 'cleanupOldFilesInDirectory('] as $unsafe) {
    if (str_contains($cleanup, $unsafe)) throw new RuntimeException('Helper root recorre temporales de aplicación');
}
echo "SERVER_CONSOLE_CONTRACT_OK\n";
