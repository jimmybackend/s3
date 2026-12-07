<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Media/ThumbnailCacheBudget.php';
use ArcadeCloud\Drive\Media\ThumbnailCacheBudget;

$root = sys_get_temp_dir() . '/thumb-budget-test-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
function checkCache(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); }
function entry(string $root, string $name): string {
    $hash = hash('sha256', $name);
    $dir = $root . '/1/' . substr($hash, 0, 2);
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    return $dir . '/' . $hash . '.jpg';
}
function storeEntry(ThumbnailCacheBudget $budget, string $path, string $bytes): bool {
    $h = fopen($path . '.lock', 'c+');
    flock($h, LOCK_EX);
    try { return $budget->write($path, $bytes); } finally { fclose($h); }
}
try {
    $budget = new ThumbnailCacheBudget($root, 100);
    $a = entry($root, 'a'); $b = entry($root, 'b'); $c = entry($root, 'c');
    checkCache(storeEntry($budget, $a, str_repeat('a', 60)), 'first write');
    touch($a, time() - 8 * 86400);
    $locked = fopen($a . '.lock', 'c+'); flock($locked, LOCK_EX);
    checkCache(!storeEntry($budget, $b, str_repeat('b', 60)), 'cannot exceed quota or evict locked entry');
    checkCache(is_file($a) && !is_file($b), 'locked payload intact');
    fclose($locked);
    checkCache(storeEntry($budget, $b, str_repeat('b', 60)), 'evicts old unlocked payload');
    checkCache(!is_file($a) && is_file($a . '.lock'), 'lock inode preserved');
    checkCache(!storeEntry($budget, $c, str_repeat('c', 101)), 'oversized entry bypass');
    $outside = $root . '/outside.txt'; file_put_contents($outside, 'preserve');
    symlink($outside, $c);
    checkCache(!storeEntry($budget, $c, 'x'), 'symlink rejected');
    checkCache(file_get_contents($outside) === 'preserve', 'external file untouched');
    checkCache(!storeEntry(new ThumbnailCacheBudget($root, 0), $b, 'x'), 'disabled cache bypass');
    echo "THUMBNAIL_CACHE_BUDGET_OK\n";
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $p = $f->getPathname(); if ($f->isLink() || !$f->isDir()) unlink($p); else rmdir($p); }
    rmdir($root);
}
