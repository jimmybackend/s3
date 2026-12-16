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
        return $this->rows('SELECT JobId,Operation,Status,VerifiedItems,TotalItems,WriteStarted,CreatedAt,UpdatedAt,CompletedAt FROM ZipManagerJobs WHERE user_id_=? AND Hidden=0 ORDER BY UpdatedAt DESC,JobId LIMIT 80',[$userId]);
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
