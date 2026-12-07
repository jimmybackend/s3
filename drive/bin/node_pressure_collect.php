<?php
declare(strict_types=1);

// No web bootstrap, session, SDK or AWS client. DB is optional and loaded only
// through the existing runtime configuration, without exposing credentials.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if (!function_exists('posix_geteuid') || posix_geteuid() === 0) { fwrite(STDERR,"Collector requires non-root UID.\n"); exit(1); }
$root = dirname(__DIR__);
spl_autoload_register(static function(string $class) use ($root): void {
    $prefix = 'ArcadeCloud\\Drive\\';
    if (str_starts_with($class,$prefix)) {
        $path = $root.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
        if (is_file($path)) require_once $path;
    }
});
use ArcadeCloud\Drive\System\NodeCapabilityService;
use ArcadeCloud\Drive\System\NodeConcurrencyService;
use ArcadeCloud\Drive\System\LocalDiskAdmission;
use ArcadeCloud\Drive\System\NodeOperationalPressure;
use ArcadeCloud\Drive\System\NodePressureHistory;

try {
    $cap = (new NodeCapabilityService())->snapshot($root);
    $con = (new NodeConcurrencyService())->snapshot($cap,false);
    $ad = LocalDiskAdmission::snapshot($root);
    // No DB bootstrap here: its connection/config may be remote and may fail
    // fatally. Web observations retain MariaDB measurements; timer reports null.
    $pressure = NodeOperationalPressure::summarize($cap,[],$con,$ad,[]);
    $history = NodePressureHistory::observe($pressure,(string)($cap['instance_id']??''),'timer');
    if (!$history['available'] || ($history['write_ok']??false)!==true) {
        fwrite(STDERR,"Pressure history unavailable or disk reserve reached.\n"); exit(1);
    }
    echo "Pressure history sampled (or interval already covered).\n";
} catch (Throwable) { fwrite(STDERR,"Pressure collector unavailable.\n"); exit(1); }
