<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/System/NodePresenceStore.php';
require_once __DIR__ . '/../src/System/NodeConcurrencyService.php';

use ArcadeCloud\Drive\System\NodePresenceStore;
use ArcadeCloud\Drive\System\NodeConcurrencyService;
require_once __DIR__ . '/../src/System/NodeOperationalPressure.php';
use ArcadeCloud\Drive\System\NodeOperationalPressure;

function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$dir = sys_get_temp_dir() . '/node-presence-test-' . bin2hex(random_bytes(8));
try {
    $presence = new NodePresenceStore($dir);
    $presence->touch(1, 'session-a');
    $presence->touch(1, 'session-b');
    $presence->touch(2, 'session-c');
    $presence->touch(0, 'invalid');
    $snapshot = $presence->snapshot();
    check($snapshot['online_users'] === 2 && $snapshot['sessions'] === 3 && $snapshot['active_5m'] === 2, 'Unique users and sessions must be counted separately');
    $file = $dir . '/' . hash('sha256', 'session-c') . '.json';
    file_put_contents($file, json_encode(['user' => 2, 'seen' => time()-180], JSON_THROW_ON_ERROR));
    $snapshot = $presence->snapshot();
    check($snapshot['online_users'] === 1 && $snapshot['active_5m'] === 2, 'Presence windows must differ');
    $presence->forget('session-a');
    check($presence->snapshot()['sessions'] === 1, 'Logout must remove only the current session');
    file_put_contents($file, json_encode(['user' => 2, 'seen' => time()-400], JSON_THROW_ON_ERROR));
    check($presence->snapshot()['active_5m'] === 1, 'Old activity must expire');
    check(!is_file($dir . '/session-b.json'), 'Raw session identifiers must not be filenames');
} finally {
    foreach (glob($dir . '/*') ?: [] as $file) @unlink($file);
    @rmdir($dir);
}
$nginx = NodeConcurrencyService::parseNginx("Active connections: 9\nserver accepts handled requests\n 10 10 30\nReading: 1 Writing: 2 Waiting: 6\n");
check($nginx !== null && $nginx['active'] === 9 && $nginx['requests'] === 30, 'Nginx parser');
check(NodeConcurrencyService::parseNginx('error') === null, 'Missing metrics must not become zeros');
$fpm = ['active processes'=>2,'idle processes'=>4,'total processes'=>6,'listen queue'=>0,'max listen queue'=>3,'max active processes'=>6,'max children reached'=>1,'accepted conn'=>10,'slow requests'=>0];
check(NodeConcurrencyService::parseFpm(json_encode($fpm))['active_processes'] === 2, 'FPM parser');
check(NodeConcurrencyService::parseFpm('{}') === null, 'Incomplete FPM response must not become zeros');
$controller = file_get_contents(__DIR__ . '/../src/Http/Controller/NodeStatusController.php');
$public = substr($controller, strpos($controller, 'private function publicSnapshot'));
check(!str_contains($public, "'concurrency'") && !str_contains($public, "'users'"), 'Private metrics must not be exposed by public snapshot');
echo "OK: presence windows, session isolation, status parsers and public allowlist.\n";

$cap = ['memory_measurement_available'=>true,'disk_measurement_available'=>true,'memory_total_bytes'=>100,'memory_available_bytes'=>50,'disk_total_bytes'=>100,'disk_free_bytes'=>50];
$db = ['advanced_available'=>true,'threads_connected'=>2,'max_connections'=>10];
$con = ['fpm'=>['active_processes'=>2,'listen_queue'=>0],'fpm_configured_children'=>10];
$ad = ['available'=>true,'admissible_bytes'=>123,'active'=>3];
$p = NodeOperationalPressure::summarize($cap,$db,$con,$ad,['active'=>2]);
check($p['state']==='normal' && $p['validated_users']===null && $p['active_categories']===2.0 && $p['active_reservations']===3.0,'Independent indicators');
$p = NodeOperationalPressure::summarize([],[],[],null,[]);
check($p['state']==='unknown' && $p['partial'] && $p['metrics']['memory']['percent']===null,'Unknown is not zero');
$p = NodeOperationalPressure::summarize(array_replace($cap,['memory_available_bytes'=>5]),[],[],null,[]);
check($p['state']==='critical' && $p['partial'] && $p['heavy_work_advice']==='check_fastdrive','Critical survives incomplete coverage');
$con['fpm']['listen_queue']=1;
$p = NodeOperationalPressure::summarize($cap,$db,$con,$ad,[]);
check($p['state']==='warning','FPM queue warns independently of configured maximum');
$p = NodeOperationalPressure::summarize($cap,$db,$con,['available'=>true,'admissible_bytes'=>0],[]);
check($p['state']==='critical','No admissible budget is critical');
check(!str_contains($public, "'operational_pressure'"),'Pressure stays private');
$rounded = NodeOperationalPressure::summarize(array_replace($cap,['memory_available_bytes'=>72.1,'disk_free_bytes'=>73.6]),$db,$con,$ad,[]);
check($rounded['metrics']['memory']['percent']===27.9 && $rounded['metrics']['disk']['percent']===26.4,'Stable decimal percentages');
echo "OK: operational pressure classification.\n";

