<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Application/ArchiveFormat.php';
require_once __DIR__.'/../src/Application/ZipCompressionReceipt.php';
require_once __DIR__.'/../src/Application/ZipCleanupPolicy.php';
use ArcadeCloud\Drive\Application\ArchiveFormat;
use ArcadeCloud\Drive\Application\ZipCompressionReceipt;
use ArcadeCloud\Drive\Application\ZipCleanupPolicy;
final class ArchiveFormatSmoke {
    private int $n=0;
    private function check(bool $ok): void {if (!$ok) throw new RuntimeException('Archive assertion '.($this->n+1));$this->n++;}
    private function reject(callable $f): void {try {$f();}catch(RuntimeException){$this->check(true);return;}$this->check(false);}
    public function run(): void {
        foreach (['zip'=>'zip','TAR.GZ'=>'tar.gz','tgz'=>'tar.gz','tbz2'=>'tar.bz2','txz'=>'tar.xz','rar'=>'rar','7z'=>'7z'] as $ext=>$format)
            $this->check(ArchiveFormat::detect('file.'.$ext)===$format);
        $this->reject(fn()=>ArchiveFormat::detect('file.zip.exe'));
        $this->reject(fn()=>ArchiveFormat::output('file.rar'));
        $this->reject(fn()=>ArchiveFormat::requireCapability([],'compress','7z'));
        $this->reject(fn()=>ArchiveFormat::requireCapability(['archive_formats'=>['extract'=>['rar']]],'compress','rar'));
        ArchiveFormat::requireCapability([],'compress','zip');
        ArchiveFormat::requireCapability(['archive_formats'=>['extract'=>['rar']]],'extract','rar');
        $id=str_repeat('a',32);
        foreach (['zip','tar','tar.gz','tar.bz2','tar.xz','7z'] as $format) {
            $key='arcadecloud-lambda-results/zip-jobs/'.$id.'/archive.'.$format;
            $plan=['format'=>$format,'entries'=>[['name'=>'sample']],'total_bytes'=>1];
            $r=['job_id'=>$id,'format'=>$format,'staged'=>true,'published'=>false,'staging_key'=>$key,'bytes'=>1024,'sha256'=>str_repeat('b',64),'etag'=>'"'.str_repeat('c',32).'"','count'=>1,'source_bytes'=>1];
            $this->check(ZipCompressionReceipt::validate($id,$plan,$r)['staging_key']===$key);
            $this->check(ZipCleanupPolicy::keys($id,'compress',$r)===[$key]);
            $this->reject(fn()=>ZipCompressionReceipt::validate($id,$plan,array_replace($r,['format'=>'rar'])));
            $this->reject(fn()=>ZipCleanupPolicy::keys($id,'compress',array_replace($r,['staging_key'=>'Data1/archive.'.$format])));
        }
        echo "Archive formats: ".$this->n." checks passed\n";
    }
}
(new ArchiveFormatSmoke())->run();
