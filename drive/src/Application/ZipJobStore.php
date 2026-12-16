<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use mysqli;
use RuntimeException;

/** Durable job control; no cloud calls and no runtime schema creation. */
final class ZipJobStore
{
    public function __construct(private mysqli $db) {}

    public function create(int $userId,string $requestId,string $operation,array $payload): array
    {
        if ($userId<=0 || !preg_match('/\A[a-f0-9]{32}\z/',$requestId) || !in_array($operation,['compress','extract'],true)) throw new RuntimeException('Solicitud ZIP inválida.');
        $json=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if (strlen($json)>262144) throw new RuntimeException('Solicitud demasiado grande.');
        $hash=hash('sha256',$operation."\n".$json);
        $id=bin2hex(random_bytes(16));
        $this->execute("INSERT INTO ZipManagerJobs (JobId,user_id_,RequestId,RequestHash,Operation,PayloadJson,CreatedAt,UpdatedAt) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE JobId=JobId",[$id,$userId,$requestId,$hash,$operation,$json]);
        $rows=$this->rows('SELECT * FROM ZipManagerJobs WHERE user_id_=? AND RequestId=?',[$userId,$requestId]);
        if (count($rows)!==1 || !hash_equals($hash,$rows[0]['RequestHash'])) throw new RuntimeException('Identificador de solicitud reutilizado con otros datos.');
        return $rows[0];
    }

    public function recentForUser(int $userId): array
    {
        return $this->rows("SELECT JobId,Operation,Status,VerifiedItems,TotalItems,WriteStarted,CreatedAt,UpdatedAt,CompletedAt, (SELECT j.PayloadJson FROM ZipManagerJournal j WHERE j.JobId=ZipManagerJobs.JobId AND j.EventName='worker_failure' ORDER BY j.id DESC LIMIT 1) AS FailureJson, CASE WHEN Status='failed' AND WriteStarted=0 AND WorkerToken IS NULL AND PlanJson IS NULL AND ReceiptJson IS NULL AND NOT EXISTS (SELECT 1 FROM ZipManagerJournal j WHERE j.JobId=ZipManagerJobs.JobId AND j.EventName='stage_intent') THEN 1 ELSE 0 END AS CanRetry FROM ZipManagerJobs WHERE user_id_=? AND Hidden=0 ORDER BY CASE WHEN Status IN ('queued','planning','staging','publishing','verifying','cancel_requested','recovery_required') THEN 0 ELSE 1 END, UpdatedAt DESC,JobId LIMIT 80",[$userId]);
    }

    public function getForUser(int $userId,string $id): array
    {
        $this->id($id);
        $rows=$this->rows('SELECT * FROM ZipManagerJobs WHERE user_id_=? AND JobId=?',[$userId,$id]);
        if (count($rows)!==1) throw new RuntimeException('Tarea ZIP no encontrada.');
        return $rows[0];
    }

    public function cancel(int $userId,string $id): void
    {
        $this->getForUser($userId,$id);
        $n=$this->execute("UPDATE ZipManagerJobs SET Status=IF(Status='queued','cancelled','cancel_requested'),CompletedAt=IF(WorkerToken IS NULL,UTC_TIMESTAMP(),NULL),UpdatedAt=UTC_TIMESTAMP() WHERE user_id_=? AND JobId=? AND Status IN ('queued','planning','staging') AND WriteStarted=0",[$userId,$id]);
        if ($n!==1) throw new RuntimeException('No se puede cancelar durante publicación o recuperación.');
    }

    public function dismiss(int $userId,string $id): void
    {
        $this->getForUser($userId,$id);
        if ($this->execute("UPDATE ZipManagerJobs SET Hidden=1 WHERE user_id_=? AND JobId=? AND Status IN ('completed','failed','cancelled') AND Hidden=0",[$userId,$id])!==1) throw new RuntimeException('No se puede ocultar esta tarea.');
    }

    public function claim(string $id,string $token): bool
    {
        $this->id($id);$this->id($token);
        return $this->execute("UPDATE ZipManagerJobs SET Status='planning',WorkerToken=?,LeaseUntil=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE),Attempt=Attempt+1,UpdatedAt=UTC_TIMESTAMP() WHERE JobId=? AND Status='queued' AND WorkerToken IS NULL",[$token,$id])===1;
    }

    /** No blind retry after a provider call may have started. */
    public function retry(int $userId,string $id): void
    {
        $this->getForUser($userId,$id);
        if ($this->execute("UPDATE ZipManagerJobs SET Status='queued',CompletedAt=NULL,Hidden=0,UpdatedAt=UTC_TIMESTAMP() WHERE user_id_=? AND JobId=? AND Status='failed' AND WriteStarted=0 AND WorkerToken IS NULL AND PlanJson IS NULL AND ReceiptJson IS NULL AND NOT EXISTS (SELECT 1 FROM ZipManagerJournal j WHERE j.JobId=ZipManagerJobs.JobId AND j.EventName='stage_intent')",[$userId,$id])!==1) throw new RuntimeException('Requiere reconciliación antes de reintentar.');
    }

