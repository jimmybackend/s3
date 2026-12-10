<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Archive;

use mysqli;
use RuntimeException;

final class MailArchiveObjectRepository
{
    public function __construct(private readonly mysqli $db, private readonly int $owner)
    {
        if ($owner < 1 || $owner > 2147483647) throw new RuntimeException('Invalid archive owner.');
    }

    public function reserve(int $account, int $revision, string $identity, string $hash, string $route, string $object, int $bytes, int $quota): array
    {
        if ($account < 1 || $revision < 1 || strlen($identity) !== 32 || strlen($hash) !== 32
            || $bytes < 0 || $quota < 1 || $bytes > $quota) throw new RuntimeException('Archive reservation unavailable.');
        if (!$this->db->begin_transaction()) throw new RuntimeException('Archive reservation unavailable.');
        try {
            $owner = $this->owner;
            // Serializes quota admission for all accounts of this owner. No provider or S3 I/O in the transaction.
            $stmt = $this->db->prepare("SELECT id FROM Users WHERE id=? AND userstatus='Activo' FOR UPDATE");
            try {
                $stmt->bind_param('i', $owner);
                if (!$stmt->execute() || !$stmt->get_result()->fetch_row()) throw new RuntimeException('Archive owner unavailable.');
            } finally {
                $stmt->close();
            }
            $stmt = $this->db->prepare("SELECT id FROM MailCloudAccounts WHERE owner_id=? AND id=? AND config_revision=? AND status='ready' FOR UPDATE");
            try {
                $stmt->bind_param('iii', $owner, $account, $revision);
                if (!$stmt->execute() || !$stmt->get_result()->fetch_row()) throw new RuntimeException('Archive account changed.');
            } finally {
                $stmt->close();
            }
            $existing = $this->find($account, $identity);
            if ($existing !== null) {
                if (!hash_equals($existing['content_hash'], $hash) || $existing['route'] !== $route || (int)$existing['bytes'] !== $bytes) {
                    throw new RuntimeException('Archive reference changed.');
                }
                if (!$this->db->commit()) throw new RuntimeException('Archive reservation unavailable.');
                return $existing + ['new'=>false];
            }

            $stmt = $this->db->prepare('SELECT COUNT(*) AS objects,COALESCE(SUM(bytes),0) AS bytes FROM MailCloudArchiveObjects WHERE owner_id=?');
            try {
                $stmt->bind_param('i', $owner);
                if (!$stmt->execute() || !($usage = $stmt->get_result()->fetch_assoc())) throw new RuntimeException('Archive quota unavailable.');
                if ((int)$usage['bytes'] > $quota - $bytes || (int)$usage['objects'] >= 5000) {
                    throw new RuntimeException('La cuota de archivos de correo se agotó.', 413);
                }
            } finally {
                $stmt->close();
            }
            $stmt = $this->db->prepare("INSERT INTO MailCloudArchiveObjects
                (owner_id,account_id,source_id,content_hash,route,object_name,bytes) VALUES (?,?,?,?,?,?,?)");
            try {
                $stmt->bind_param('iissssi', $owner, $account, $identity, $hash, $route, $object, $bytes);
                if (!$stmt->execute()) throw new RuntimeException('Archive reservation unavailable.');
            } finally {
                $stmt->close();
            }
            if (!$this->db->commit()) throw new RuntimeException('Archive reservation unavailable.');
            return ['route'=>$route, 'object_name'=>$object, 'bytes'=>$bytes, 'catalog_id'=>null, 'content_hash'=>$hash, 'new'=>true];
        } catch (\Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    public function complete(int $account, string $identity, int $catalogId): void
    {
        $stmt = $this->db->prepare("UPDATE MailCloudArchiveObjects SET catalog_id=?,stored_at=CURRENT_TIMESTAMP
            WHERE owner_id=? AND account_id=? AND source_id=? AND catalog_id IS NULL");
        try {
            $owner = $this->owner;
            $stmt->bind_param('iiis', $catalogId, $owner, $account, $identity);
            if (!$stmt->execute()) throw new RuntimeException('Archive receipt unavailable.');
            if ($stmt->affected_rows !== 1 && (int)($this->find($account, $identity)['catalog_id'] ?? 0) !== $catalogId) {
                throw new RuntimeException('Archive receipt changed.');
            }
        } finally {
            $stmt->close();
        }
    }

    private function find(int $account, string $identity): ?array
    {
        $stmt = $this->db->prepare("SELECT route,object_name,bytes,catalog_id,content_hash
            FROM MailCloudArchiveObjects WHERE owner_id=? AND account_id=? AND source_id=?");
        try {
            $owner = $this->owner;
            $stmt->bind_param('iis', $owner, $account, $identity);
            if (!$stmt->execute()) throw new RuntimeException('Archive lookup unavailable.');
            return $stmt->get_result()->fetch_assoc() ?: null;
        } finally {
            $stmt->close();
        }
    }
}
