<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Application/ArchiveFormat.php';
require_once __DIR__.'/../src/Application/ZipCompressionReceipt.php';
use ArcadeCloud\Drive\Application\ZipCompressionReceipt;

$job=str_repeat('a',32);
$plan=['entries'=>[['directory'=>false,'bytes'=>3]],'total_bytes'=>3];
$r=['job_id'=>$job,'staging_key'=>'arcadecloud-lambda-results/zip-jobs/'.$job.'/archive.zip',
    'bytes'=>123,'sha256'=>hash('sha256','zip fixture'),'etag'=>'"'.md5('zip fixture').'"',
    'staged'=>true,'published'=>false,'count'=>1,'source_bytes'=>3];
$count=0;
function check(bool $ok): void {global $count;if (!$ok) throw new RuntimeException('Assertion failed');$count++;}
function rejects(callable $call): void {try {$call();}catch(RuntimeException $e){check(true);return;}check(false);}
$v=ZipCompressionReceipt::validate($job,$plan,$r);
check($v['bytes']===123 && $v['job_id']===$job);
foreach (['job_id'=>str_repeat('b',32),'staging_key'=>'foreign/archive.zip','bytes'=>21,'sha256'=>'invalid',
    'etag'=>'invalid','staged'=>false,'published'=>true,'count'=>2,'source_bytes'=>4] as $field=>$value) {
    $bad=$r;$bad[$field]=$value;rejects(fn()=>ZipCompressionReceipt::validate($job,$plan,$bad));
}
ZipCompressionReceipt::verifyObject(['ContentLength'=>123,'ETag'=>$r['etag']],$v,false);check(true);
ZipCompressionReceipt::verifyObject(['ContentLength'=>123,'ChecksumSHA256'=>base64_encode(hex2bin($r['sha256']))],$v,true);check(true);
rejects(fn()=>ZipCompressionReceipt::verifyObject(['ContentLength'=>124,'ETag'=>$r['etag']],$v,false));
rejects(fn()=>ZipCompressionReceipt::verifyObject(['ContentLength'=>123,'ETag'=>'changed'],$v,false));
rejects(fn()=>ZipCompressionReceipt::verifyObject(['ContentLength'=>123],$v,true));
rejects(fn()=>ZipCompressionReceipt::verifyObject(['ContentLength'=>123,'ChecksumSHA256'=>'wrong'],$v,true));
echo "ZIP compression receipt: $count checks passed\n";
