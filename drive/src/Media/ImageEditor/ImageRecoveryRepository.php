<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Media\ImageEditor;

use mysqli;
use RuntimeException;

/** Journal writes require autocommit and must precede any S3 mutation. */
final class ImageRecoveryRepository
{
    public function __construct(private mysqli $db) {}

    public function prepare(string $operation,int $user,int $file,array $record): bool
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D',$operation)||$user<=0||$file<=0) throw new RuntimeException('Operación inválida.');
        $key=$record['key'];$version=$record['previous_version'];$etag=$record['previous_etag'];
        $old=$record['previous_sha256'];$new=$record['sha256'];$size=$record['size'];
        if (!is_string($key)||strlen($key)<1||strlen($key)>1024||!is_string($version)||$version===''||$version==='null'||strlen($version)>1024||!is_string($etag)||$etag===''||strlen($etag)>256||!preg_match('/\A[a-f0-9]{64}\z/D',$old)||!preg_match('/\A[a-f0-9]{64}\z/D',$new)||!is_int($size)||$size<1||$size>ImageExportPolicy::MAX_BYTES) throw new RuntimeException('Registro de recuperación inválido.');
        $state=$this->db->query('SELECT @@autocommit, @@in_transaction');
        if (!$state) throw new RuntimeException('No se pudo verificar la transacción.');
        $row=$state->fetch_row();$state->free();
        if ((int)($row[0]??0)!==1||(int)($row[1]??1)!==0) throw new RuntimeException('El registro requiere una conexión sin transacción activa.');
        $stmt=$this->db->prepare('INSERT INTO ImageEditorRecovery (OperationId,UserId,FileId,ObjectKey,PreviousVersion,PreviousETag,PreviousSHA256,TargetSHA256,TargetSize) VALUES (?,?,?,?,?,?,?,?,?)');
        if (!$stmt) throw new RuntimeException('No se pudo preparar el registro.');
        try {
            $stmt->bind_param('siisssssi',$operation,$user,$file,$key,$version,$etag,$old,$new,$size);
            return $stmt->execute() && $stmt->affected_rows===1;
        } finally {$stmt->close();}
    }

    public function markWritten(string $operation,int $user,int $file,string $version,string $etag): void
    {
        if ($version===''||$version==='null'||strlen($version)>1024||$etag===''||strlen($etag)>256) throw new RuntimeException('Versión nueva inválida.');
        $stmt=$this->db->prepare("UPDATE ImageEditorRecovery SET NewVersion=?,NewETag=?,State='written' WHERE OperationId=? AND UserId=? AND FileId=? AND State='prepared'");
        if (!$stmt) throw new RuntimeException('No se pudo preparar la confirmación.');
        try{
            $stmt->bind_param('sssii',$version,$etag,$operation,$user,$file);
            if (!$stmt->execute()||$stmt->affected_rows!==1) throw new RuntimeException('Escritura pendiente de reconciliar.');
        }finally{$stmt->close();}
    }

    /** Read a pending or confirmed operation only within its owner/file scope. */
    public function find(string $operation,int $user,int $file): ?array
    {
        $stmt=$this->db->prepare('SELECT * FROM ImageEditorRecovery WHERE OperationId=? AND UserId=? AND FileId=? LIMIT 1');
        if (!$stmt) throw new RuntimeException('No se pudo consultar la recuperación.');
        try {
            $stmt->bind_param('sii',$operation,$user,$file);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo consultar la recuperación.');
            return $stmt->get_result()->fetch_assoc() ?: null;
        }finally{$stmt->close();}
    }

    public function markComplete(string $operation,int $user,int $file): void
    {
        $stmt=$this->db->prepare("UPDATE ImageEditorRecovery SET State='complete' WHERE OperationId=? AND UserId=? AND FileId=? AND State='written'");
        if (!$stmt) throw new RuntimeException('No se pudo preparar la finalización.');
        try{
            $stmt->bind_param('sii',$operation,$user,$file);
            if (!$stmt->execute()||$stmt->affected_rows!==1) throw new RuntimeException('Finalización pendiente.');
        }finally{$stmt->close();}
    }
}