    /** Expiry is uncertainty, not proof the remote invocation stopped. */
    public function flagExpired(): int
    {
        return $this->execute("UPDATE ZipManagerJobs SET Status='recovery_required',UpdatedAt=UTC_TIMESTAMP() WHERE Status IN ('planning','staging','publishing','verifying','cancel_requested') AND LeaseUntil IS NOT NULL AND LeaseUntil<UTC_TIMESTAMP()",[]);
    }


    public function ownedWorker(string $id,string $token): array
    {
        $this->id($id);$this->id($token);
        $rows=$this->rows("SELECT * FROM ZipManagerJobs WHERE JobId=? AND WorkerToken=? AND LeaseUntil>=UTC_TIMESTAMP() AND Status IN ('planning','staging','publishing','verifying','cancel_requested')",[$id,$token]);
        if (count($rows)!==1) throw new RuntimeException('Worker sin lease válido.');
        return $rows[0];
    }

    public function stageIntent(string $id,string $token,array $plan): void
    {
        $this->transaction(function () use ($id,$token,$plan): void {
            $this->transition($id,$token,"Status='staging',PlanJson=?","Status='planning'",[$this->json($plan)]);
            $this->append($id,'stage_intent',[]);
        });
    }

    public function beginPublication(string $id,string $token,array $plan,array $receipt,array $scopes,int $total): void
    {
        if ($total<1 || $total>1000 || !$scopes || count($scopes)>1000) throw new RuntimeException('Reserva inválida.');
        $this->transaction(function () use ($id,$token,$plan,$receipt,$scopes,$total): void {
            $this->transition($id,$token,"Status='publishing',PlanJson=?,ReceiptJson=?,TotalItems=?","Status='staging'",[$this->json($plan),$this->json($receipt),$total]);
            $scopes=array_values(array_unique($scopes));sort($scopes,SORT_STRING);
            foreach ($scopes as $scope) {
                if (!preg_match('/\A[a-f0-9]{64}\z/',$scope)) throw new RuntimeException('Reserva inválida.');
                $this->execute('INSERT INTO ZipManagerReservations (ScopeHash,JobId) VALUES (?,?)',[$scope,$id]);
            }
            $this->append($id,'publication_ready',['total'=>$total]);
        });
    }

    public function journal(string $id,string $token,string $event,array $data): void
    {
        $sets=match($event) {
            'prepared'=>'VerifiedItems=VerifiedItems',
            'write_intent'=>'WriteStarted=1',
            'object_verified'=>'VerifiedItems=VerifiedItems+1',
            'catalog_committed'=>"Status='verifying'",
            default=>throw new RuntimeException('Evento ZIP inválido.')
        };
        $this->transaction(function () use ($id,$token,$event,$data,$sets): void {
            $this->transition($id,$token,$sets,"Status='publishing'".($event==='object_verified'?' AND WriteStarted=1 AND VerifiedItems<TotalItems':($event==='catalog_committed'?' AND VerifiedItems=TotalItems':'')),[]);
            $this->append($id,$event,$data);
        });
    }

    public function finish(string $id,string $token): void
    {
        $this->transaction(function () use ($id,$token): void {
            $this->transition($id,$token,"Status='completed',CompletedAt=UTC_TIMESTAMP(),WorkerToken=NULL","Status='verifying' AND VerifiedItems=TotalItems",[]);
            $this->append($id,'completed',[]);
            $this->execute('DELETE FROM ZipManagerReservations WHERE JobId=?',[$id]);
        });
    }


    public function recordFailure(string $id,string $token,array $diagnostic): void
    {
        $this->transaction(function () use ($id,$token,$diagnostic): void {
            $this->transition($id,$token,'VerifiedItems=VerifiedItems',"Status IN ('planning','staging','publishing','verifying','cancel_requested')",[]);
            $this->append($id,'worker_failure',$diagnostic);
        });
    }

