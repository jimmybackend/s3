<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/System/ZipWorkDirectory.php';
use ArcadeCloud\Drive\System\ZipWorkDirectory;
function verifyZipWork(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
if (!function_exists('posix_geteuid') || posix_geteuid() === 0) throw new RuntimeException('Run workspace test as non-root');
$base = sys_get_temp_dir() . '/zip-work-test-' . bin2hex(random_bytes(8));
mkdir($base, 0700);
function ageZipWork(string $path): void {
    $old = time() - 90000;
    foreach (glob($path . '/drive_*') ?: [] as $file) touch($file, $old);
    touch($path . '/.lease', $old);
    touch($path, $old);
}
try {
    $active = ZipWorkDirectory::create($base);
    $file = $active->path . '/drive_s3_' . str_repeat('a', 32);
    file_put_contents($file, 'active');
    ageZipWork($active->path);
    verifyZipWork(ZipWorkDirectory::activeSnapshot($base)['active'] === 1, 'active ZIP counted once');
    $r = ZipWorkDirectory::reap($base);
    verifyZipWork($r['available'] && $r['removed_files'] === 0 && is_file($file), 'old but active workspace preserved');
    $active->cleanup();
    verifyZipWork(ZipWorkDirectory::activeSnapshot($base)['active'] === 0, 'released ZIP excluded');
    verifyZipWork(!is_dir($active->path), 'normal cleanup removes workspace');
    $active->cleanup();
    $legacy = $base . '/drive_s3_' . str_repeat('b', 32);
    file_put_contents($legacy, 'legacy');
    touch($legacy, time()-90000);
    // Kill a separate process to simulate abrupt browser/backend termination.
    $code = 'require ' . var_export(__DIR__ . '/../src/System/ZipWorkDirectory.php', true)
        . '; $w = \ArcadeCloud\Drive\System\ZipWorkDirectory::create(' . var_export($base, true)
        . '); file_put_contents($w->path . "/drive_s3_" . str_repeat("c",32), "orphan"); echo $w->path . "\n"; fflush(STDOUT); sleep(30);';
    $proc = proc_open([PHP_BINARY, '-r', $code], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    verifyZipWork(is_resource($proc), 'child created');
    try {
        stream_set_timeout($pipes[1], 5);
        $path = trim((string)fgets($pipes[1]));
        verifyZipWork(str_starts_with($path, $base . '/') && is_dir($path), 'child workspace ready');
        ageZipWork($path);
        verifyZipWork(ZipWorkDirectory::reap($base)['removed_files'] === 0, 'separate active child protected');
    } finally {
        proc_terminate($proc, 9);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($proc);
    }
    $r = ZipWorkDirectory::reap($base);
    verifyZipWork($r['removed_files'] === 1 && $r['logical_bytes'] === 6 && $r['workspaces'] === 1 && !is_dir($path), 'dead child workspace physically removed');
    verifyZipWork(is_file($legacy), 'legacy files never touched');
    $unknown = ZipWorkDirectory::create($base);
    $outside = $base . '/outside.txt'; file_put_contents($outside, 'preserve');
    symlink($outside, $unknown->path . '/drive_s3_' . str_repeat('d',32));
    $unknown->cleanup();
    verifyZipWork(is_dir($unknown->path) && file_get_contents($outside) === 'preserve', 'symlink and external file preserved');
    $fed = ZipWorkDirectory::create($base, 'federation');
    $part = $fed->federationFile('range'); file_put_contents($part, 'part');
    $assembled = $fed->federationFile('multisource'); file_put_contents($assembled, 'whole');
    $old = time() - 90000;
    foreach ([$part, $assembled, $fed->path . '/.lease', $fed->path] as $p) touch($p, $old);
    verifyZipWork(ZipWorkDirectory::reap($base, 'federation')['removed_files'] === 0, 'active Federation workspace protected');
    verifyZipWork(ZipWorkDirectory::activeSnapshot($base, 'federation')['active'] === 1, 'multiple segments count one operation');
    $fed->cleanup();
    verifyZipWork(!is_dir($fed->path), 'Federation normal cleanup');
    $code = 'require ' . var_export(__DIR__ . '/../src/System/ZipWorkDirectory.php', true)
        . '; $w = \ArcadeCloud\Drive\System\ZipWorkDirectory::create(' . var_export($base, true)
        . ', "federation"); file_put_contents($w->federationFile("range"), "part"); file_put_contents($w->federationFile("multisource"), "whole"); echo $w->path . "\n"; fflush(STDOUT); sleep(30);';
    $proc = proc_open([PHP_BINARY, '-r', $code], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes);
    verifyZipWork(is_resource($proc), 'Federation child created');
    try {
        stream_set_timeout($pipes[1], 5);
        $path = trim((string)fgets($pipes[1]));
        verifyZipWork(str_starts_with($path, $base . '/') && is_dir($path), 'Federation child ready');
        foreach (glob($path . '/arcadecloud-*') ?: [] as $p) touch($p, $old);
        touch($path . '/.lease', $old); touch($path, $old);
        verifyZipWork(ZipWorkDirectory::reap($base, 'federation')['removed_files'] === 0, 'active Federation child protected');
    } finally {
        proc_terminate($proc, 9);
        foreach ($pipes as $pipe) fclose($pipe);
        proc_close($proc);
    }
    $r = ZipWorkDirectory::reap($base, 'federation');
    verifyZipWork($r['removed_files'] === 2 && $r['logical_bytes'] === 9 && !is_dir($path), 'Federation orphan parts and assembled removed');
    echo "ZIP_WORK_DIRECTORY_OK\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $p = $f->getPathname(); if ($f->isLink() || !$f->isDir()) unlink($p); else rmdir($p); }
    rmdir($base);
}
