<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Storage/StorageObjectNameCodec.php';
require_once __DIR__.'/../src/Application/ZipExtractionPublicationPlan.php';

use ArcadeCloud\Drive\Application\ZipExtractionPublicationPlan;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;

$planner=new ZipExtractionPublicationPlan(new StorageObjectNameCodec());
$job=str_repeat('a',32);
$dest='data1/';
$file=['name'=>'Contratos/Contrato.pdf','directory'=>false,'bytes'=>3,'sha256'=>hash('sha256','abc'),'etag'=>'"'.md5('abc').'"','staging_key'=>'arcadecloud-lambda-results/zip-jobs/'.$job.'/0'];
$empty=['name'=>'Pendientes/','directory'=>true,'bytes'=>0];
$manifest=['job_id'=>$job,'staged'=>true,'published'=>false,'total_bytes'=>3,'entries'=>[$file,$empty]];
$count=0;
function check(bool $condition,string $label): void {
    global $count;
    if (!$condition) throw new RuntimeException('FAIL '.$label);
    $count++;
}
function reject(callable $fn,string $label): void {
    try { $fn(); } catch (RuntimeException $e) { check(true,$label); return; }
    check(false,$label);
}
$plan=$planner->build($dest,$job,$manifest);
$o=$plan['objects'];
check(count($o)===3,'implicit and empty folders');
check($o[0]['directory'] && $o[1]['parent']===$o[0]['key'],'parent mapping');
check($o[2]['directory'] && $o[2]['name']==='Pendientes','empty directory');
check(str_starts_with($o[1]['basename'],'f_') && str_starts_with($o[0]['basename'],'d_'),'codec');
check($plan['total_bytes']===3,'total');
foreach (['../x','/x','a//b','a/../b','a\\b','a:bad','a/ b'] as $bad) {
    $m=$manifest; $m['entries'][0]['name']=$bad;
    reject(fn()=>$planner->build($dest,$job,$m),'invalid path');
}
$m=$manifest; $m['entries'][0]['staging_key']='other-job/0';
reject(fn()=>$planner->build($dest,$job,$m),'wrong staging key');
$m=$manifest; $m['total_bytes']=4;
reject(fn()=>$planner->build($dest,$job,$m),'wrong total');
$m=$manifest; $m['entries'][]=$empty;
reject(fn()=>$planner->build($dest,$job,$m),'duplicate folder');
$m=$manifest; $m['entries'][1]['name']='Contratos/Contrato.pdf/';
reject(fn()=>$planner->build($dest,$job,$m),'file-folder collision');
$m=$manifest; $m['entries'][1]['name']='contratos/';
reject(fn()=>$planner->build($dest,$job,$m),'case collision');
$m=$manifest; $m['entries'][]=['name'=>'Contratos/','directory'=>true,'bytes'=>0];
check(count($planner->build($dest,$job,$m)['objects'])===3,'explicit parent after implicit parent');
reject(fn()=>$planner->build(str_repeat('x',1015).'/',$job,$manifest),'key length');
echo "ZIP publication plan: $count checks passed\n";
