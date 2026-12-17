<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\RecycleBin;

use PDO;
use PDOStatement;
use Throwable;

final class RecycleCatalog
{
    public function __construct(private PDO $db)
    {
    }

    public function sql(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function locked(int $owner, callable $work): mixed
    {
        $lock = 'arcadecloud.recycle.' . $owner;
        if ((int)$this->sql('SELECT GET_LOCK(?, 0)', [$lock])->fetchColumn() !== 1) {
            throw new RecycleBinException('Ya se está procesando una operación de papelera.', 423);
        }
        try {
            return $work();
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    public function transaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function operation(string $id, int $owner): array
    {
        $row = $this->sql('SELECT * FROM DriveRecycleOperations WHERE id = ? AND owner_id = ?', [$id, $owner])->fetch();
        if (!$row) throw new RecycleBinException('Operación de papelera no encontrada.');
        return $row;
    }

    public function snapshotFolder(string $id, int $owner, string $prefix): void
    {
        $pattern = self::like($prefix) . '%';
        $this->sql("INSERT INTO DriveRecycleItems (operation_id, kind, source_id, object_key, name, parent_path, catalog)
            SELECT ?, 'folder', id_, Prefix, Nombre, COALESCE(ParentPrefix, ''), JSON_OBJECT(
              'access', AccessType, 'hash', PasswordHash, 'hint', SecureHint, 'security_date', SecureUpdatedAt,
              'created_at', CreatedAt)
            FROM S3Folders WHERE user_id_ = ? AND Found = 1 AND Prefix LIKE ? ESCAPE '!' AND BINARY Prefix LIKE ? ESCAPE '!'
            ORDER BY LENGTH(Prefix), id_", [$id, $owner, $pattern, $pattern]);

        $this->sql("INSERT INTO DriveRecycleItems
            (operation_id, kind, source_id, object_key, name, parent_path, size_bytes, catalog)
            SELECT ?, 'file', id_, IF(BINARY LEFT(Encriptado, CHAR_LENGTH(Ruta)) = BINARY Ruta, Encriptado, CONCAT(Ruta, Encriptado)),
                Nombre, Ruta, GREATEST(Tamano, 0), JSON_OBJECT(
                'physical', Encriptado, 'metadata', Metadatos, 'access', AccessType, 'hash', PasswordHash,
                'hint', SecureHint, 'security_date', SecureUpdatedAt, 'created_at', Fecha)
            FROM FileS3 WHERE user_id_ = ? AND Found = 1 AND Ruta LIKE ? ESCAPE '!' AND BINARY Ruta LIKE ? ESCAPE '!' ORDER BY id_",
            [$id, $owner, $pattern, $pattern]);
    }

    public function snapshotFile(string $id, int $owner, array $file): void
    {
        $this->sql("INSERT INTO DriveRecycleItems
            (operation_id, kind, source_id, object_key, name, parent_path, size_bytes, catalog)
            SELECT ?, 'file', id_, ?, Nombre, Ruta, GREATEST(Tamano, 0), JSON_OBJECT(
                'physical', Encriptado, 'metadata', Metadatos, 'access', AccessType, 'hash', PasswordHash,
                'hint', SecureHint, 'security_date', SecureUpdatedAt, 'created_at', Fecha)
            FROM FileS3 WHERE id_ = ? AND user_id_ = ? AND Found = 1", [$id, $file['_key'], $file['id_'], $owner]);
    }

    public function assertSource(int $owner, array $item, bool $underLock = false): void
    {
        $data = json_decode($item['catalog'], true, 512, JSON_THROW_ON_ERROR);
        $params = [$owner, $item['source_id'], $item['name'], $data['access'], $data['hash']];
        if ($item['kind'] === 'file') {
            $sql = 'SELECT 1 FROM FileS3 WHERE user_id_ = ? AND id_ = ?
                AND BINARY Nombre = ? AND AccessType = ? AND PasswordHash <=> ? AND Found = 1
                AND BINARY Ruta = ? AND BINARY Encriptado = ?';
            $params[] = $item['parent_path'];
            $params[] = $data['physical'];
        } else {
            $sql = 'SELECT 1 FROM S3Folders WHERE user_id_ = ? AND id_ = ?
                AND BINARY Nombre = ? AND AccessType = ? AND PasswordHash <=> ? AND Found = 1 AND BINARY Prefix = ?';
            $params[] = $item['object_key'];
        }
        if ($underLock) $sql .= ' FOR UPDATE';
        if (!$this->sql($sql, $params)->fetchColumn()) {
            throw new RecycleBinException('El catálogo cambió desde que se registró la eliminación.');
        }
    }

    public function hide(array $item, int $owner): void
    {
        if ($item['kind'] === 'file') {
            $data = json_decode($item['catalog'], true, 512, JSON_THROW_ON_ERROR);
            $this->sql('UPDATE FileS3 SET Found = 0 WHERE id_ = ? AND user_id_ = ?
                AND BINARY Ruta = ? AND BINARY Encriptado = ?', [$item['source_id'], $owner, $item['parent_path'], $data['physical']]);
        } else {
            $this->sql('UPDATE S3Folders SET Found = 0 WHERE id_ = ? AND user_id_ = ? AND BINARY Prefix = ?',
                [$item['source_id'], $owner, $item['object_key']]);
        }
    }

    public function resumeCatalog(array $item, int $owner, string $name): void
    {
        $data = json_decode($item['catalog'], true, 512, JSON_THROW_ON_ERROR);
        $access = $data['access'] === 'unlocked' && $data['hash'] !== null ? 'secure' : $data['access'];
        if ($item['kind'] === 'file') {
            $row = $this->sql('SELECT id_, Found FROM FileS3 WHERE user_id_ = ? AND Ruta = ? AND Encriptado = ? FOR UPDATE',
                [$owner, $item['parent_path'], $data['physical']])->fetch();
            if ($row && (int)$row['id_'] !== (int)$item['source_id']) {
                throw new RecycleBinException('El catálogo ya contiene otro archivo en esa clave.');
            }
            $this->sql("INSERT INTO FileS3 (Nombre, Encriptado, Tamano, Metadatos, Ruta, Found,
                AccessType, PasswordHash, SecureHint, SecureUpdatedAt, Fecha, user_id_)
                VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE Found = 1, Nombre = VALUES(Nombre), AccessType = VALUES(AccessType),
                    PasswordHash = VALUES(PasswordHash), SecureHint = VALUES(SecureHint),
                    SecureUpdatedAt = VALUES(SecureUpdatedAt)",
                [$name, $data['physical'], $item['size_bytes'], $data['metadata'], $item['parent_path'],
                    $access, $data['hash'], $data['hint'], $data['security_date'], $data['created_at'], $owner]);
        } else {
            $this->sql("INSERT INTO S3Folders (user_id_, Prefix, Nombre, ParentPrefix, Found,
                AccessType, PasswordHash, SecureHint, SecureUpdatedAt, CreatedAt)
                VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE Found = IF(BINARY Prefix = VALUES(Prefix), 1, Found),
                    Nombre = IF(BINARY Prefix = VALUES(Prefix), VALUES(Nombre), Nombre)",
                [$owner, $item['object_key'], $name, $item['parent_path'], $access,
                    $data['hash'], $data['hint'], $data['security_date'], $data['created_at']]);
            if (!$this->folderExists($owner, $item['object_key'])) {
                throw new RecycleBinException('La carpeta colisiona con otra ruta del catálogo.');
            }
        }
    }

    public function folderExists(int $owner, string $path): bool
    {
        return (bool)$this->sql('SELECT 1 FROM S3Folders WHERE user_id_ = ? AND Prefix = ?
            AND BINARY Prefix = ? AND Found = 1 LIMIT 1', [$owner, $path, $path])->fetchColumn();
    }

    public function conflict(int $owner, array $item, string $name): bool
    {
        $params = [$owner, $item['parent_path'], $name];
        return (bool)$this->sql('SELECT 1 FROM FileS3 WHERE user_id_ = ? AND Ruta = ?
            AND Nombre = ? AND Found = 1 LIMIT 1', $params)->fetchColumn()
            || (bool)$this->sql('SELECT 1 FROM S3Folders WHERE user_id_ = ? AND ParentPrefix = ?
            AND Nombre = ? AND Found = 1 LIMIT 1', $params)->fetchColumn();
    }

    public static function like(string $value): string
    {
        return strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }
}