require_once __DIR__ . '/../src/System/NodeOperationCounts.php';
$dir = sys_get_temp_dir() . '/operation-count-test-' . bin2hex(random_bytes(8));
mkdir($dir, 0700);
try {
    foreach (['a'=>['queued',time()],'b'=>['running',time()],'c'=>['running',time()-1000],'d'=>['completed',time()]] as $id=>$state) {
        $path = $dir . '/' . hash('sha256',$id) . '.json';
        file_put_contents($path,json_encode(['id'=>$id,'user_id'=>1,'status'=>$state[0],'updated_at'=>gmdate('c',$state[1])]));
        chmod($path,0600);
    }
    $before = scandir($dir);
    $counts = \ArcadeCloud\Drive\System\NodeOperationCounts::uploadRecords($dir);
    check($counts['available'] && !$counts['partial'] && $counts['queued']===1 && $counts['running_recent']===1 && $counts['running_unconfirmed']===1,'Upload records not workers');
    check($before===scandir($dir),'Read-only upload count');
    $lock = fopen($dir.'/budget.lock','x+b'); chmod($dir.'/budget.lock',0600);
    flock($lock,LOCK_EX);
    check(\ArcadeCloud\Drive\System\NodeOperationCounts::lockBusy($dir.'/budget.lock')===true,'Busy lock observable');
    fclose($lock);
    check(\ArcadeCloud\Drive\System\NodeOperationCounts::lockBusy($dir.'/budget.lock')===false,'Idle lock observable');
    check(!str_contains($public,"'operation_counts'"),'Counts stay private');
} finally { foreach(glob($dir.'/*') ?: [] as $p) unlink($p); rmdir($dir); }

require_once __DIR__ . '/../src/System/NodePressureHistory.php';
$dir = sys_get_temp_dir() . '/pressure-history-test-' . bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    $id='i-1234567890abcdef0'; $now=time();
    $p=['metrics'=>['memory'=>['percent'=>70]],'state'=>'warning','partial'=>true,'active_reservations'=>2];
    $h=\ArcadeCloud\Drive\System\NodePressureHistory::record($dir,$id,$p,$now);
    check($h['available'] && $h['sample_count']===1 && $h['summary']['memory']['mean']===70.0,'History records aggregate sample');
    $h=\ArcadeCloud\Drive\System\NodePressureHistory::record($dir,$id,$p,$now+60);
    check($h['sample_count']===1,'Repeated polls do not increase history');
    $p['metrics']['memory']['percent']=90;
    $h=\ArcadeCloud\Drive\System\NodePressureHistory::record($dir,$id,$p,$now+300);
    check($h['sample_count']===2 && $h['summary']['memory']['mean']===80.0 && $h['summary']['mysql']['observed']===0,'Unknown samples excluded from means');
    $other=\ArcadeCloud\Drive\System\NodePressureHistory::record($dir,'i-abcdef12345678901',$p,$now+300);
    check($other['sample_count']===1,'Instance histories isolated');
    $h=\ArcadeCloud\Drive\System\NodePressureHistory::record($dir,$id,$p,$now+604801);
    check($h['sample_count']===2,'Expired samples pruned without filling gaps');
    check(!str_contains($public,"'pressure_history'"),'History stays private');
    $h=\ArcadeCloud\Drive\System\NodePressureHistory::record($dir,$id,$p,$now+605101,'timer');
    check($h['timer_samples']===1,'Timer origin recorded');
} finally { foreach(glob($dir.'/*') ?: [] as $p) unlink($p); rmdir($dir); }

require_once __DIR__ . '/../src/System/NodeDomainInventory.php';
$pool=\ArcadeCloud\Drive\System\NodeDomainInventory::parsePool("[drive]\npm = ondemand\npm.max_children = 12\npm.max_requests = 500\n");
check($pool!==null && $pool['max_children']===12 && $pool['configured_only'],'Configured pool not live capacity');
check(\ArcadeCloud\Drive\System\NodeDomainInventory::parsePool("[drive]\npm=ondemand\npm.max_children=12\npm.max_children=20\n")===null,'Ambiguous pool rejected');
check(\ArcadeCloud\Drive\System\NodeDomainInventory::parsePool("[drive]\npm=ondemand\npm.max_children=12\ninclude=/other.conf\n")===null,'Includes not inferred');
check(!str_contains($public,"'domain_inventory'"),'Domain inventory stays private');
