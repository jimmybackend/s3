<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Application/ArchiveFormat.php';
require_once __DIR__.'/../src/Application/ZipCleanupPolicy.php';
require_once __DIR__.'/../src/Application/ZipRecoveryPolicy.php';
use ArcadeCloud\Drive\Application\ZipCleanupPolicy;
use ArcadeCloud\Drive\Application\ZipRecoveryPolicy;
final class ZipMaintenanceSmoke {
    private int $count=0;
    private function check(bool $ok): void {if (!$ok) throw new RuntimeException('Assertion failed');$this->count++;}
    private function rejects(callable $fn): void {try {$fn();}catch(RuntimeException){$this->check(true);return;}$this->check(false);}
    public function run(): void {
        $id=str_repeat('a',32);$prefix='arcadecloud-lambda-results/zip-jobs/'.$id.'/';
        $r=['job_id'=>$id,'staged'=>true,'published'=>false,'staging_key'=>$prefix.'archive.zip'];
        $this->check(ZipCleanupPolicy::keys($id,'compress',$r)===[$prefix.'archive.zip']);
        $this->rejects(fn()=>ZipCleanupPolicy::keys($id,'compress',array_replace($r,['staging_key'=>'Data1/private.zip'])));
        $this->rejects(fn()=>ZipCleanupPolicy::keys(str_repeat('b',32),'compress',$r));
        $this->rejects(fn()=>ZipCleanupPolicy::keys($id,'compress',array_replace($r,['published'=>true])));
        $e=array_replace($r,['entries'=>[['directory'=>true],['directory'=>false,'staging_key'=>$prefix.'1']]]);
        $this->check(ZipCleanupPolicy::keys($id,'extract',$e)===[$prefix.'1']);
        $this->rejects(fn()=>ZipCleanupPolicy::keys($id,'extract',array_replace($e,['entries'=>[['directory'=>false,'staging_key'=>$prefix.'1']]])));
        $this->check(ZipRecoveryPolicy::decide('matching','missing',true,true)==='restore_catalog');
        $this->check(ZipRecoveryPolicy::decide('matching','matching',true,true)==='confirmed');
        $this->check(ZipRecoveryPolicy::decide('matching','missing',true,false)==='blocked');
        $this->check(ZipRecoveryPolicy::decide('missing','matching',true,true)==='blocked');
        $this->check(ZipRecoveryPolicy::decide('missing','missing',false,false)==='pending_copy');
        $this->check(ZipRecoveryPolicy::decide('conflict','missing',true,true)==='blocked');
        $this->check(ZipRecoveryPolicy::decide('matching','conflict',true,true)==='blocked');
        echo "ZIP maintenance: ".$this->count." checks passed\n";
    }
}
(new ZipMaintenanceSmoke())->run();
