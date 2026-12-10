<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Archive;

use ArcadeCloud\Drive\Core\DriveApplication;
use ArcadeCloud\Drive\Mail\Accounts\MailCredentialKeyring;
use ArcadeCloud\Drive\Mail\MailArchiveLayout;
use ArcadeCloud\Drive\Mail\Setup\MailDesktopConfig;
use ArcadeCloud\Drive\Mail\Transport\{MailMessageReader, MailparseMimeDecoder, ReadOnlyImapSession};
use ArcadeCloud\Drive\Mail\MailReaderUnavailable;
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
            $this->indexMessage($owner, $account, $sourceId, (int)$row['id_'], $identity, $source);
            return ['id'=>(string)$row['id_'], 'name'=>$name, 'stored'=>true];
        }
        $result = $this->app->singleUploadService()->upload(
            $path, $name, $route, $owner, 'application/octet-stream', $size, 'mail-cloud', 'manual-archive', $reservation['object_name']
        );
        $repo->complete($account, $sourceId, $result['id']);
        $this->indexMessage($owner, $account, $sourceId, $result['id'], $identity, $source);
        $this->app->storageUsageService()->invalidate($owner);
        return ['id'=>(string)$result['id'], 'name'=>$name, 'stored'=>true];
    }

    private function indexMessage(int $owner, int $account, string $sourceId, int $catalogId, array $identity, array $source): void
    {
        if (!in_array($source['kind'], ['received','sent'], true)) return;
        $stream = $source['stream'];
        if (!rewind($stream)) throw new RuntimeException('Mail history source unavailable.');
        $prefix = fread($stream, 16384);
        if ($prefix === false) throw new RuntimeException('Mail history source unavailable.');
        $end = strpos($prefix, "\r\n\r\n");
        $headers = $end === false ? [] : ReadOnlyImapSession::parseSummaryHeaders(substr($prefix, 0, $end + 4));
        (new MailHistoryIndex($this->app->db(), $owner))->record($account, $sourceId, $catalogId, $source['kind'], $identity, $headers);
    }

    public function history(int $owner, ?int $before): array
    {
        $this->requireEnabled();
        $page = (new MailHistoryIndex($this->app->db(), $owner))->page($before);
        $visible = [];
        foreach ($page['messages'] as $message) {
            try {
                $this->requireWritable($owner, $message['route']);
                unset($message['route']);
                $visible[] = $message;
            } catch (RuntimeException) {
                // The Drive folder may have been protected or removed since the copy was made.
            }
        }
        return ['messages'=>$visible, 'before'=>$page['before']];
    }

    public function readHistory(int $owner, int $catalogId, ?string $part): array
    {
        foreach (['mailparse','mbstring'] as $extension) {
            if (!extension_loaded($extension)) throw new MailReaderUnavailable($extension);
        }
        if ($part === null && !class_exists(\Dom\HTMLDocument::class)) throw new MailReaderUnavailable('dom');
        $source = $this->verifiedHistorySource($owner, $catalogId);
        $reader = new MailMessageReader(new MailparseMimeDecoder());
        try {
            if ($part === null) return $reader->preview($source);
            $target = tmpfile();
            if ($target === false) throw new RuntimeException('Attachment spool unavailable.');
            try {
                return $reader->extractAttachment($source, $part, $target) + ['stream'=>$target];
            } catch (\Throwable $error) {
                fclose($target);
                throw $error;
            }
        } finally {
            fclose($source);
        }
    }

    private function verifiedHistorySource(int $owner, int $catalogId, bool $immutable = false, ?string &$verifiedVersion = null): mixed
    {
        $this->requireEnabled();
        $reference = (new MailHistoryIndex($this->app->db(), $owner))->reference($catalogId);
        if ($reference === null || (int)$reference['bytes'] < 1 || (int)$reference['bytes'] > MailMessageReader::RAW_LIMIT) {
            throw new RuntimeException('Archived message unavailable.', 403);
        }
        $route = $reference['route'];
        $object = $reference['object_name'];
        $this->requireWritable($owner, $route);
        $catalog = $this->app->uploadCatalogRepository();
        $row = $catalog->findActiveObject($owner, $route, $object);
        if ($row === null || (int)$row['id_'] !== $catalogId || FileViewHelper::isLocked($row)
            || $catalog->isContentBlocked(bin2hex($reference['content_hash']))) {
            throw new RuntimeException('Archived message unavailable.', 403);
        }
        $version = $reference['version_id'] ?? null;
        if ($immutable) $version = $this->lockedVersion($route.$object, $version);
        $verifiedVersion = $version;
        $target = tmpfile();
        if ($target === false) throw new RuntimeException('Archive spool unavailable.');
        try {
            if (!(new MailBackupObjectReader($this->app->s3(), $this->app->bucket()))->read($route.$object, $target, (int)$reference['bytes'], $version)
                || !fflush($target)
                || !hash_equals($reference['content_hash'], (string)hash_file('sha256', stream_get_meta_data($target)['uri'], true))
                || !rewind($target)) {
                throw new RuntimeException('Archived message integrity unavailable.');
            }
            return $target;
        } catch (\Throwable $error) {
            fclose($target);
            throw $error;
        }
    }

    public function verifyReceipt(int $owner, int $account, int $after): array
    {
        $this->requireEnabled();
        $receipt = (new MailHistoryIndex($this->app->db(), $owner))->latestReceipt($account, $after);
        if ($receipt === null) return ['state'=>'no_new_archive', 'cursor'=>(string)$after];
        $id = (int)$receipt['catalog_id'];
        $this->historyProof($owner, $id, false);
        return ['state'=>'verified_s3', 'cursor'=>(string)$id, 'archived_at'=>$receipt['archived_at']];
    }

    public function historyProof(int $owner, int $catalogId, bool $immutable): array
    {
        $version = null;
        $source = $this->verifiedHistorySource($owner, $catalogId, $immutable, $version);
        try {
            $digest = hash_file('sha256', stream_get_meta_data($source)['uri'], true);
            if (!is_string($digest)) throw new RuntimeException('Archive digest unavailable.');
            return ['digest'=>$digest, 'version'=>$version];
        } finally {
            fclose($source);
        }
    }

    private function lockedVersion(string $key, ?string $previous): string
    {
        $request = ['Bucket'=>$this->app->bucket(), 'Key'=>$key];
        if ($previous !== null) $request['VersionId'] = $previous;
        $head = $this->app->s3()->headObject($request);
        $version = $head['VersionId'] ?? null;
        $date = $head['ObjectLockRetainUntilDate'] ?? null;
        $expires = $date instanceof \DateTimeInterface ? $date->getTimestamp() : (is_string($date) ? strtotime($date) : false);
        if (($head['ObjectLockMode'] ?? '') !== 'COMPLIANCE' || !is_string($version) || $version === '' || $version === 'null'
            || ($previous !== null && $version !== $previous) || strlen($version) > 1024
            || $expires === false || $expires <= time() + 60) {
            throw new RuntimeException('Se requiere una versión protegida y vigente del archivo en S3.');
        }
        return $version;
    }

    public function saveBackup(int $owner, int $account, int $revision, array $messageIdentity, array $source, MailCredentialKeyring $keys): array
    {
        $quota = $this->requireEnabled();
        $config = MailDesktopConfig::load();
        if (($config['backup']['enabled'] ?? false) !== true) throw new RuntimeException('Scheduled backup disabled.');
        $rawPath = stream_get_meta_data($source['stream'])['uri'] ?? null;
        $rawBytes = $source['length'] ?? null;
        if (!is_string($rawPath) || !is_int($rawBytes) || $rawBytes < 1 || filesize($rawPath) !== $rawBytes) {
            throw new RuntimeException('Mail backup source unavailable.');
        }
        $plainHash = hash_file('sha256', $rawPath, true);
        if (!is_string($plainHash)) throw new RuntimeException('Mail backup integrity unavailable.');

        $cipher = new MailBackupCipher();
        $size = $cipher->encodedSize($rawBytes);
        if ($size > $quota) throw new RuntimeException('La cuota de archivos de correo se agotó.', 413);
        $route = $this->destination($owner, $account, 'backup', null);
        $identity = hash('sha256', json_encode([$owner,$account,$messageIdentity], JSON_THROW_ON_ERROR), true);
        $identityHex = bin2hex($identity);
        $sourceId = hash('sha256', "backup\0" . $identity . $route, true);
        $codec = $this->app->storageObjectNameCodec();
        $name = 'Respaldo-' . $identityHex . '-' . $keys->activeKeyId() . '.acmail';
        $repo = new MailArchiveObjectRepository($this->app->db(), $owner);
        $reservation = $repo->reserve($account, $revision, $sourceId, $plainHash, $route,
            $codec->createFileObjectName($name), $size, $quota);
        $object = $reservation['object_name'];
        $name = $codec->recoverFileVisibleName($object);
        if ($name === null || !preg_match('/\ARespaldo-' . $identityHex . '-([A-Za-z0-9_-]{1,32})\.acmail\z/D', $name, $match)) {
            throw new RuntimeException('Reserved backup identity unavailable.');
        }
        if ($reservation['catalog_id'] !== null) {
            $row = $this->app->uploadCatalogRepository()->findActiveObject($owner, $route, $object);
            if ($row === null || (int)$row['id_'] !== (int)$reservation['catalog_id']) {
                throw new RuntimeException('El respaldo archivado cambió de ubicación.');
            }
            return ['id'=>(string)$row['id_'], 'name'=>$name];
        }

        $encoded = tmpfile();
        if ($encoded === false) throw new RuntimeException('Backup spool unavailable.');
        $key = null;
        try {
            $key = $keys->backupKey($owner, $account, $match[1]);
            $file = stream_get_meta_data($encoded)['uri'];
            if (!$reservation['new'] && (new MailBackupObjectReader($this->app->s3(), $this->app->bucket()))->read($route.$object, $encoded, $size)) {
                $verified = tmpfile();
                if ($verified === false) throw new RuntimeException('Backup verification spool unavailable.');
                try {
                    rewind($encoded);
                    if ($cipher->restore($encoded, $verified, $identity, $key) !== $rawBytes
                        || !fflush($verified)
                        || !hash_equals($plainHash, (string)hash_file('sha256', stream_get_meta_data($verified)['uri'], true))) {
                        throw new RuntimeException('Unconfirmed backup bytes do not match.');
                    }
                } finally {
                    fclose($verified);
                }
            } else {
                if (!rewind($source['stream']) || $cipher->encrypt($source['stream'], $encoded, $identity, $key) !== $rawBytes) {
                    throw new RuntimeException('Mail backup bytes changed.');
                }
            }
            if (!fflush($encoded) || fstat($encoded)['size'] !== $size) throw new RuntimeException('Backup size changed.');
            $result = $this->app->singleUploadService()->upload(
                $file, $name, $route, $owner, 'application/octet-stream', $size, 'mail-cloud', 'encrypted-backup', $object
            );
            $repo->complete($account, $sourceId, $result['id']);
            $this->app->storageUsageService()->invalidate($owner);
            return ['id'=>(string)$result['id'], 'name'=>$name];
        } finally {
            fclose($encoded);
            if (is_string($key)) sodium_memzero($key);
        }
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
