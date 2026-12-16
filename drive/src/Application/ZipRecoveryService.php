<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use ArcadeCloud\Drive\Core\DriveApplication;
use RuntimeException;

/** Restore missing catalog rows only when every final object is already proven.
 * No S3 writes, no replay and no deletion. Run only on a quiesced destination.
 */
final class ZipRecoveryService
{
    public function __construct(private DriveApplication $app) {}

    public function recover(int $user,string $id): array
    {
        if (getenv('ARCADECLOUD_ZIP_RECOVERY_ENABLED')!=='1') throw new RuntimeException('Recuperación deshabilitada.');
        $store=new ZipJobStore($this->app->db());
        return $store->reconcileStopped($user,$id,function(array $job) use ($user,$id): array {
            $inspector=new ZipRecoveryInspector($this->app);
            $report=$inspector->inspect($user,$id);
            if (!$report['ready']) throw new RuntimeException('Falta evidencia de recuperación.');
            $plan=json_decode($job['PlanJson'],true,64,JSON_THROW_ON_ERROR);
            $this->assertFolderAccess($user,$plan['destination']);
            foreach ($report['objects'] as $item) {
                if (!in_array($item['decision'],['confirmed','restore_catalog'],true))
                    throw new RuntimeException('Objetos pendientes o incompatibles; recuperación bloqueada.');
            }
            $restored=0;
            foreach ($report['objects'] as $item) {
                if ($item['decision']!=='restore_catalog') continue;
                $o=$item['object'];
                if ($o['directory']) {
                    $this->execute("INSERT INTO S3Folders (user_id_,Prefix,Nombre,ParentPrefix,Found,AccessType) VALUES (?,?,?,?,1,'normal')",[$user,$o['key'],$o['name'],$o['parent']]);
                } else {
                    $section=$job['Operation']==='compress'?'zip_compression':'zip_extraction';
                    $metadata=['job_id'=>$id,'sha256'=>$o['sha256']];
                    if ($job['Operation']==='compress') {
                        $receipt=ZipCompressionReceipt::validate($id,$plan,json_decode($job['ReceiptJson'],true,64,JSON_THROW_ON_ERROR));
                        $metadata+=['entries'=>$receipt['count'],'source_bytes'=>$receipt['source_bytes']];
                    }
                    $this->execute("INSERT INTO FileS3 (Nombre,Encriptado,Tamano,Metadatos,Ruta,Found,AccessType,user_id_) VALUES (?,?,?,?,?,1,'normal',?)",
                        [$o['name'],$o['basename'],$o['bytes'],json_encode([$section=>$metadata],JSON_THROW_ON_ERROR),$o['parent'],$user]);
                }
                $restored++;
            }
            // Fresh reads: all rows, object revisions and checksums must still match.
            $after=$inspector->inspect($user,$id);
            if (!$after['ready']) throw new RuntimeException('Verificación final no disponible.');
            foreach ($after['objects'] as $item) if ($item['decision']!=='confirmed') throw new RuntimeException('Verificación final incompleta.');
            return ['confirmed'=>count($after['objects']),'restored'=>$restored];
        });
    }

    private function assertFolderAccess(int $user,string $route): void
    {
        $root=$this->app->userStoragePath()->rootForUser($user);
        for ($depth=0;$route!==$root;$depth++) {
            if ($depth>=64||!str_starts_with($route,$root)) throw new RuntimeException('Ruta inválida.');
            $stmt=$this->app->db()->prepare('SELECT ParentPrefix,AccessType FROM S3Folders WHERE user_id_=? AND Prefix=? AND Found=1 FOR UPDATE');
            if (!$stmt) throw new RuntimeException('Consulta fallida.');
            try {
                if (!$stmt->execute([$user,$route])) throw new RuntimeException('Consulta fallida.');
                $result=$stmt->get_result();$row=$result->fetch_assoc();
                if (!$row||$result->num_rows!==1||$row['AccessType']!=='normal') throw new RuntimeException('Destino protegido o inexistente.');
            } finally {$stmt->close();}
            $parent=(string)$row['ParentPrefix'];
            if ($parent===''||strlen($parent)>=strlen($route)||!str_starts_with($route,$parent)) throw new RuntimeException('Jerarquía inválida.');
            $route=$parent;
        }
    }

    private function execute(string $sql,array $args): void
    {
        $stmt=$this->app->db()->prepare($sql);
        if (!$stmt) throw new RuntimeException('Registro de recuperación fallido.');
        try {if (!$stmt->execute($args)||$stmt->affected_rows!==1) throw new RuntimeException('Registro de recuperación no confirmado.');}
        finally {$stmt->close();}
    }
}
