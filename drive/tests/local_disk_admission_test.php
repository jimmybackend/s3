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
    $one->release();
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
    $first = LocalDiskAdmission::acquire($root, 1);
    $second = LocalDiskAdmission::acquire($root . '/work', 2);
    $snapshot = LocalDiskAdmission::snapshot($root);
    if (!$snapshot['available'] || $snapshot['active'] !== 2 || $snapshot['committed_bytes'] !== 3) throw new RuntimeException('Concurrent reservation accounting failed');
    $first->release(); $second->release();
    if (LocalDiskAdmission::snapshot($root)['active'] !== 0) throw new RuntimeException('Released reservations remain active');
    putenv('ARCADECLOUD_DISK_ADMISSION_LOCK_DIR');
    foreach (glob($root . '/.disk-*') ?: [] as $path) unlink($path);
    rmdir($root . '/work');
    echo "ZIP admission OK\n";
} finally {
    @unlink($root . '/.arcadecloud-zip-admission.lock'); rmdir($root);
}
