<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/Aws/CostCacheBudget.php';
use ArcadeCloud\Drive\Aws\CostCacheBudget;
$dir = sys_get_temp_dir() . '/cost-cache-test-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
try {
    $summary = $dir . '/summary.json';
    if (!CostCacheBudget::write($summary, ['ok'=>true]) || CostCacheBudget::read($summary) !== ['ok'=>true]) throw new RuntimeException('cache write/read');
    $old = $dir . '/' . hash('sha256', 'old') . '.json';
    file_put_contents($old, '{}'); touch($old, time()-90000);
    $protected = $dir . '/budget.json'; file_put_contents($protected, 'preserve');
    $new = $dir . '/' . hash('sha256', 'new') . '.json';
    if (!CostCacheBudget::write($new, ['amount'=>1]) || is_file($old) || file_get_contents($protected) !== 'preserve') throw new RuntimeException('safe retention');
    if (CostCacheBudget::write($new, ['oversize'=>str_repeat('x', 262145)])) throw new RuntimeException('oversize accepted');
    touch($summary, time()-7200); clearstatcache();
    if (CostCacheBudget::read($summary) !== null) throw new RuntimeException('TTL ignored');
    echo "COST_CACHE_BUDGET_OK\n";
} finally { foreach (glob($dir . '/{*,.*}', GLOB_BRACE) ?: [] as $p) if (is_file($p)) unlink($p); rmdir($dir); }
