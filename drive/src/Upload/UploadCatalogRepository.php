<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Upload;

use mysqli;
use RuntimeException;

final class UploadCatalogRepository
{
    public function __construct(private mysqli $db)
    {
    }

    public function isContentBlocked(string $sha256): bool
    {
        $sha256 = strtolower(trim($sha256));
        if (str_starts_with($sha256, 'sha256:')) $sha256 = substr($sha256, 7);
        if (!preg_match('/\A[a-f0-9]{64}\z/', $sha256)) {
            throw new RuntimeException('Huella SHA-256 de subida inválida.');
        }
        $contentId = 'sha256:' . $sha256;
        $stmt = $this->db->prepare(
            "SELECT 1 FROM FederationModerationBlocks WHERE ContentId=? AND Status='active' LIMIT 1"
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo consultar la lista de contenido bloqueado: ' . $this->db->error);
        }
        $stmt->bind_param('s', $contentId);
        $stmt->execute();
        $stmt->store_result();
        $blocked = $stmt->num_rows > 0;
        $stmt->close();
        return $blocked;
    }

    public function findActiveObject(int $userId, string $route, string $key): ?array
    {
        $stmt = $this->db->prepare('SELECT id_,Tamano,Metadatos,AccessType,PasswordHash FROM FileS3 WHERE user_id_=? AND Ruta=? AND Encriptado=? AND Found=1 LIMIT 1');
        if (!$stmt) throw new RuntimeException('No se pudo reconciliar el archivo.');
        try {
            $stmt->bind_param('iss', $userId, $route, $key);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo reconciliar el archivo.');
            return $stmt->get_result()->fetch_assoc() ?: null;
        } finally {
            $stmt->close();
        }
    }

    public function insert(array $row): int
    {
        $sql = "
            INSERT INTO FileS3
                (Nombre, Encriptado, Tamano, Metadatos, Ruta, Found, AccessType, PasswordHash, SecureHint, SecureUpdatedAt, Fecha, user_id_)
            VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar el registro de FileS3: ' . $this->db->error);
        }

        $nombre = (string)($row['Nombre'] ?? '');
        $encriptado = (string)($row['Encriptado'] ?? '');
        $tamano = (int)($row['Tamano'] ?? 0);
        $metadatos = array_key_exists('Metadatos', $row) ? $row['Metadatos'] : null;
        $ruta = (string)($row['Ruta'] ?? '');
        $found = (int)($row['Found'] ?? 1);
        $accessType = (string)($row['AccessType'] ?? 'normal');
        $passwordHash = $row['PasswordHash'] ?? null;
        $secureHint = $row['SecureHint'] ?? null;
        $secureUpdatedAt = $row['SecureUpdatedAt'] ?? null;
        $fecha = (string)($row['Fecha'] ?? date('Y-m-d H:i:s'));
        $userId = (int)($row['user_id_'] ?? 0);

        $stmt->bind_param(
            'ssississsssi',
            $nombre,
            $encriptado,
            $tamano,
            $metadatos,
            $ruta,
            $found,
            $accessType,
            $passwordHash,
            $secureHint,
            $secureUpdatedAt,
            $fecha,
            $userId
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('No se pudo registrar FileS3: ' . $error);
        }

        $id = (int)$stmt->insert_id;
        $stmt->close();
        return $id;
    }

    public function ensureFolder(
        int $userId,
        string $prefix,
        string $name,
        ?string $parentPrefix
    ): void {
        $stmt = $this->db->prepare(
            "INSERT INTO S3Folders
                (user_id_, Prefix, Nombre, ParentPrefix, Found, AccessType, CreatedAt, UpdatedAt)
             VALUES
                (?, ?, ?, ?, 1, 'normal', NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                Nombre = VALUES(Nombre),
                ParentPrefix = VALUES(ParentPrefix),
                Found = 1,
                UpdatedAt = NOW()"
        );

        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar el registro S3Folders: ' . $this->db->error);
        }

        $stmt->bind_param('isss', $userId, $prefix, $name, $parentPrefix);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('No se pudo registrar la carpeta de subida: ' . $error);
        }

        $stmt->close();
    }

    public function upsertCompletedMultipart(
        int $userId,
        string $visibleName,
        string $physicalName,
        int $size,
        string $metadata,
        string $route,
        string $uploadedAt
    ): void {
        $stmt = $this->db->prepare(
            "INSERT INTO FileS3
                (Nombre, Encriptado, Tamano, Metadatos, Ruta, Found, AccessType, Fecha, user_id_)
             VALUES
                (?, ?, ?, ?, ?, 1, 'normal', ?, ?)
             ON DUPLICATE KEY UPDATE
                Nombre = VALUES(Nombre),
                Tamano = VALUES(Tamano),
                Metadatos = VALUES(Metadatos),
                Ruta = VALUES(Ruta),
                Fecha = VALUES(Fecha),
                Found = 1"
        );

        if (!$stmt) {
            throw new RuntimeException('No se pudo preparar el registro FileS3: ' . $this->db->error);
        }

        $stmt->bind_param(
            'ssisssi',
            $visibleName,
            $physicalName,
            $size,
            $metadata,
            $route,
            $uploadedAt,
            $userId
        );

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'Archivo completado en S3 pero no registrado en FileS3: ' . $error
            );
        }

        $stmt->close();
    }
}