    public function stop(string $id,string $token): void
    {
        $this->transaction(function () use ($id,$token): void {
            $locked=$this->rows("SELECT JobId FROM ZipManagerJobs WHERE JobId=? AND WorkerToken=? AND LeaseUntil>=UTC_TIMESTAMP() FOR UPDATE",[$id,$token]);
            if (count($locked)!==1) throw new RuntimeException('Worker sin lease válido.');
            $job=$this->ownedWorker($id,$token);
            $stage=$this->rows("SELECT id FROM ZipManagerJournal WHERE JobId=? AND EventName='stage_intent' LIMIT 1",[$id]);
            $status=$stage || (int)$job['WriteStarted']!==0 ? 'recovery_required' : ($job['Status']==='cancel_requested'?'cancelled':'failed');
            $this->transition($id,$token,"Status=?,WorkerToken=NULL,CompletedAt=IF(?='recovery_required',NULL,UTC_TIMESTAMP())","Status IN ('planning','staging','publishing','verifying','cancel_requested')",[$status,$status]);
            $this->append($id,'worker_stopped',['status'=>$status]);
            if ($status!=='recovery_required') $this->execute('DELETE FROM ZipManagerReservations WHERE JobId=?',[$id]);
        });
    }



    /** Persist recovery intent before cloud I/O. The catalog transaction must not be active. */
    public function prepareRecovery(int $userId,string $id): void
    {
        $this->id($id);
        $this->transaction(function () use ($userId,$id): void {
            $rows=$this->rows("SELECT PlanJson,ReceiptJson,TotalItems FROM ZipManagerJobs WHERE user_id_=? AND JobId=? AND Status='recovery_required' AND WorkerToken IS NULL AND LeaseUntil IS NULL FOR UPDATE",[$userId,$id]);
            if (count($rows)!==1 || (int)$rows[0]['TotalItems']<1 || !$rows[0]['ReceiptJson']) throw new RuntimeException('Trabajo no disponible.');
            $plan=json_decode($rows[0]['PlanJson'],true,64,JSON_THROW_ON_ERROR);
            $scope=hash('sha256',$userId."\0".$plan['destination']);
            if (count($this->rows('SELECT ScopeHash FROM ZipManagerReservations WHERE JobId=? AND ScopeHash=? FOR UPDATE',[$id,$scope]))!==1) throw new RuntimeException('Falta reserva.');
            if (!$this->rows("SELECT id FROM ZipManagerJournal WHERE JobId=? AND EventName='recovery_prepared' LIMIT 1",[$id]))
                $this->append($id,'recovery_prepared',['plan_hash'=>hash('sha256',$rows[0]['PlanJson']),'receipt_hash'=>hash('sha256',$rows[0]['ReceiptJson'])]);
        });
    }

    /** Only stopped workers with a persisted reservation may be reconciled.
     *  Caller performs the complete S3/catalog inspection inside this transaction.
     */
    public function reconcileStopped(int $userId,string $id,callable $recover): array
    {
        $this->id($id);
        $result=[];
        $this->transaction(function () use ($userId,$id,$recover,&$result): void {
            $rows=$this->rows("SELECT JobId FROM ZipManagerJobs WHERE user_id_=? AND JobId=? AND Status='recovery_required' AND WorkerToken IS NULL AND LeaseUntil IS NULL FOR UPDATE",[$userId,$id]);
            if (count($rows)!==1) throw new RuntimeException('Trabajo no disponible para recuperación.');
            $job=$this->getForUser($userId,$id);
            $plan=json_decode((string)$job['PlanJson'],true,64,JSON_THROW_ON_ERROR);
            $scope=hash('sha256',$userId."\0".$plan['destination']);
            if (count($this->rows('SELECT ScopeHash FROM ZipManagerReservations WHERE JobId=? AND ScopeHash=? FOR UPDATE',[$id,$scope]))!==1) throw new RuntimeException('Falta reserva del destino.');
            $events=$this->rows("SELECT EventName,PayloadJson FROM ZipManagerJournal WHERE JobId=? AND EventName IN ('write_intent','object_verified','recovery_prepared') ORDER BY id LIMIT 2002",[$id]);
            if (count($events)>2001) throw new RuntimeException('Diario excede límite.');
            $result=$recover($job,$events);
            if (($result['confirmed']??null)!==(int)$job['TotalItems'] || (int)$job['TotalItems']<1) throw new RuntimeException('Recuperación incompleta.');
            $this->append($id,'recovery_confirmed',$result);
            if ($this->execute("UPDATE ZipManagerJobs SET Status='completed',VerifiedItems=TotalItems,CompletedAt=UTC_TIMESTAMP(),UpdatedAt=UTC_TIMESTAMP() WHERE JobId=? AND user_id_=? AND Status='recovery_required' AND WorkerToken IS NULL",[$id,$userId])!==1) throw new RuntimeException('No se pudo confirmar recuperación.');
            $this->execute('DELETE FROM ZipManagerReservations WHERE JobId=?',[$id]);
        });
        return $result;
    }


