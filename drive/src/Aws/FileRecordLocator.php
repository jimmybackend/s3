<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Aws;

use ArcadeCloud\Drive\View\FileViewHelper;
use mysqli;
use RuntimeException;

final class FileRecordLocator
{
    public function __construct(private mysqli $db)
    {
    }

    public function requireReadableByKey(int $userId, string $requestedKey): array
    {
        if ($userId <= 0) {
            throw new RuntimeException('Usuario inválido.');
        }

        $key = $this->normalizeKey($requestedKey);
        if ($key === '') {
            throw new RuntimeException('Falta la clave del archivo.');
        }

        $slash = strrpos($key, '/');
        $route = $slash === false ? '' : substr($key, 0, $slash + 1);
        $basename = $slash === false ? $key : substr($key, $slash + 1);

        $stmt = $this->db->prepare(
            'SELECT id_, user_id_, Nombre, Ruta, Encriptado, Tamano, Fecha, Metadatos, AccessType, PasswordHash, SecureHint, Found '
            . 'FROM FileS3 '
            . 'WHERE user_id_ = ? AND Found = 1 '
            . 'AND ((Ruta = ? AND Encriptado = ?) OR Encriptado = ?) '
            . 'ORDER BY id_ DESC LIMIT 20'
        );
        if (!$stmt) {
            throw new RuntimeException('No se pudo validar el archivo: ' . $this->db->error);
        }

        $stmt->bind_param('isss', $userId, $route, $basename, $key);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $realKey = $this->normalizeKey(FileViewHelper::buildS3Key(
                (string)($row['Ruta'] ?? ''),
                (string)($row['Encriptado'] ?? '')
            ));
            if ($realKey !== $key) {
                continue;
            }

            $stmt->close();
            if (FileViewHelper::isLocked($row)) {
                throw new RuntimeException('El archivo está protegido. Desbloquéalo antes de usar servicios AWS.');
            }

            $row['_key'] = $realKey;
            return $row;
        }

        $stmt->close();
        throw new RuntimeException('Archivo no encontrado para este usuario.');
    }

    public function withEditorLock(string $scope, callable $operation): mixed
    {
        $lock = 'arcadecloud:text:' . substr(hash('sha256', $scope), 0, 40);
        $stmt = $this->db->prepare('SELECT GET_LOCK(?, 0) AS acquired');
        $stmt->bind_param('s', $lock);
        try {
            $stmt->execute();
            if ((int)($stmt->get_result()->fetch_assoc()['acquired'] ?? 0) !== 1) {
                throw new RuntimeException('Hay otro guardado activo. Reintenta en unos segundos.', 429);
            }
        } finally {
            $stmt->close();
        }
        try {
            return $operation();
        } finally {
            try {
                $stmt = $this->db->prepare('SELECT RELEASE_LOCK(?)');
                $stmt->bind_param('s', $lock);
                try {
                    $stmt->execute();
                } finally {
                    $stmt->close();
                }
            } catch (\Throwable) {
                error_log('[ArcadeCloud text editor] No se liberó el bloqueo mediante la conexión actual.');
            }
        }
    }

    public function assertEditorNameAvailable(int $userId, string $route, string $name, string $reserved): void
    {
        $stmt = $this->db->prepare(
            'SELECT id_ FROM FileS3 WHERE user_id_ = ? AND Ruta = ? AND Nombre = ? AND Found = 1 AND Encriptado NOT IN (?, ?) LIMIT 1'
        );
        $key = $route . $reserved;
        $stmt->bind_param('issss', $userId, $route, $name, $reserved, $key);
        try {
            $stmt->execute();
            if ($stmt->get_result()->fetch_assoc()) {
                throw new RuntimeException('Ya existe un archivo con ese nombre. Elige otro nombre.', 409);
            }
        } finally {
            $stmt->close();
        }
    }

    public function updateSize(int $userId, int $fileId, int $size, ?string $sha256 = null): void
    {
        if ($sha256 !== null) {
            $stmt = $this->db->prepare("UPDATE FileS3 SET Tamano = ?, Fecha = NOW(),
                Metadatos = CASE
                    WHEN Metadatos IS NULL OR Metadatos = '' THEN JSON_OBJECT('hash_sha256', ?)
                    WHEN JSON_VALID(Metadatos) AND LEFT(LTRIM(Metadatos), 1) = '{' THEN JSON_SET(Metadatos, '$.hash_sha256', ?)
                    ELSE Metadatos END
                WHERE id_ = ? AND user_id_ = ? AND Found = 1");
            if (!$stmt) throw new RuntimeException('No se pudo preparar la actualización de metadatos.');
            try {
                $stmt->bind_param('issii', $size, $sha256, $sha256, $fileId, $userId);
                if (!$stmt->execute()) throw new RuntimeException('No se pudieron actualizar los metadatos.');
            } finally {
                $stmt->close();
            }
            return;
        }
        $stmt = $this->db->prepare('UPDATE FileS3 SET Tamano = ?, Fecha = NOW() WHERE id_ = ? AND user_id_ = ? AND Found = 1');
        if (!$stmt) throw new RuntimeException('No se pudo preparar la actualización del tamaño.');
        try {
            $stmt->bind_param('iii', $size, $fileId, $userId);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo actualizar el tamaño.');
        } finally {
            $stmt->close();
        }
    }

    private function normalizeKey(string $key): string
    {
        $key = str_replace('\\', '/', trim($key));
        $key = preg_replace('~/+~', '/', $key) ?? $key;
        return ltrim($key, '/');
    }
}
