<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Application/ZipJobStore.php';
use ArcadeCloud\Drive\Application\ZipJobStore;

/** Test-only MariaDB: creates a random disposable schema; never uses Drive config. */
final class ZipJobStoreIntegration
{
    private int $checks=0;
    private function check(bool $ok): void {if (!$ok) throw new RuntimeException('ZIP DB assertion failed at '.($this->checks+1));$this->checks++;}
    private function rejects(callable $fn): void {try {$fn();}catch(RuntimeException){$this->check(true);return;}$this->check(false);}
    public function run(): void
    {
        if (PHP_SAPI!=='cli'||getenv('ZIP_TEST_ISOLATED')!=='1') throw new RuntimeException('Explicit isolated test required.');
        $host=getenv('ZIP_TEST_DB_HOST')?:'127.0.0.1';
        if (!in_array($host,['127.0.0.1','localhost'],true)) throw new RuntimeException('Only loopback test DB accepted.');
        $user=getenv('ZIP_TEST_DB_USER')?:'zip_test';
        $password=(string)getenv('ZIP_TEST_DB_PASSWORD');
        $port=(int)(getenv('ZIP_TEST_DB_PORT')?:3306);
        mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
        $db=new mysqli($host,$user,$password,'',$port);
        $schema='zip_test_'.bin2hex(random_bytes(8));
        $db->query('CREATE DATABASE '.$schema);
        try {
            $db->select_db($schema);
            $ddl=file_get_contents(__DIR__.'/../migrations/20261215_zip_manager_jobs.sql');
            $db->multi_query($ddl);
            do {if ($r=$db->store_result()) $r->free();} while ($db->more_results()&&$db->next_result());
            $db2=new mysqli($host,$user,$password,$schema,$port);
            try {
                $s=new ZipJobStore($db);$other=new ZipJobStore($db2);
                $req=str_repeat('a',32);$payload=['destination'=>'Data2/test/'];
                $job=$s->create(2,$req,'extract',$payload);$id=$job['JobId'];
                $this->check($other->create(2,$req,'extract',$payload)['JobId']===$id);
                $this->rejects(fn()=>$s->create(2,$req,'extract',['destination'=>'Data2/other/']));
                $this->rejects(fn()=>$other->getForUser(3,$id));
                $t=str_repeat('b',32);$this->check($s->claim($id,$t));
                $this->check(!$other->claim($id,str_repeat('c',32)));
                $s->stageIntent($id,$t,$payload);
                $scope=hash('sha256',"2\0".$payload['destination']);
                $s->beginPublication($id,$t,$payload,['job_id'=>$id],[$scope],1);
                $s->journal($id,$t,'write_intent',['key'=>'test']);
                $s->journal($id,$t,'object_verified',['key'=>'test','etag'=>'etag']);
                $s->stop($id,$t);
                $row=$other->getForUser(2,$id);
                $this->check($row['Status']==='recovery_required'&&$row['WorkerToken']===null&&$row['LeaseUntil']===null);
                $this->rejects(fn()=>$other->retry(2,$id));
                $s->prepareRecovery(2,$id);
                $this->rejects(fn()=>$s->reconcileStopped(2,$id,static function(): array {throw new RuntimeException('simulated catalog failure');}));
                $this->check($other->getForUser(2,$id)['Status']==='recovery_required');
                $s->prepareRecovery(2,$id);
                $result=$s->reconcileStopped(2,$id,function(array $row,array $events): array {
                    $this->check(count(array_filter($events,fn($e)=>$e['EventName']==='recovery_prepared'))===1);
                    $this->check(count(array_filter($events,fn($e)=>$e['EventName']==='object_verified'))===1);
                    return ['confirmed'=>1,'restored'=>1];
                });
                $this->check($result['confirmed']===1&&$other->getForUser(2,$id)['Status']==='completed');
                $this->check((int)$db->query('SELECT COUNT(*) n FROM ZipManagerReservations')->fetch_assoc()['n']===0);
                $this->rejects(fn()=>$s->reconcileStopped(2,$id,fn()=>['confirmed'=>1]));
                $z=$s->create(2,str_repeat('d',32),'extract',$payload)['JobId'];
                $this->check($s->claim($z,$t));
                $stmt=$db->prepare('UPDATE ZipManagerJobs SET LeaseUntil=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE JobId=?');
                $stmt->execute([$z]);$stmt->close();
                $this->check($s->flagExpired()===1);
                $this->check(!$other->claim($z,str_repeat('e',32)));
                $this->rejects(fn()=>$s->prepareRecovery(2,$z));
                $this->check(count($s->expiredForReview())===1);
                echo "ZIP MariaDB integration: ".$this->checks." checks passed\n";
            } finally {$db2->close();}
        } finally {$db->query('DROP DATABASE '.$schema);$db->close();}
    }
}
(new ZipJobStoreIntegration())->run();
