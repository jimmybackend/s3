<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/System/LocalDiskAdmission.php';
use ArcadeCloud\Drive\System\LocalDiskAdmission;
$gib = 1073741824;
if (!LocalDiskAdmission::permits($gib, 2*$gib, 8*$gib)) throw new RuntimeException('Expected safe capacity');
if (LocalDiskAdmission::permits($gib, $gib, 8*$gib)) throw new RuntimeException('Reserve ignored');
if (LocalDiskAdmission::permits(1, 0, 0)) throw new RuntimeException('Unknown capacity accepted');
if (LocalDiskAdmission::mediaBytes(100) <= 200 || LocalDiskAdmission::officeBytes(100) <= 200) throw new RuntimeException('Workspace overhead missing');
try { LocalDiskAdmission::mediaBytes(0); throw new LogicException('Unknown media size accepted'); }
catch (RuntimeException $ex) { if ($ex->getCode() !== 507) throw $ex; }
if (LocalDiskAdmission::federationBytes(100) <= 200) throw new RuntimeException('Federation overhead missing');
if (LocalDiskAdmission::requiredBytes(100, 1) <= 200) throw new RuntimeException('Archive overhead missing');
$root = sys_get_temp_dir() . '/arcade-lease-test-' . bin2hex(random_bytes(8));
mkdir($root, 0700);
try {
    $one = LocalDiskAdmission::acquire($root, LocalDiskAdmission::federationBytes(0));
    try { LocalDiskAdmission::acquire($root, 1); throw new LogicException('Concurrent lease accepted'); }
    catch (RuntimeException $e) { if ($e->getCode() !== 507) throw $e; }
    try { LocalDiskAdmission::acquireMaintenance($root); throw new LogicException('Maintenance accepted during active legacy lease'); }
    catch (RuntimeException $e) { if ($e->getCode() !== 507) throw $e; }
    $one->release();
    $maintenance = LocalDiskAdmission::acquireMaintenance($root);
    try { LocalDiskAdmission::acquire($root, 1); throw new LogicException('Legacy admission accepted during maintenance'); }
    catch (RuntimeException $e) { if ($e->getCode() !== 507) throw $e; }
    $maintenance->release();
    $two = LocalDiskAdmission::acquire($root, 1);
    $two->release();
    unlink($root . '/.arcadecloud-zip-admission.lock');
    symlink('/etc/passwd', $root . '/.arcadecloud-zip-admission.lock');
    try { LocalDiskAdmission::acquire($root, 1); throw new LogicException('Symlink accepted'); }
    catch (RuntimeException $e) { if ($e->getCode() !== 507) throw $e; }
    require_once __DIR__ . '/../src/Http/ZipCapacityNotice.php';
    $html = \ArcadeCloud\Drive\Http\ZipCapacityNotice::html();
    if (!str_contains($html, 'href="https://fastdrive.esforzados.com/"') || str_contains($html, '<script')) throw new RuntimeException('Unsafe capacity notice');
    unlink($root . '/.arcadecloud-zip-admission.lock');
    putenv('ARCADECLOUD_DISK_ADMISSION_LOCK_DIR=' . $root);
    mkdir($root . '/work', 0700);
    $initial = LocalDiskAdmission::snapshot($root);
    if (!$initial['available'] || $initial['active'] !== 0 || $initial['committed_bytes'] !== 0) throw new RuntimeException('Fresh coordination directory must be observable');
    $first = LocalDiskAdmission::acquire($root, 1);
    $second = LocalDiskAdmission::acquire($root . '/work', 2);
    $snapshot = LocalDiskAdmission::snapshot($root);
    if (!$snapshot['available'] || $snapshot['active'] !== 2 || $snapshot['committed_bytes'] !== 3) throw new RuntimeException('Concurrent reservation accounting failed');
    $budget = $snapshot['admissible_bytes'];
    try { LocalDiskAdmission::acquire($root, $budget + 1); throw new LogicException('Overcommit accepted'); }
    catch (RuntimeException $ex) { if ($ex->getCode() !== 507) throw $ex; }
    try { LocalDiskAdmission::acquireMaintenance($root); throw new LogicException('Maintenance accepted during concurrent leases'); }
    catch (RuntimeException $e) { if ($e->getCode() !== 507) throw $e; }
    $first->release();
    $after = LocalDiskAdmission::snapshot($root);
    if ($after['active'] !== 1 || $after['committed_bytes'] !== 2) throw new RuntimeException('Partial release accounting failed');
    $second->release();
    if (LocalDiskAdmission::snapshot($root)['active'] !== 0) throw new RuntimeException('Released reservations remain active');
    $maintenance = LocalDiskAdmission::acquireMaintenance($root);
    try { LocalDiskAdmission::acquire($root . '/work', 1); throw new LogicException('Admission accepted during maintenance'); }
    catch (RuntimeException $e) { if ($e->getCode() !== 507) throw $e; }
    $maintenance->release();
    // Separate PHP process holds a lease while the parent observes and then terminates it.
    $childCode = 'require ' . var_export(__DIR__ . '/../src/System/LocalDiskAdmission.php', true) . '; $lease = \ArcadeCloud\Drive\System\LocalDiskAdmission::acquire(' . var_export($root, true) . ', 123); echo "READY\n"; fflush(STDOUT); sleep(30);';
    $process = proc_open([PHP_BINARY, '-r', $childCode], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot start child');
    try {
        stream_set_timeout($pipes[1], 5);
        if (trim((string)fgets($pipes[1])) !== 'READY') throw new RuntimeException('Child lease not ready');
        $observed = LocalDiskAdmission::snapshot($root);
        if ($observed['active'] !== 1 || $observed['committed_bytes'] !== 123) throw new RuntimeException('Cross-process reservation invisible');
    } finally {
        proc_terminate($process, 9);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($process);
    }
    if (LocalDiskAdmission::snapshot($root)['active'] !== 0) throw new RuntimeException('Dead process lease remains active');
    $again = LocalDiskAdmission::acquire($root, 1);
    $again->release();
    $runtime = file_get_contents(__DIR__ . '/../src/System/NodeRuntimeStatusService.php');
    $controller = file_get_contents(__DIR__ . '/../src/Http/Controller/NodeStatusController.php');
    if (!str_contains($runtime, "'disk_admission' => \$this->app->session()->isSuperAdmin()") || str_contains(substr($controller, strpos($controller, 'private function publicSnapshot')), 'disk_admission')) throw new RuntimeException('Reservation access contract failed');
    putenv('ARCADECLOUD_DISK_ADMISSION_LOCK_DIR');
    foreach (glob($root . '/.disk-*') ?: [] as $path) unlink($path);
    rmdir($root . '/work');
    echo "ZIP admission OK\n";
} finally {
    @unlink($root . '/.arcadecloud-zip-admission.lock'); rmdir($root);
}