    /** Expired leases remain fenced; this does not certify that a process is dead. */
    public function expiredForReview(int $limit=50): array
    {
        $limit=max(1,min(100,$limit));
        return $this->rows("SELECT JobId,user_id_,Status,LeaseUntil,WriteStarted FROM ZipManagerJobs WHERE Status='recovery_required' AND WorkerToken IS NOT NULL AND LeaseUntil<UTC_TIMESTAMP() ORDER BY LeaseUntil LIMIT ".$limit,[]);
    }

    /** Only terminal jobs with no worker and no reservation are cleanup candidates. */
    public function cleanupCandidates(int $limit=50): array
    {
        $limit=max(1,min(100,$limit));
        return $this->rows("SELECT JobId,Operation,CompletedAt FROM ZipManagerJobs j WHERE Status='completed' AND WorkerToken IS NULL AND LeaseUntil IS NULL AND CompletedAt<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 24 HOUR) AND NOT EXISTS (SELECT 1 FROM ZipManagerReservations r WHERE r.JobId=j.JobId) AND NOT EXISTS (SELECT 1 FROM ZipManagerJournal e WHERE e.JobId=j.JobId AND e.EventName='cleanup_completed') ORDER BY CompletedAt LIMIT ".$limit,[]);
    }


    /** Serialize cleanup against retry and recovery. Only completed jobs can have staged data removed. */
    public function cleanupCompleted(string $id,callable $cleanup): array
    {
        $this->id($id);
        $result=[];
        $this->transaction(function () use ($id,$cleanup,&$result): void {
            $rows=$this->rows("SELECT JobId,Operation,ReceiptJson FROM ZipManagerJobs j WHERE JobId=? AND Status='completed' AND WorkerToken IS NULL AND LeaseUntil IS NULL AND CompletedAt<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 24 HOUR) AND NOT EXISTS (SELECT 1 FROM ZipManagerReservations r WHERE r.JobId=j.JobId) FOR UPDATE",[$id]);
            if (count($rows)!==1) throw new RuntimeException('Trabajo no elegible para limpieza.');
            if ($this->rows("SELECT id FROM ZipManagerJournal WHERE JobId=? AND EventName='cleanup_completed' LIMIT 1",[$id])) {
                $result=['already_clean'=>true,'deleted'=>0];return;
            }
            $result=$cleanup($rows[0]);
            $this->append($id,'cleanup_completed',$result);
        });
        return $result;
    }

    private function transition(string $id,string $token,string $sets,string $condition,array $args): void
    {
        $this->id($id);$this->id($token);
        $where=" WHERE JobId=? AND WorkerToken=? AND LeaseUntil>=UTC_TIMESTAMP() AND ".$condition;
        if (count($this->rows('SELECT JobId FROM ZipManagerJobs'.$where.' FOR UPDATE',[$id,$token]))!==1) throw new RuntimeException('Transición ZIP rechazada.');
        $lease=str_contains($sets,'WorkerToken=NULL')?'NULL':'DATE_ADD(UTC_TIMESTAMP(),INTERVAL 30 MINUTE)';
        $this->execute("UPDATE ZipManagerJobs SET UpdatedAt=UTC_TIMESTAMP(),LeaseUntil=".$lease.",".$sets.$where,[...$args,$id,$token]);
    }

    private function append(string $id,string $event,array $data): void
    {
        $this->execute('INSERT INTO ZipManagerJournal (JobId,EventName,PayloadJson,CreatedAt) VALUES (?,?,?,UTC_TIMESTAMP())',[$id,$event,$this->json($data)]);
    }

    private function json(array $data): string
    {
        $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if (strlen($json)>4194304) throw new RuntimeException('Registro ZIP demasiado grande.');
        return $json;
    }

    private function transaction(callable $fn): void
    {
        if (!$this->db->begin_transaction()) throw new RuntimeException('No se pudo iniciar transacción ZIP.');
        try {$fn();if (!$this->db->commit()) throw new RuntimeException('No se pudo confirmar transacción ZIP.');}
        catch (\Throwable $e) {$this->db->rollback();throw $e;}
    }

    private function id(string $id): void
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/',$id)) throw new RuntimeException('Identificador ZIP inválido.');
    }

    private function execute(string $sql,array $args): int
    {
        $stmt=$this->db->prepare($sql);
        if (!$stmt) throw new RuntimeException('No se pudo preparar tarea ZIP.');
        try {if (!$stmt->execute($args)) throw new RuntimeException('No se pudo guardar tarea ZIP.');return $stmt->affected_rows;}
        finally {$stmt->close();}
    }

    private function rows(string $sql,array $args): array
    {
        $stmt=$this->db->prepare($sql);
        if (!$stmt) throw new RuntimeException('No se pudo consultar tarea ZIP.');
        try {if (!$stmt->execute($args)) throw new RuntimeException('No se pudo consultar tarea ZIP.');return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);}
        finally {$stmt->close();}
    }
}
