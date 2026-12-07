<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Aws/CostCacheBudget.php';
use ArcadeCloud\Drive\Aws\CostCacheBudget;
$root = sys_get_temp_dir() . '/cost-cache-test-' . bin2hex(random_bytes(6));
mkdir($root, 0700);
function checkCostCache(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
try {
    $cache = new CostCacheBudget($root, 100);
    $a = str_repeat('a',64) . '.json';
    $b = str_repeat('b',64) . '.json';
    $payload = ['amount'=>1, 'currency'=>'USD', 'padding'=>str_repeat('x',20)];
    checkCostCache($cache->write($a,$payload), 'initial write');
    checkCostCache($cache->read($a) === $payload, 'cache hit');
    checkCostCache(!$cache->write($b,$payload), 'fresh cache preserved under pressure');
    touch($root.'/'.$a,time()-7200);
    checkCostCache($cache->read($a) === null, 'expired cache not returned');
    file_put_contents($root.'/budget.json','preserve');
    checkCostCache($cache->write($b,$payload), 'expired entry evicted');
    checkCostCache(!is_file($root.'/'.$a) && file_get_contents($root.'/budget.json') === 'preserve', 'only known cost cache entries removed');
    symlink($root.'/budget.json',$root.'/'.$a);
    checkCostCache(!$cache->write($a,$payload) && $cache->read($a) === null, 'symlink rejected');
    echo "COST_CACHE_BUDGET_OK\n";
} finally {
    foreach (new FilesystemIterator($root, FilesystemIterator::SKIP_DOTS) as $f) unlink($f->getPathname());
    rmdir($root);
}
