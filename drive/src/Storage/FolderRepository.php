<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Storage;

use mysqli;
use RuntimeException;

final class FolderRepository
{
    public function __construct(private mysqli $db)
    {
    }

    /** Direct children only, using existing ownership and hierarchy columns. */
    public function listChildrenPage(int $userId, string $parent, int $limit, int $offset): array
    {
        $stmt = $this->db->prepare('SELECT Prefix, Nombre FROM S3Folders WHERE user_id_ = ? AND ParentPrefix = ? AND Found = 1 ORDER BY Nombre, Prefix LIMIT ? OFFSET ?');
        if (!$stmt) throw new RuntimeException('No se pudo consultar carpetas.');
        $limit = max(1, min(100, $limit)); $offset = max(0, $offset);
        $stmt->bind_param('isii', $userId, $parent, $limit, $offset);
        $stmt->execute(); $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        return $rows;
    }

    public function findVisibleChild(int $userId, string $parent, string $name): ?string
    {
        $stmt = $this->db->prepare("SELECT Prefix,AccessType FROM S3Folders
            WHERE user_id_=? AND ParentPrefix=? AND Nombre=? AND Found=1 LIMIT 2");
        if (!$stmt) throw new RuntimeException('No se pudo localizar la carpeta de destino.');
        try {
            $stmt->bind_param('iss', $userId, $parent, $name);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo localizar la carpeta de destino.');
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            if (count($rows) > 1 || ($rows !== [] && $rows[0]['AccessType'] !== 'normal')) {
                throw new RuntimeException('La carpeta de destino está protegida o es ambigua.');
            }
            return $rows[0]['Prefix'] ?? null;
        } finally {
            $stmt->close();
        }
    }

    /** All direct children, never the descendants of the requested folder. */
    public function listDirectChildren(int $userId, string $parent): array
    {
        $stmt = $this->db->prepare('SELECT Prefix, ParentPrefix, Nombre FROM S3Folders WHERE user_id_ = ? AND ParentPrefix = ? AND Found = 1 ORDER BY Nombre, Prefix');
        if (!$stmt) throw new RuntimeException('No se pudo consultar carpetas.');
        try {
            $stmt->bind_param('is', $userId, $parent);
            $stmt->execute();
            return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } finally {
            $stmt->close();
        }
    }

    /** Exact catalog keys for the requested route and its ancestors. */
    public function listRowsByPrefixes(int $userId, array $prefixes): array
    {
        $prefixes = array_values(array_unique($prefixes));
        if ($userId <= 0 || $prefixes === []) return [];
        $rows = [];
        foreach (array_chunk($prefixes, 100) as $batch) {
            $marks = implode(',', array_fill(0, count($batch), '?'));
            $stmt = $this->db->prepare("SELECT Prefix, ParentPrefix, Nombre FROM S3Folders WHERE user_id_ = ? AND Found = 1 AND Prefix IN ({$marks})");
            if (!$stmt) throw new RuntimeException('No se pudo consultar la ruta de carpetas.');
            try {
                $params = array_merge([$userId], $batch);
                $stmt->bind_param('i' . str_repeat('s', count($batch)), ...$params);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($row = $result->fetch_assoc()) $rows[] = $row;
            } finally {
                $stmt->close();
            }
        }
        return $rows;
    }

    public function listPrefixesUnder(int $userId, string $basePrefix): array
    {
        $stmt = $this->db->prepare(
            "SELECT Prefix
             FROM S3Folders
             WHERE user_id_ = ?
               AND Found = 1
               AND (Prefix = ? OR Prefix LIKE CONCAT(?, '%'))
             ORDER BY Prefix ASC"
        );

        if (!$stmt) {
            throw new RuntimeException(
                'No se pudo preparar la consulta de carpetas: ' . $this->db->error
            );
        }

        $stmt->bind_param('iss', $userId, $basePrefix, $basePrefix);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'No se pudo consultar las carpetas: ' . $error
            );
        }

        $result = $stmt->get_result();
        $prefixes = [];

        while ($row = $result->fetch_assoc()) {
            $prefix = trim((string)($row['Prefix'] ?? ''));
            if ($prefix !== '') {
                $prefixes[] = $prefix;
            }
        }

        $stmt->close();
        return $prefixes;
    }

    /**
     * Filas activas del árbol del usuario.
     *
     * Prefix/ParentPrefix siguen siendo identificadores físicos internos;
     * Nombre es la etiqueta visible que debe mostrarse al usuario.
     */
    public function listHierarchyRows(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT Prefix, ParentPrefix, Nombre
             FROM S3Folders
             WHERE user_id_ = ?
               AND Found = 1
             ORDER BY LENGTH(Prefix) ASC, Prefix ASC"
        );

        if (!$stmt) {
            throw new RuntimeException(
                'No se pudo preparar la jerarquía de carpetas: ' . $this->db->error
            );
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException(
                'No se pudo consultar la jerarquía de carpetas: ' . $error
            );
        }

        $result = $stmt->get_result();
        $rows = [];

        while ($row = $result->fetch_assoc()) {
            $prefix = trim((string)($row['Prefix'] ?? ''));
            if ($prefix === '') {
                continue;
            }

            $rows[] = [
                'Prefix' => $prefix,
                'ParentPrefix' => isset($row['ParentPrefix']) ? (string)$row['ParentPrefix'] : null,
                'Nombre' => trim((string)($row['Nombre'] ?? '')),
            ];
        }

        $stmt->close();
        return $rows;
    }

    /** @return list<string> */
    public function suggestPrefixes(int $userId, string $rootPrefix, string $query, int $limit): array
    {
        $like = '%' . addcslashes($query, "\\%_") . '%';
        $stmt = $this->db->prepare(
            "SELECT Prefix FROM S3Folders
             WHERE user_id_ = ? AND Found = 1
               AND (Prefix LIKE ? ESCAPE '\\\\' OR Nombre LIKE ? ESCAPE '\\\\')
             ORDER BY (Prefix LIKE CONCAT(?, '%')) DESC, LENGTH(Prefix) ASC, Prefix ASC
             LIMIT ?"
        );
        if (!$stmt) throw new RuntimeException('No se pudo preparar el autocompletado: ' . $this->db->error);
        $direct = rtrim($rootPrefix, '/') . '/' . ltrim($query, '/');
        $stmt->bind_param('issssi', $userId, $rootPrefix, $like, $like, $direct, $limit);
        if (!$stmt->execute()) {
            $error = $stmt->error; $stmt->close();
            throw new RuntimeException('No se pudo autocompletar carpetas: ' . $error);
        }
        $result = $stmt->get_result(); $prefixes = [];
        while ($row = $result->fetch_assoc()) $prefixes[] = (string)$row['Prefix'];
        $stmt->close();
        return $prefixes;
    }
}
