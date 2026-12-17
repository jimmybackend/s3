<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\RecycleBin;

use ArcadeCloud\Drive\Storage\FileRecordRepository;
use ArcadeCloud\Drive\Storage\FolderMutationRepository;
use ArcadeCloud\Drive\Storage\UserStoragePath;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;

final class RecycleBinService
{
    public function __construct(
        private RecycleCatalog $catalog,
        private VersionedObjects $objects,
        private FileRecordRepository $files,
        private FolderMutationRepository $folders,
        private UserStoragePath $paths,
    ) {
    }

    public static function enabled(): bool
    {
        return in_array(strtolower((string)getenv('ARCADECLOUD_RECYCLE_BIN_ENABLED')), ['1', 'true', 'yes', 'on'], true);
    }

    public function deleteFiles(int $owner, array $refs): array
    {
        if ($refs === [] || count($refs) > 500) {
            throw new RecycleBinException('Selecciona entre 1 y 500 archivos.');
        }

        $result = $this->catalog->locked($owner, function () use ($owner, $refs) {
            $files = [];
            foreach ($refs as $ref) {
                $file = $this->files->requireByRef($owner, $ref, false);
                $this->assertPath($owner, $file['_key']);
                $files[$file['id_']] = $file;
            }
            $single = count($files) === 1;
            $first = reset($files);
            $active = array_filter($files, static fn(array $file): bool => (int)$file['Found'] === 1);
            if ($active === []) {
                if ($single) {
                    $previous = $this->catalog->sql("SELECT o.id, o.state FROM DriveRecycleItems i
                        JOIN DriveRecycleOperations o ON o.id = i.operation_id WHERE o.owner_id = ?
                        AND i.kind = 'file' AND i.source_id = ? AND i.object_key = ?
                        AND i.state = 'available' ORDER BY i.id DESC LIMIT 1",
                        [$owner, $first['id_'], $first['_key']])->fetch();
                    if ($previous) return ['operation_id' => $previous['id'], 'id' => (int)$first['id_'],
                        'key_s3' => $first['_key'], 'total' => 1, 'state' => $previous['state']];
                }
                throw new RecycleBinException('Los archivos seleccionados ya no están disponibles.');
            }
            foreach ($active as $file) $this->objects->verifyPolicy($file['_key']);
            $id = $this->catalog->transaction(function () use ($owner, $single, $first, $active) {
                $id = $this->createOperation($owner, $single ? 'file' : 'selection',
                    $single ? $first['_key'] : '', $single ? $first['Nombre'] : 'Selección de archivos');
                foreach ($active as $file) $this->catalog->snapshotFile($id, $owner, $file);
                return $id;
            });
            return ['operation_id' => $id, 'id' => $single ? (int)$first['id_'] : null,
                'key_s3' => $single ? $first['_key'] : null, 'total' => count($active), 'state' => 'deleting'];
        });
        if (count($refs) === 1 && $result['state'] === 'deleting') {
            $result['state'] = $this->advance($owner, $result['operation_id'], 1)['state'];
        }
        return $result;
    }

    public function deleteFolder(int $owner, string $prefix): array
    {
        $this->assertPath($owner, $prefix);
        return $this->catalog->locked($owner, function () use ($owner, $prefix) {
            $folder = $this->folders->requireActive($owner, $prefix);
            $this->objects->verifyPolicy($prefix);
            $id = $this->catalog->transaction(function () use ($owner, $prefix, $folder) {
                $id = $this->createOperation($owner, 'folder', $prefix, $folder['Nombre']);
                $this->catalog->snapshotFolder($id, $owner, $prefix);
                return $id;
            });
            return ['operation_id' => $id, 'state' => 'deleting', 'parent' => $folder['ParentPrefix']];
        });
    }

