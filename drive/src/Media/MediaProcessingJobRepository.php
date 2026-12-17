<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Media;

use mysqli;
use RuntimeException;

final class MediaProcessingJobRepository
{
    public const EXPORT_PREFIX = 'arcadecloud-media-exports/';
    public const EXPORT_TTL = 86400;

    public function __construct(private mysqli $db)
    {
        $this->ensureSchema();
    }

    public function enqueue(
        int $userId,
        array $source,
        string $operation,
        int $parts,
        int $overlapBefore,
        int $overlapAfter,
        array $parameters = []
    ): array {
        $jobId = bin2hex(random_bytes(16));
        $sourceFileId = (int)($source['id_'] ?? 0);
        $sourceKey = (string)($source['_key'] ?? '');
        $sourceName = (string)($source['Nombre'] ?? basename($sourceKey));
        $sourceRoute = (string)($source['Ruta'] ?? '');
        $sourceBytes = max(0, (int)($source['Tamano'] ?? 0));
        $status = 'queued';
        $parametersJson = $parameters === [] ? null : json_encode($parameters, JSON_THROW_ON_ERROR);

        $stmt = $this->db->prepare(
            'INSERT INTO MediaProcessingJobs '
            . '(JobId,user_id_,SourceFileId,SourceKey,SourceName,SourceRoute,SourceBytes,Operation,Parts,OverlapBefore,OverlapAfter,Status,ParametersJson,Progress,CreatedAt,UpdatedAt) '
            . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0,UTC_TIMESTAMP(),UTC_TIMESTAMP())'
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar la tarea multimedia: ' . $this->db->error);
        }
        $stmt->bind_param(
            'siisssisiiiss',
            $jobId,
            $userId,
            $sourceFileId,
            $sourceKey,
            $sourceName,
            $sourceRoute,
            $sourceBytes,
            $operation,
            $parts,
            $overlapBefore,
            $overlapAfter,
            $status,
            $parametersJson
        );
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('No se pudo crear la tarea multimedia: ' . $error);
        }
        $id = (int)$stmt->insert_id;
        $stmt->close();

        return $this->requireOwned($userId, $jobId, $id);
    }

    public function recentForUser(int $userId, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $this->db->prepare(
            'SELECT * FROM MediaProcessingJobs WHERE user_id_=? '
            . 'ORDER BY id_ DESC LIMIT ' . $limit
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudieron consultar tareas multimedia.');
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $rows = $stmt->get_result()?->fetch_all(MYSQLI_ASSOC) ?? [];
        $stmt->close();
        return array_map([$this, 'normalize'], $rows);
    }

    public function latestStudioForUser(int $userId): ?array
    {
        $stmt=$this->db->prepare("SELECT * FROM MediaProcessingJobs WHERE user_id_=? AND Operation='join_video' ORDER BY (Status IN ('queued','running')) DESC,id_ DESC LIMIT 1");
        if(!$stmt)throw new RuntimeException('No se pudo recuperar la tarea de Video Studio.');
        $stmt->bind_param('i',$userId);
        $stmt->execute();
        $row=$stmt->get_result()?->fetch_assoc();
        $stmt->close();
        return $row?$this->normalize($row):null;
    }

    public function getForUser(int $userId, string $jobId): array
    {
        return $this->requireOwned($userId, $jobId);
    }

    public function cancelForUser(int $userId, string $jobId): string
    {
        $job = $this->requireOwned($userId, $jobId);
        $status = strtolower((string)($job['status'] ?? 'queued'));

        if ($status === 'queued') {
            $stmt = $this->db->prepare(
                "UPDATE MediaProcessingJobs
                 SET Status='cancelled',ErrorMessage='Cancelada por el usuario.',
                     CompletedAt=UTC_TIMESTAMP(),UpdatedAt=UTC_TIMESTAMP()
                 WHERE user_id_=? AND JobId=? AND Status='queued'"
            );
            if (!$stmt || !$stmt->execute([$userId, $jobId])) {
                $error = $stmt ? $stmt->error : $this->db->error;
                if ($stmt) $stmt->close();
                throw new RuntimeException('No se pudo cancelar la tarea multimedia: ' . $error);
            }
            $stmt->close();
            return 'cancelled';
        }

        if ($status === 'running') {
            $stmt = $this->db->prepare(
                "UPDATE MediaProcessingJobs
                 SET Status='cancel_requested',ErrorMessage='Detención solicitada por el usuario.',
                     UpdatedAt=UTC_TIMESTAMP()
                 WHERE user_id_=? AND JobId=? AND Status='running'"
            );
            if (!$stmt || !$stmt->execute([$userId, $jobId])) {
                $error = $stmt ? $stmt->error : $this->db->error;
                if ($stmt) $stmt->close();
                throw new RuntimeException('No se pudo solicitar la detención multimedia: ' . $error);
            }
            $stmt->close();
            return 'cancel_requested';
        }

        if (in_array($status, ['completed','failed','cancelled'], true)) {
            return $status;
        }

        throw new RuntimeException('La tarea multimedia no se puede cancelar en su estado actual.');
    }

    public function isCancellationRequested(string $jobId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT Status FROM MediaProcessingJobs WHERE JobId=? LIMIT 1"
        );
        if (!$stmt) return false;
        $stmt->bind_param('s', $jobId);
        $stmt->execute();
        $row = $stmt->get_result()?->fetch_assoc();
        $stmt->close();
        return strtolower((string)($row['Status'] ?? '')) === 'cancel_requested';
    }

    public function markCancelled(string $jobId, string $message = 'Tarea cancelada por el usuario.'): void
    {
        $message = mb_substr(trim($message), 0, 4000);
        $stmt = $this->db->prepare(
            "UPDATE MediaProcessingJobs
             SET Status='cancelled',ErrorMessage=?,CompletedAt=UTC_TIMESTAMP(),UpdatedAt=UTC_TIMESTAMP()
             WHERE JobId=? AND Status IN ('running','cancel_requested')"
        );
        if (!$stmt) return;
        $stmt->bind_param('ss', $message, $jobId);
        $stmt->execute();
        $stmt->close();
    }

    public function retryForUser(int $userId, string $jobId): array
    {
        $job = $this->requireOwned($userId, $jobId);
        $status = strtolower((string)($job['status'] ?? ''));

        if (!in_array($status, ['failed','cancelled'], true)) {
            throw new RuntimeException('Sólo una tarea fallida o cancelada puede reintentarse.');
        }

        $stmt = $this->db->prepare(
            "UPDATE MediaProcessingJobs
             SET Status='queued',Progress=0,WorkerId=NULL,OutputsJson=NULL,ErrorMessage=NULL,
                 StartedAt=NULL,CompletedAt=NULL,UpdatedAt=UTC_TIMESTAMP()
             WHERE user_id_=? AND JobId=? AND Status IN ('failed','cancelled')"
        );
        if (!$stmt || !$stmt->execute([$userId, $jobId])) {
            $error = $stmt ? $stmt->error : $this->db->error;
            if ($stmt) $stmt->close();
            throw new RuntimeException('No se pudo reintentar la tarea multimedia: ' . $error);
        }
        $stmt->close();
        return $this->requireOwned($userId, $jobId);
    }

    public function deleteForUser(int $userId, string $jobId): void
    {
        $job = $this->requireOwned($userId, $jobId);
        $status = strtolower((string)($job['status'] ?? ''));
        if (!in_array($status, ['completed','failed','cancelled'], true)) {
            throw new RuntimeException('Una tarea multimedia activa debe cancelarse antes de eliminarla.');
        }

        $stmt = $this->db->prepare(
            "DELETE FROM MediaProcessingJobs
             WHERE user_id_=? AND JobId=? AND Status IN ('completed','failed','cancelled')"
        );
        if (!$stmt || !$stmt->execute([$userId, $jobId])) {
            $error = $stmt ? $stmt->error : $this->db->error;
            if ($stmt) $stmt->close();
            throw new RuntimeException('No se pudo eliminar la tarea multimedia: ' . $error);
        }
        $stmt->close();
    }

    public function latestOperationalWarning(): ?array
    {
        $dependency = $this->latestDependencyFailure();
        if ($dependency !== null) {
            $dependency['type'] = 'dependency_missing';
            return $dependency;
        }

        $stmt = $this->db->prepare(
            "SELECT JobId,CreatedAt
             FROM MediaProcessingJobs
             WHERE Status='queued'
               AND CreatedAt <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 MINUTE)
               AND CreatedAt >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
             ORDER BY CreatedAt ASC,id_ ASC
             LIMIT 1"
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo comprobar la disponibilidad del nodo multimedia.');
        }
        $stmt->execute();
        $row = $stmt->get_result()?->fetch_assoc();
        $stmt->close();

        if (!is_array($row)) {
            return null;
        }

        return [
            'type' => 'worker_unavailable',
            'worker_id' => '',
            'message' => 'Hay tareas multimedia en cola sin que un nodo las recoja.',
            'updated_at' => (string)($row['CreatedAt'] ?? ''),
        ];
    }

    public function latestDependencyFailure(int $hours = 24): ?array
    {
        $hours = max(1, min(168, $hours));
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($hours * 3600));

        $stmt = $this->db->prepare(
            "SELECT WorkerId,ErrorMessage,UpdatedAt
             FROM MediaProcessingJobs
             WHERE Status='failed'
               AND ErrorMessage LIKE '[DEPENDENCY_MISSING]%'
               AND UpdatedAt >= ?
             ORDER BY UpdatedAt DESC,id_ DESC
             LIMIT 1"
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo consultar el estado del nodo multimedia.');
        }
        $stmt->bind_param('s', $cutoff);
        $stmt->execute();
        $row = $stmt->get_result()?->fetch_assoc();
        $stmt->close();

        if (!is_array($row)) {
            return null;
        }

        return [
            'worker_id' => (string)($row['WorkerId'] ?? ''),
            'message' => (string)($row['ErrorMessage'] ?? ''),
            'updated_at' => (string)($row['UpdatedAt'] ?? ''),
        ];
    }

    public function claimNext(string $workerId): ?array
    {
        $workerId = trim($workerId);
        if ($workerId === '') {
            throw new RuntimeException('Identificador de worker inválido.');
        }

        $stmt = $this->db->prepare(
            "UPDATE MediaProcessingJobs
             SET Status='running', WorkerId=?, StartedAt=COALESCE(StartedAt,UTC_TIMESTAMP()), UpdatedAt=UTC_TIMESTAMP()
             WHERE Status='queued'
             ORDER BY id_ ASC
             LIMIT 1"
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo reclamar una tarea multimedia.');
        }
        $stmt->bind_param('s', $workerId);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        if ($affected < 1) {
            return null;
        }

        $stmt = $this->db->prepare(
            "SELECT * FROM MediaProcessingJobs
             WHERE WorkerId=? AND Status='running'
             ORDER BY StartedAt DESC,id_ DESC LIMIT 1"
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo recuperar la tarea reclamada.');
        }
        $stmt->bind_param('s', $workerId);
        $stmt->execute();
        $row = $stmt->get_result()?->fetch_assoc();
        $stmt->close();
        return $row ? $this->normalize($row) : null;
    }

    public function hasActiveJobs(): bool
    {
        $result = $this->db->query(
            "SELECT 1 FROM MediaProcessingJobs
             WHERE Status IN ('queued','running','cancel_requested')
             LIMIT 1"
        );
        if (!$result) {
            throw new RuntimeException('No se pudo comprobar la cola multimedia: ' . $this->db->error);
        }
        $active = $result->fetch_row() !== null;
        $result->free();
        return $active;
    }

    public function progress(string $jobId, int $percent): void
    {
        $percent = max(0, min(99, $percent));
        $stmt = $this->db->prepare(
            "UPDATE MediaProcessingJobs SET Progress=?,UpdatedAt=UTC_TIMESTAMP()
             WHERE JobId=? AND Status='running'"
        );
        if (!$stmt) return;
        $stmt->bind_param('is', $percent, $jobId);
        $stmt->execute();
        $stmt->close();
    }

    public function complete(string $jobId, array $outputs): void
    {
        $json = json_encode($outputs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('No se pudieron serializar las salidas multimedia.');
        }
        $stmt = $this->db->prepare(
            "UPDATE MediaProcessingJobs
             SET Status='completed',Progress=100,OutputsJson=?,ErrorMessage=NULL,CompletedAt=UTC_TIMESTAMP(),UpdatedAt=UTC_TIMESTAMP()
             WHERE JobId=?"
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo finalizar la tarea multimedia.');
        }
        $stmt->bind_param('ss', $json, $jobId);
        $stmt->execute();
        $stmt->close();
    }

    public function fail(string $jobId, string $message): void
    {
        $message = mb_substr(trim($message), 0, 4000);
        $stmt = $this->db->prepare(
            "UPDATE MediaProcessingJobs
             SET Status='failed',ErrorMessage=?,CompletedAt=UTC_TIMESTAMP(),UpdatedAt=UTC_TIMESTAMP()
             WHERE JobId=?"
        );
        if (!$stmt) return;
        $stmt->bind_param('ss', $message, $jobId);
        $stmt->execute();
        $stmt->close();
    }

    private function requireOwned(int $userId, string $jobId, int $id = 0): array
    {
        $sql = 'SELECT * FROM MediaProcessingJobs WHERE user_id_=? AND '
            . ($id > 0 ? 'id_=?' : 'JobId=?') . ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        if (!$stmt) throw new RuntimeException('No se pudo recuperar la tarea multimedia.');
        if ($id > 0) {
            $stmt->bind_param('ii', $userId, $id);
        } else {
            $stmt->bind_param('is', $userId, $jobId);
        }
        $stmt->execute();
        $row = $stmt->get_result()?->fetch_assoc();
        $stmt->close();
        if (!$row) throw new RuntimeException('Tarea multimedia no encontrada.');
        return $this->normalize($row);
    }

    private function normalize(array $row): array
    {
        $outputs = [];
        $raw = (string)($row['OutputsJson'] ?? '');
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) $outputs = $decoded;
        }
        return [
            'id' => (int)($row['id_'] ?? 0),
            'job_id' => (string)($row['JobId'] ?? ''),
            'user_id' => (int)($row['user_id_'] ?? 0),
            'source_file_id' => (int)($row['SourceFileId'] ?? 0),
            'source_key' => (string)($row['SourceKey'] ?? ''),
            'source_name' => (string)($row['SourceName'] ?? ''),
            'source_route' => (string)($row['SourceRoute'] ?? ''),
            'source_bytes' => (int)($row['SourceBytes'] ?? 0),
            'operation' => (string)($row['Operation'] ?? ''),
            'parts' => (int)($row['Parts'] ?? 0),
            'overlap_before' => (int)($row['OverlapBefore'] ?? 0),
            'overlap_after' => (int)($row['OverlapAfter'] ?? 0),
            'status' => (string)($row['Status'] ?? 'queued'),
            'progress' => (int)($row['Progress'] ?? 0),
            'worker_id' => (string)($row['WorkerId'] ?? ''),
            'outputs' => $outputs,
            'parameters' => json_decode((string)($row['ParametersJson'] ?? ''), true) ?: [],
            'error' => (string)($row['ErrorMessage'] ?? ''),
            'created_at' => (string)($row['CreatedAt'] ?? ''),
            'updated_at' => (string)($row['UpdatedAt'] ?? ''),
            'started_at' => (string)($row['StartedAt'] ?? ''),
            'completed_at' => (string)($row['CompletedAt'] ?? ''),
        ];
    }

    private function ensureSchema(): void
    {
        $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS MediaProcessingJobs (
  id_ BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  JobId CHAR(32) NOT NULL,
  user_id_ INT NOT NULL,
  SourceFileId INT NOT NULL,
  SourceKey VARCHAR(1024) NOT NULL,
  SourceName VARCHAR(512) NOT NULL,
  SourceRoute VARCHAR(1024) NOT NULL DEFAULT '',
  SourceBytes BIGINT NOT NULL DEFAULT 0,
  Operation VARCHAR(32) NOT NULL,
  Parts SMALLINT NOT NULL DEFAULT 1,
  OverlapBefore SMALLINT NOT NULL DEFAULT 0,
  OverlapAfter SMALLINT NOT NULL DEFAULT 0,
  Status VARCHAR(20) NOT NULL DEFAULT 'queued',
  Progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
  WorkerId VARCHAR(191) NULL,
  OutputsJson LONGTEXT NULL,
  ParametersJson TEXT NULL,
  ErrorMessage TEXT NULL,
  CreatedAt DATETIME NOT NULL,
  UpdatedAt DATETIME NOT NULL,
  StartedAt DATETIME NULL,
  CompletedAt DATETIME NULL,
  PRIMARY KEY (id_),
  UNIQUE KEY uq_media_job_id (JobId),
  KEY idx_media_user_created (user_id_, CreatedAt),
  KEY idx_media_status_id (Status, id_)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
        if (!$this->db->query($sql)) {
            throw new RuntimeException('No se pudo preparar la cola multimedia: ' . $this->db->error);
        }

        $columns = $this->db->query("SHOW COLUMNS FROM MediaProcessingJobs LIKE 'ParametersJson'");
        if (!$columns) {
            throw new RuntimeException('No se pudo comprobar el esquema de la cola multimedia.');
        }
        $hasParameters = $columns->num_rows > 0;
        $columns->free();
        if (!$hasParameters) {
            try {
                if (!$this->db->query('ALTER TABLE MediaProcessingJobs ADD COLUMN ParametersJson TEXT NULL')
                    && $this->db->errno !== 1060) {
                    throw new RuntimeException('No se pudo actualizar el esquema de la cola multimedia.');
                }
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() !== 1060) {
                    throw $e;
                }
            }
        }
    }
}
