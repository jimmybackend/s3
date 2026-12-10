<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Archive;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Mail\MailArchiveLayout;
use ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig;
use ArcadeCloud\Drive\View\FileViewHelper;
use RuntimeException;

final class MailArchiveStore
{
    public function __construct(private readonly DriveApplication $app)
    {
    }

    public function save(int $owner, int $account, int $revision, array $identity, array $source, ?string $destination): array
    {
        $quota = $this->requireEnabled();
        $path = stream_get_meta_data($source['stream'])['uri'] ?? null;
        $size = $source['length'] ?? null;
        if (!is_string($path) || !is_int($size) || $size < 0 || $size > $quota || filesize($path) !== $size) {
            throw new RuntimeException('Mail archive source unavailable.');
        }
        $hash = hash_file('sha256', $path, true);
        if (!is_string($hash)) throw new RuntimeException('Mail archive integrity unavailable.');
        $route = $this->destination($owner, $account, $source['kind'], $destination);
        $sourceId = hash('sha256', json_encode([$identity,$route], JSON_THROW_ON_ERROR), true);
        $name = mb_strcut($source['filename'],0,180,'UTF-8');
        $reserveName = $this->app->storageObjectNameCodec()->createFileObjectName($name);
        $repo = new MailArchiveObjectRepository($this->app->db(), $owner);
        $reservation = $repo->reserve($account, $revision, $sourceId, $hash, $route, $reserveName, $size, $quota);
        if ($reservation['catalog_id'] !== null) {
            $row = $this->app->uploadCatalogRepository()->findActiveObject($owner, $route, $reservation['object_name']);
            if ($row === null || (int)$row['id_'] !== (int)$reservation['catalog_id']) {
                throw new RuntimeException('El archivo archivado cambió de ubicación.');
            }
            return ['id'=>(string)$row['id_'], 'name'=>$name, 'stored'=>true];
        }
        $result = $this->app->singleUploadService()->upload(
            $path, $name, $route, $owner, 'application/octet-stream', $size, 'mail-cloud', 'manual-archive', $reservation['object_name']
        );
        $repo->complete($account, $sourceId, $result['id']);
        $this->app->storageUsageService()->invalidate($owner);
        return ['id'=>(string)$result['id'], 'name'=>$name, 'stored'=>true];
    }

    public function directories(int $owner, ?string $requested, int $page): array
    {
        $this->requireEnabled();
        $root = $this->app->userStoragePath()->rootForUser($owner);
        $route = $requested ?? $root;
        if ($route !== $root) $this->destination($owner, 0, 'message', $route);
        $rows = $this->app->folderRepository()->listChildrenPage($owner, $route, 31, ($page - 1) * 30);
        return [
            'route'=>$route,
            'parent'=>$route === $root ? null : rtrim(dirname(rtrim($route, '/')), '/').'/',
            'more'=>count($rows) > 30,
            'folders'=>array_map(static fn(array $row): array=>['route'=>$row['Prefix'], 'name'=>$row['Nombre']], array_slice($rows, 0, 30)),
        ];
    }

    private function requireEnabled(): int
    {
        $config = MailDesktopConfig::load();
        $quota = $config['archive']['quota_bytes'] ?? null;
        if (($config['enabled'] ?? false) !== true || ($config['runtime_enabled'] ?? false) !== true
            || ($config['archive']['enabled'] ?? false) !== true || !is_int($quota)) {
            throw new RuntimeException('Mail archive unavailable.');
        }
        return $quota;
    }

    private function destination(int $owner, int $account, string $kind, ?string $requested): string
    {
        if ($requested !== null) {
            $route = $this->app->uploadDestinationService()->resolve($owner, $requested);
            if ($route !== $requested) throw new RuntimeException('Invalid archive destination.');
            $this->requireWritable($owner, $route);
            return $route;
        }
        $layout = (new MailArchiveLayout($this->app->userStoragePath()))->destination($owner, $account, $kind);
        $route = $layout['root'];
        foreach ($layout['folders'] as $name) {
            $child = $this->findVisibleChild($owner, $route, $name);
            $route = $child ?? $this->app->folderMutationService()->create($owner, $route, $name)['ruta'];
        }
        return $route;
    }

    private function findVisibleChild(int $owner, string $parent, string $name): ?string
    {
        $stmt = $this->app->db()->prepare("SELECT Prefix,AccessType FROM S3Folders
            WHERE user_id_=? AND ParentPrefix=? AND Nombre=? AND Found=1 LIMIT 2");
        if (!$stmt) throw new RuntimeException('No se pudo localizar la carpeta de destino.');
        try {
            $stmt->bind_param('iss', $owner, $parent, $name);
            if (!$stmt->execute()) throw new RuntimeException('No se pudo localizar la carpeta de destino.');
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            if (count($rows) > 1 || ($rows !== [] && FileViewHelper::isLocked($rows[0]))) {
                throw new RuntimeException('La carpeta de destino está protegida o es ambigua.');
            }
            return $rows[0]['Prefix'] ?? null;
        } finally {
            $stmt->close();
        }
    }

    private function requireWritable(int $owner, string $route): void
    {
        $root = $this->app->userStoragePath()->rootForUser($owner);
        $stmt = $this->app->db()->prepare('SELECT ParentPrefix,AccessType FROM S3Folders WHERE user_id_=? AND Prefix=? AND Found=1 LIMIT 1');
        try {
            $stmt->bind_param('is', $owner, $route);
            for ($depth = 0; $depth < 64 && $route !== $root; $depth++) {
                if (!str_starts_with($route, $root) || !$stmt->execute() || !($row = $stmt->get_result()->fetch_assoc())
                    || FileViewHelper::isLocked($row) || !is_string($row['ParentPrefix']) || strlen($row['ParentPrefix']) >= strlen($route)) {
                    throw new RuntimeException('Archive destination unavailable.');
                }
                $route = $row['ParentPrefix'];
            }
            if ($route !== $root) throw new RuntimeException('Archive destination unavailable.');
        } finally {
            $stmt->close();
        }
    }
}