    private function createOperation(int $owner, string $kind, string $path, string $name): string
    {
        $running = $this->catalog->sql("SELECT id FROM DriveRecycleOperations WHERE owner_id = ?
            AND state IN ('deleting','restoring') LIMIT 1", [$owner])->fetchColumn();
        if ($running) throw new RecycleBinException('Reanuda primero la operación pendiente desde la papelera.');
        $id = bin2hex(random_bytes(16));
        $this->catalog->sql('INSERT INTO DriveRecycleOperations (id, owner_id, actor_id, kind, root_path, name)
            VALUES (?, ?, ?, ?, ?, ?)', [$id, $owner, $owner, $kind, $path, $name]);
        return $id;
    }

    public function advance(int $owner, string $id, int $limit = 10): array
    {
        return $this->catalog->locked($owner, function () use ($owner, $id, $limit) {
            $operation = $this->catalog->operation($id, $owner);
            if ($operation['state'] === 'deleting') {
                $this->advanceDeletion($operation, $owner, max(1, min(20, $limit)));
            } elseif ($operation['state'] === 'restoring') {
                $this->advanceRestore($operation, $owner, max(1, min(20, $limit)));
            }
            return $this->status($owner, $id);
        });
    }

    private function advanceDeletion(array $operation, int $owner, int $limit): void
    {
        $id = $operation['id'];
        if ($operation['kind'] === 'folder' && !(int)$operation['manifest_checked']) {
            [$objects, $token] = $this->objects->activePage($operation['root_path'], $operation['scan_token']);
            foreach ($objects as $object) {
                $known = $this->catalog->sql('SELECT 1 FROM DriveRecycleItems WHERE operation_id = ?
                    AND object_key = ? LIMIT 1', [$id, $object['Key']])->fetchColumn();
                if (!$known) {
                    $this->catalog->sql("UPDATE DriveRecycleOperations SET state = 'review' WHERE id = ?", [$id]);
                    return;
                }
            }
            $this->catalog->sql('UPDATE DriveRecycleOperations SET scan_token = ?, manifest_checked = ? WHERE id = ?',
                [$token, (int)($token === null), $id]);
            if ($token !== null) return;
        }

        $items = $this->catalog->sql("SELECT * FROM DriveRecycleItems WHERE operation_id = ?
            AND state IN ('pending','prepared') ORDER BY id DESC LIMIT $limit", [$id])->fetchAll();
        foreach ($items as $item) {
            try {
                $this->deleteItem($owner, $item);
            } catch (RecycleBinException $error) {
                $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'review' WHERE id = ?", [$item['id']]);
                error_log('[RecycleBin] ' . $error->getMessage());
            }
        }

        $counts = $this->counts($id);
        if (($counts['pending'] ?? 0) + ($counts['prepared'] ?? 0) > 0) return;
        $available = ($counts['available'] ?? 0) > 0;
        $state = ($counts['review'] ?? 0) > 0 ? ($available ? 'partial' : 'review') : 'available';
        $this->catalog->sql('UPDATE DriveRecycleOperations o SET state = ?,
            deleted_at = (SELECT MIN(i.deleted_at) FROM DriveRecycleItems i WHERE i.operation_id = o.id),
            estimated_expiry = DATE_ADD((SELECT MIN(i.deleted_at) FROM DriveRecycleItems i
                WHERE i.operation_id = o.id), INTERVAL 30 DAY) WHERE id = ?', [$state, $id]);
    }

    private function deleteItem(int $owner, array $item): void
    {
        $key = $item['object_key'];
        $this->assertPath($owner, $key);
        $this->objects->verifyPolicy($key);
        if ($item['state'] === 'pending') $this->catalog->assertSource($owner, $item);
        $head = $this->objects->head($key);
        $version = (string)($head['VersionId'] ?? 'null');
        $etag = (string)($head['ETag'] ?? '');
        $marker = $item['delete_marker'];

        if ($marker === null && $head === null && $item['kind'] === 'folder' && $item['state'] === 'pending') {
            $this->finishDelete($owner, $item);
            return;
        }
        if ($marker === null) {
            if ($head === null || $etag === '' ||
                ($item['state'] === 'prepared' && ($version !== $item['source_version'] || $etag !== $item['etag']))) {
                throw new RecycleBinException('La versión activa cambió o quedó una eliminación sin confirmar.');
            }
            if ($item['state'] === 'pending') {
                $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'prepared', source_version = ?, etag = ?,
                    size_bytes = ?, mime = ? WHERE id = ?", [$version, $etag, (int)$head['ContentLength'],
                    $head['ContentType'] ?? null, $item['id']]);
            }

            $marker = $this->objects->delete($key, $etag);
            $this->catalog->sql('UPDATE DriveRecycleItems SET delete_marker = ?, deleted_at = UTC_TIMESTAMP() WHERE id = ?',
                [$marker, $item['id']]);
            $item['source_version'] = $version;
        }
        $top = $this->objects->latest($key);
        $previous = ($top['marker'] ?? false) && $top['VersionId'] === $marker
            ? $this->objects->latest($key, $marker) : null;
        if ($previous === null || $previous['marker'] || $previous['VersionId'] !== $item['source_version']) {
            throw new RecycleBinException('El marcador registrado no precede a la versión esperada.');
        }
        $this->finishDelete($owner, $item);
    }

    private function finishDelete(int $owner, array $item): void
    {
        $this->catalog->transaction(function () use ($owner, $item) {
            $this->catalog->assertSource($owner, $item, underLock: true);
            $this->catalog->hide($item, $owner);
            $this->catalog->sql('UPDATE DriveRecycleOperations SET changed_at = UTC_TIMESTAMP(6)
                WHERE id = ?', [$item['operation_id']]);
            $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'available',
                deleted_at = COALESCE(deleted_at, UTC_TIMESTAMP()) WHERE id = ?", [$item['id']]);
        });
    }

    public function beginRestore(
        int $owner, string $id, string $name = '', bool $keepBoth = false, string $destination = '',
        bool $rebuild = false, int $itemId = 0
    ): array {
        return $this->catalog->locked($owner, function () use ($owner, $id, $name, $keepBoth, $destination, $rebuild, $itemId) {
            $operation = $this->catalog->operation($id, $owner);
            if (in_array($operation['state'], ['restored', 'restoring', 'expired'], true)) return $this->status($owner, $id);
            if (!in_array($operation['state'], ['available', 'partial'], true)) {
                throw new RecycleBinException('La operación no tiene elementos disponibles para restaurar.');
            }
            if ($name !== '' && (mb_strlen($name, 'UTF-8') > 255 || $name === '.' || $name === '..'
                || preg_match('~[\\x00-\\x1f/\\\\\\\\]~', $name))) {
                throw new RecycleBinException('El nombre propuesto no es válido.');
            }
            if ($itemId > 0 && $operation['kind'] !== 'selection') {
                throw new RecycleBinException('Selecciona una operación de archivos válida.');
            }
            if ($itemId === 0 && ($name !== '' || $keepBoth || $destination !== '' || $rebuild) && $operation['kind'] === 'selection') {
                throw new RecycleBinException('Abre la selección para cambiar el nombre o la ubicación de un archivo.');
            }
            $root = $this->catalog->sql('SELECT * FROM DriveRecycleItems WHERE operation_id = ?'
                . ($itemId > 0 ? " AND id = ? AND state = 'available'" : '') . ' ORDER BY id LIMIT 1',
                $itemId > 0 ? [$id, $itemId] : [$id])->fetch();
            if (!$root || ($this->counts($id)['available'] ?? 0) === 0) {
                throw new RecycleBinException('No quedan elementos disponibles en esa selección.');
            }
            if ($destination !== '') {
                $destination = $this->validateDestination($owner, $destination);
                $root['parent_path'] = $destination;
            } elseif ($rebuild) {
                $this->rebuildParent($owner, $root['parent_path']);
            }
            $this->validateParent($owner, $root);
            if ($keepBoth) {
                $name = $this->alternateName($owner, $root);
            }
            if (($operation['kind'] !== 'selection' || $itemId > 0) && $this->catalog->conflict($owner, $root, $name ?: $root['name'])) {
                throw new RecycleBinException('Ya existe un elemento con ese nombre. Puedes conservar ambos o indicar otro nombre.');
            }
            $target = null;
            if ($destination !== '') {
                $codec = new StorageObjectNameCodec();
                $target = $destination . ($operation['kind'] === 'folder'
                    ? $codec->createFolderObjectName($name ?: $root['name']) . '/'
                    : $codec->createFileObjectName($name ?: $root['name']));
                $this->assertPath($owner, $target);
            }
            $this->catalog->sql("UPDATE DriveRecycleOperations SET state = 'restoring', restore_name = ?,
                restore_target = ?, restore_item_id = ? WHERE id = ?", [$name !== '' ? $name : null, $target, $itemId ?: null, $id]);
            return $this->status($owner, $id);
        });
    }

    private function advanceRestore(array $operation, int $owner, int $limit): void
    {
        $id = $operation['id'];
        $itemId = $operation['restore_item_id'];
        $items = $this->catalog->sql("SELECT * FROM DriveRecycleItems WHERE operation_id = ?
            AND state IN ('available','restoring')" . ($itemId === null ? '' : ' AND id = ?')
            . " ORDER BY id LIMIT $limit", $itemId === null ? [$id] : [$id, $itemId])->fetchAll();
        foreach ($items as $item) {
            if ($itemId !== null) $operation['root_path'] = $item['object_key'];
            $name = $item['object_key'] === $operation['root_path'] ? ($operation['restore_name'] ?? $item['name']) : $item['name'];
            try {
                $this->restoreItem($owner, $operation, $item, $name);
            } catch (RecycleBinException $error) {
                $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'review' WHERE id = ? AND state IN ('available','restoring')",
                    [$item['id']]);
                error_log('[RecycleBin] ' . $error->getMessage());
            }
        }
        $counts = $this->counts($id);
        if (($counts['available'] ?? 0) + ($counts['restoring'] ?? 0) > 0) {
            if ($itemId !== null) {
                $this->catalog->sql("UPDATE DriveRecycleOperations SET state = 'partial', restore_item_id = NULL WHERE id = ?", [$id]);
            }
            return;
        }
        $state = ($counts['review'] ?? 0) > 0 || (($counts['expired'] ?? 0) > 0 && ($counts['restored'] ?? 0) > 0)
            ? 'partial' : (($counts['restored'] ?? 0) > 0 ? 'restored' : 'expired');
        $this->catalog->sql('UPDATE DriveRecycleOperations SET state = ?, restored_at = UTC_TIMESTAMP() WHERE id = ?',
            [$state, $id]);
    }

    private function restoreItem(int $owner, array $operation, array $source, string $name): void
    {
        $resuming = $source['state'] === 'restoring';
        $this->assertPath($owner, $source['object_key']);
        $item = $this->destinationItem($operation, $source);
        $this->assertPath($owner, $item['object_key']);
        $this->validateParent($owner, $item);

        if (!$resuming && $this->catalog->conflict($owner, $item, $name)) {
            throw new RecycleBinException('El nombre ya está ocupado en el destino.');
        }
        if ($source['delete_marker'] !== null) {
            $this->objects->verifyPolicy($item['object_key']);
            $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'restoring' WHERE id = ?", [$item['id']]);
            $available = $operation['restore_target'] === null
                ? $this->objects->restore($source['object_key'], $source['delete_marker'], $source['source_version'], $resuming)
                : $this->copyToDestination($source, $item['object_key']);
            if (!$available) {
                $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'expired', catalog = NULL,
                    source_version = NULL, delete_marker = NULL, etag = NULL WHERE id = ?", [$item['id']]);
                return;
            }
        }
        $this->catalog->transaction(function () use ($owner, $item, $name) {
            $this->catalog->resumeCatalog($item, $owner, $name);
            $this->catalog->sql('UPDATE DriveRecycleOperations SET changed_at = UTC_TIMESTAMP(6)
                WHERE id = ?', [$item['operation_id']]);
            $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'restored', restored_at = UTC_TIMESTAMP(),
                catalog = NULL, etag = NULL WHERE id = ?", [$item['id']]);
        });
    }

    private function copyToDestination(array $source, string $key): bool
    {
        $active = $this->objects->head($key);
        $version = $source['restored_version'];
        if ($version === null) {
            if ($active !== null) {
                throw new RecycleBinException('El destino está ocupado o una copia anterior quedó sin confirmación.');
            }
            $version = $this->objects->copyVersion($source['object_key'], $key, $source['delete_marker'], $source['source_version']);
            if ($version === null) return false;
            $this->catalog->sql('UPDATE DriveRecycleItems SET restored_version = ? WHERE id = ?', [$version, $source['id']]);
            $active = $this->objects->head($key);
        }
        if (($active['VersionId'] ?? null) !== $version) {
            throw new RecycleBinException('S3 no confirmó como activa la copia de restauración.');
        }
        return true;
    }

    private function destinationItem(array $operation, array $item): array
    {
        $target = $operation['restore_target'];
        if ($target === null) return $item;
        $item['object_key'] = $target . substr($item['object_key'], strlen($operation['root_path']));
        $path = rtrim($item['object_key'], '/');
        $item['parent_path'] = substr($path, 0, (int)strrpos($path, '/') + 1);
        if ($item['kind'] === 'file') {
            $data = json_decode($item['catalog'], true, 512, JSON_THROW_ON_ERROR);
            $data['physical'] = basename($path);
            $item['catalog'] = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $item['source_id'] = 0;
            if (mb_strlen($item['parent_path'], 'UTF-8') > 256) {
                throw new RecycleBinException('La ruta supera el límite del catálogo de archivos.');
            }
        }
        return $item;
    }

    private function validateDestination(int $owner, string $path): string
    {
        $root = $this->paths->rootForUser($owner);
        if ($path !== $root) {
            $this->assertPath($owner, $path);
            $candidate = $path;
            while ($candidate !== $root) {
                $valid = $this->catalog->sql("SELECT 1 FROM S3Folders WHERE user_id_ = ? AND Prefix = ?
                    AND BINARY Prefix = ? AND Found = 1 AND AccessType = 'normal' LIMIT 1",
                    [$owner, $candidate, $candidate])->fetchColumn();
                if (!str_ends_with($candidate, '/') || !$valid) {
                    throw new RecycleBinException('Selecciona una carpeta existente y autorizada.');
                }
                $candidate = substr($candidate, 0, (int)strrpos(rtrim($candidate, '/'), '/') + 1);
            }
        }
        return $path;
    }

    private function rebuildParent(int $owner, string $parent): void
    {
        $root = $this->paths->rootForUser($owner);
        if ($root === $parent) return;
        $this->assertPath($owner, $parent);
        $segments = explode('/', trim(substr($parent, strlen($root)), '/'));
        $this->catalog->transaction(function () use ($owner, $root, $segments) {
            $path = $root;
            foreach ($segments as $segment) {
                $next = $path . $segment . '/';
                if (!$this->catalog->folderExists($owner, $next)) {
                    $record = $this->catalog->sql("SELECT i.* FROM DriveRecycleItems i
                        JOIN DriveRecycleOperations o ON o.id = i.operation_id WHERE o.owner_id = ?
                        AND i.kind = 'folder' AND i.object_key = ? AND i.catalog IS NOT NULL
                        ORDER BY i.id DESC LIMIT 1", [$owner, $next])->fetch();
                    $data = $record ? json_decode($record['catalog'], true, 512, JSON_THROW_ON_ERROR) : null;
                    if (!$record || $data['access'] !== 'normal' || $this->catalog->conflict($owner, $record, $record['name'])) {
                        throw new RecycleBinException('La ruta original requiere una carpeta nueva o una ubicación alternativa.');
                    }
                    $this->catalog->resumeCatalog($record, $owner, $record['name']);
                }
                $path = $next;
            }
        });
    }

    public function destinations(int $owner, string $parent, int $page = 1): array
    {
        $root = $this->paths->rootForUser($owner);
        $parent = $this->validateDestination($owner, $parent ?: $root);
        $page = max(1, min(2000, $page));
        $offset = ($page - 1) * 25;
        $rows = $this->catalog->sql("SELECT Prefix AS path, Nombre AS name FROM S3Folders
            WHERE user_id_ = ? AND ParentPrefix = ? AND BINARY ParentPrefix = ? AND Found = 1 AND AccessType = 'normal'
            ORDER BY Nombre, id_ LIMIT 26 OFFSET $offset", [$owner, $parent, $parent])->fetchAll();
        $up = $parent === $root ? null : substr($parent, 0, (int)strrpos(rtrim($parent, '/'), '/') + 1);
        return ['parent' => $parent, 'up' => $up, 'folders' => array_slice($rows, 0, 25),
            'page' => $page, 'more' => count($rows) > 25];
    }

    private function validateParent(int $owner, array $item): void
    {
        $root = $this->paths->rootForUser($owner);
        if ($item['parent_path'] !== $root) {
            $this->assertPath($owner, $item['parent_path']);
            if (!$this->catalog->folderExists($owner, $item['parent_path'])) {
                throw new RecycleBinException('La carpeta original ya no está disponible.');
            }
        }
    }

    private function alternateName(int $owner, array $item): string
    {
        $dot = $item['kind'] === 'file' ? strrpos($item['name'], '.') : false;
        $extension = $dot !== false && $dot > 0 ? substr($item['name'], $dot) : '';
        $stem = $extension === '' ? $item['name'] : substr($item['name'], 0, $dot);
        for ($n = 1; $n <= 100; $n++) {
            $suffix = ' (restaurado ' . $n . ')' . $extension;
            if (mb_strlen($suffix, 'UTF-8') >= 255) {
                throw new RecycleBinException('Indica un nombre más corto para restaurar.');
            }
            $candidate = mb_substr($stem, 0, 255 - mb_strlen($suffix, 'UTF-8'), 'UTF-8') . $suffix;
            if (!$this->catalog->conflict($owner, $item, $candidate)) return $candidate;
        }
        throw new RecycleBinException('Indica un nombre disponible para restaurar.');
    }

    private function assertPath(int $owner, string $key): void
    {
        $root = $this->paths->rootForUser($owner);
        $tail = substr($key, strlen($root));
        if ($owner <= 0 || !str_starts_with($key, $root) || $tail === '' || strlen($key) > 1024
            || str_contains($tail, '//') || str_contains($tail, '\\')
            || preg_match('~(?:^|/)\\.{1,2}(?:/|$)|[\\x00-\\x1f]~', $tail)) {
            throw new RecycleBinException('La clave queda fuera del espacio autorizado.');
        }
    }

    public function listing(int $owner, string $query, string $kind, string $period, string $sort, int $page): array
    {
        $conditions = ["o.owner_id = ?", "o.state IN ('deleting','available','restoring','partial','review')"];
        $params = [$owner];
        if ($query !== '') {
            $conditions[] = "(o.name LIKE ? ESCAPE '!' OR (o.kind = 'selection' AND EXISTS
                (SELECT 1 FROM DriveRecycleItems m WHERE m.operation_id = o.id AND m.name LIKE ? ESCAPE '!')))";
            $pattern = '%' . RecycleCatalog::like(mb_substr($query, 0, 255, 'UTF-8')) . '%';
            array_push($params, $pattern, $pattern);
        }
        if ($kind === 'file') {
            $conditions[] = "o.kind IN ('file','selection')";
        } elseif (in_array($kind, ['folder', 'selection'], true)) {
            $conditions[] = 'o.kind = ?';
            $params[] = $kind;
        }
        $periods = ['today' => [0, 0], 'yesterday' => [1, 1], 'week' => [2, 7],
            'fortnight' => [8, 15], 'month' => [16, 30]];
        if (isset($periods[$period])) {
            [$from, $to] = $periods[$period];
            $date = new \DateTimeImmutable('today', new \DateTimeZone('America/Mexico_City'));
            $conditions[] = 'o.deleted_at >= ? AND o.deleted_at < ?';
            foreach ([$date->modify("-$to days"), $date->modify((1 - $from) . ' days')] as $boundary) {
                $params[] = $boundary->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            }
        }
        $where = implode(' AND ', $conditions);
        $order = match ($sort) {
            'name' => 'o.name ASC',
            'size' => 'logical_bytes DESC',
            default => 'COALESCE(o.deleted_at, o.created_at) DESC',
        };
        $page = max(1, min(2000, $page));
        $offset = ($page - 1) * 25;
        $items = $this->catalog->sql("SELECT o.id, o.name, o.kind, o.state, o.root_path, o.deleted_at,
            o.estimated_expiry, (SELECT SUM(i.size_bytes) FROM DriveRecycleItems i
                WHERE i.operation_id = o.id AND i.state = 'available') AS logical_bytes,
            (SELECT i.parent_path FROM DriveRecycleItems i WHERE i.operation_id = o.id ORDER BY i.id LIMIT 1) AS parent_path,
            (SELECT COUNT(*) FROM DriveRecycleItems i WHERE i.operation_id = o.id) AS manifest_items,
            (SELECT COUNT(*) FROM DriveRecycleItems i WHERE i.operation_id = o.id AND i.state NOT IN
                ('pending','prepared')) AS processed_deletion,
            (SELECT COUNT(*) FROM DriveRecycleItems i WHERE i.operation_id = o.id AND i.state IN
                ('restored','expired','review')) AS processed_restore
            FROM DriveRecycleOperations o WHERE $where ORDER BY $order, o.id DESC LIMIT 26 OFFSET $offset", $params)->fetchAll();

        $totals = $this->catalog->sql("SELECT COUNT(*) AS elements, COALESCE(SUM(i.size_bytes),0) AS logical_bytes
            FROM DriveRecycleOperations o JOIN DriveRecycleItems i ON i.operation_id = o.id
            WHERE o.owner_id = ? AND o.state IN ('available','partial','restoring')
            AND i.state IN ('available','restoring')", [$owner])->fetch();
        foreach ($items as &$item) {
            $item['location'] = $item['parent_path'] ?: $this->paths->rootForUser($owner);
            if ($item['kind'] === 'selection') $item['location'] = 'Varias ubicaciones';
            unset($item['parent_path'], $item['root_path']);
        }
        unset($item);
        return ['items' => array_slice($items, 0, 25), 'more' => count($items) > 25, 'page' => $page, 'totals' => $totals];
    }

    /** Read only S3; archive catalog payload exclusively after a confirmed missing version. */
    public function reconcileExpired(int $limit = 30): int
    {
        $limit = max(1, min(100, $limit));
        $ids = $this->catalog->sql("SELECT i.id, i.operation_id, o.owner_id
            FROM DriveRecycleOperations o JOIN DriveRecycleItems i ON i.operation_id = o.id
            WHERE o.state IN ('available','partial') AND o.estimated_expiry <= UTC_TIMESTAMP()
                AND i.state = 'available' AND i.deleted_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)
            ORDER BY i.last_checked ASC, i.id LIMIT $limit")->fetchAll();
        $expired = 0;
        foreach ($ids as $reference) {
            try {
                $expired += $this->catalog->locked((int)$reference['owner_id'], function () use ($reference) {
                    $item = $this->catalog->sql("SELECT * FROM DriveRecycleItems WHERE id = ? AND state = 'available'",
                        [$reference['id']])->fetch();
                    if (!$item) return 0;
                    $virtualParentNeeded = $item['source_version'] === null && $this->catalog->sql(
                        "SELECT 1 FROM DriveRecycleItems WHERE operation_id = ? AND state = 'available'
                        AND source_version IS NOT NULL LIMIT 1", [$item['operation_id']]
                    )->fetchColumn();
                    if ($virtualParentNeeded || ($item['source_version'] !== null
                        && $this->objects->head($item['object_key'], $item['source_version']) !== null)) {
                        $this->catalog->sql('UPDATE DriveRecycleItems SET last_checked = UTC_TIMESTAMP() WHERE id = ?', [$item['id']]);
                        return 0;
                    }
                    $this->catalog->transaction(function () use ($item) {
                        $this->catalog->sql("UPDATE DriveRecycleItems SET state = 'expired', catalog = NULL,
                            source_version = NULL, delete_marker = NULL, etag = NULL WHERE id = ?", [$item['id']]);
                        $counts = $this->counts($item['operation_id']);
                        if (($counts['available'] ?? 0) === 0) {
                            $state = ($counts['review'] ?? 0) + ($counts['restored'] ?? 0) > 0 ? 'partial' : 'expired';
                            $this->catalog->sql('UPDATE DriveRecycleOperations SET state = ? WHERE id = ?', [$state, $item['operation_id']]);
                        }
                    });
                    return 1;
                });
            } catch (RecycleBinException) {
                // Another recycle-bin request owns this user's lock.
            }
        }
        return $expired;
    }

    private function counts(string $id): array
    {
        return $this->catalog->sql('SELECT state, COUNT(*) FROM DriveRecycleItems
            WHERE operation_id = ? GROUP BY state', [$id])->fetchAll(\PDO::FETCH_KEY_PAIR);
    }

    public function selectionItems(int $owner, string $id, int $page): array
    {
        $operation = $this->catalog->operation($id, $owner);
        if ($operation['kind'] !== 'selection') throw new RecycleBinException('La operación no contiene una selección.');
        $page = max(1, min(25, $page));
        $offset = ($page - 1) * 25;
        $rows = $this->catalog->sql("SELECT id, name, state, size_bytes, parent_path FROM DriveRecycleItems
            WHERE operation_id = ? ORDER BY id LIMIT 26 OFFSET $offset", [$id])->fetchAll();
        return ['items' => array_slice($rows, 0, 25), 'more' => count($rows) > 25, 'page' => $page];
    }

    public function status(int $owner, string $id): array
    {
        $op = $this->catalog->operation($id, $owner);
        $details = $this->catalog->sql("SELECT name, state FROM DriveRecycleItems WHERE operation_id = ?
            AND state IN ('review','expired') ORDER BY id LIMIT 50", [$id])->fetchAll();
        return ['state' => $op['state'], 'operation_id' => $id, 'counts' => $this->counts($id), 'issues' => $details];
    }
}
