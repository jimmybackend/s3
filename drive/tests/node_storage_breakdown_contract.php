<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/System/NodeStorageBreakdownService.php';
use ArcadeCloud\Drive\System\NodeStorageBreakdownService;
$root = sys_get_temp_dir() . '/arcade-storage-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
mkdir($root . '/apps');
mkdir($root . '/apps/.git');
file_put_contents($root . '/apps/data', str_repeat('x', 8192));
file_put_contents($root . '/apps/.git/object', str_repeat('y', 4096));
link($root . '/apps/data', $root . '/apps/alias');
symlink('/etc/passwd', $root . '/apps/external');
try {
    foreach (['' => '', '/var/lib/php/session' => '/var/lib/php/session', '2;/var/lib/php/session' => '/var/lib/php/session', '2;0600;/var/lib/php/session' => '/var/lib/php/session'] as $configured => $expectedDirectory) {
        if (NodeStorageBreakdownService::sessionDirectory($configured) !== $expectedDirectory) {
            throw new RuntimeException('Session directory normalization failed');
        }
    }
    $fallback = NodeStorageBreakdownService::physicalFallback($root);
    if ($fallback['state'] !== 'partial' || $fallback['total_bytes'] !== (int)disk_total_space($root) ||
        $fallback['free_bytes'] === null || $fallback['classified_bytes'] !== null ||
        $fallback['unclassified_bytes'] !== null || $fallback['categories'] !== [] ||
        $fallback['used_bytes'] !== $fallback['total_bytes'] - $fallback['free_bytes']) {
        throw new RuntimeException('Physical fallback must preserve totals without inventing categories');
    }
    $missing = NodeStorageBreakdownService::physicalFallback($root . '/missing');
    if ($missing['state'] !== 'unavailable' || $missing['total_bytes'] !== null) throw new RuntimeException('Invalid filesystem fallback failed');
    $r = NodeStorageBreakdownService::measure($root, [$root . '/apps' => 'apps', $root . '/apps/.git' => 'git']);
    $rows = array_column($r['categories'], null, 'id');
    $expected = (lstat($root . '/apps')['blocks'] + lstat($root . '/apps/data')['blocks']) * 512;
    if ($rows['apps']['measured_bytes'] !== $expected || $rows['apps']['state'] !== 'partial') throw new RuntimeException('Hardlinks or symlink handling failed');
    if ($rows['git']['bytes'] !== (lstat($root . '/apps/.git')['blocks'] + lstat($root . '/apps/.git/object')['blocks']) * 512) throw new RuntimeException('Nested root counted incorrectly');
    if ($rows['database']['bytes'] !== null) throw new RuntimeException('Unknown category not null');
    $limited = NodeStorageBreakdownService::measure($root, [$root . '/apps' => 'apps'], 1);
    if (array_column($limited['categories'], null, 'id')['apps']['state'] !== 'partial') throw new RuntimeException('Entry limit failed');
    $controller = file_get_contents(__DIR__ . '/../src/Http/Controller/NodeStatusController.php');
    $runtime = file_get_contents(__DIR__ . '/../src/System/NodeRuntimeStatusService.php');
    $js = file_get_contents(__DIR__ . '/../js/so-node.js');
    if (!str_contains($runtime, "'storage_breakdown' => \$this->app->session()->isSuperAdmin()") ||
        str_contains(substr($controller, strpos($controller, 'private function publicSnapshot')), 'storage_breakdown') ||
        strpos($js, 'this.storageBreakdownCard(node.storage_breakdown') < strpos($js, 'renderLocal(root, node)')) throw new RuntimeException('Access contract failed');
    echo "Node storage breakdown OK\n";
} finally {
    unlink($root . '/apps/external'); unlink($root . '/apps/alias'); unlink($root . '/apps/data');
    unlink($root . '/apps/.git/object'); rmdir($root . '/apps/.git'); rmdir($root . '/apps'); rmdir($root);
}
