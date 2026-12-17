<?php
declare(strict_types=1);

namespace Aws\Exception {
    final class AwsException extends \RuntimeException
    {
        public function getStatusCode(): int { return 404; }
    }
}

namespace Aws\S3 {
    final class FixtureResult implements \ArrayAccess
    {
        public function __construct(private array $data) {}
        public function toArray(): array { return $this->data; }
        public function offsetExists(mixed $offset): bool { return isset($this->data[$offset]); }
        public function offsetGet(mixed $offset): mixed { return $this->data[$offset] ?? null; }
        public function offsetSet(mixed $offset, mixed $value): void { throw new \LogicException(); }
        public function offsetUnset(mixed $offset): void { throw new \LogicException(); }
    }

    final class S3Client
    {
        public array $objects = [];
        public array $calls = [];
        public ?string $failDelete = null;
        public ?\Closure $afterDelete = null;
        public ?string $failRestoreHead = null;
        public string $status = 'Enabled';
        public int $retention = 30;
        private int $sequence = 0;

        public function put(string $key): string
        {
            $version = 'v' . ++$this->sequence;
            $this->objects[$key] = [$version => false] + ($this->objects[$key] ?? []);
            return $version;
        }

        public function getBucketVersioning(array $params): FixtureResult
        {
            return new FixtureResult(['Status' => $this->status]);
        }

        public function getBucketLifecycleConfiguration(array $params): FixtureResult
        {
            return new FixtureResult(['Rules' => [['Status' => 'Enabled',
                'NoncurrentVersionExpiration' => ['NoncurrentDays' => $this->retention],
                'AbortIncompleteMultipartUpload' => ['DaysAfterInitiation' => 1],
                'Expiration' => ['ExpiredObjectDeleteMarker' => true]]]]);
        }

        public function headObject(array $params): FixtureResult
        {
            $key = $params['Key'];
            $versions = $this->objects[$key] ?? [];
            $version = $params['VersionId'] ?? array_key_first($versions);
            if ($this->failRestoreHead === $key && !isset($params['VersionId']) && isset($versions[$version]) && !$versions[$version]) {
                $this->failRestoreHead = null;
                throw new \RuntimeException('interrupted after marker removal');
            }
            if (!isset($versions[$version]) || $versions[$version]) throw new \Aws\Exception\AwsException();
            return new FixtureResult(['ETag' => '"' . $version . '"', 'VersionId' => $version,
                'ContentLength' => str_ends_with($key, '/') ? 0 : 444, 'ContentType' => 'application/octet-stream']);
        }

        public function listObjectVersions(array $params): FixtureResult
        {
            $keys = [];
            foreach ($this->objects as $key => $versions) {
                if ($versions !== [] && str_starts_with($key, $params['Prefix'])) $keys[$key] = $versions;
            }
            ksort($keys);
            foreach ($keys as $key => $versions) {
                $entries = array_keys($versions);
                $index = $key === ($params['KeyMarker'] ?? '') ? (int)array_search($params['VersionIdMarker'], $entries, true) + 1 : 0;
                if (!isset($entries[$index])) continue;
                $version = $entries[$index];
                return new FixtureResult([$versions[$version] ? 'DeleteMarkers' : 'Versions' =>
                    [['Key' => $key, 'VersionId' => $version, 'IsLatest' => $index === 0]]]);
            }
            return new FixtureResult([]);
        }

        public function listObjectsV2(array $params): FixtureResult
        {
            $keys = [];
            foreach ($this->objects as $key => $versions) {
                if ($versions && !reset($versions) && str_starts_with($key, $params['Prefix'])) $keys[] = ['Key' => $key];
            }
            return new FixtureResult(['Contents' => $keys]);
        }

        public function deleteObject(array $params): FixtureResult
        {
            $key = $params['Key'];
            $this->calls[] = $params;
            if (isset($params['VersionId'])) {
                if (($this->objects[$key][$params['VersionId']] ?? false) !== true) throw new \LogicException('attempted to delete data version');
                unset($this->objects[$key][$params['VersionId']]);
                return new FixtureResult([]);
            }
            if ($this->failDelete === $key) {
                $this->failDelete = null;
                throw new \RuntimeException('interrupted before delete');
            }
            $head = $this->headObject(['Key' => $key]);
            if (($params['IfMatch'] ?? null) !== $head['ETag']) throw new \LogicException('unguarded removal');
            $marker = 'm' . ++$this->sequence;
            $this->objects[$key] = [$marker => true] + $this->objects[$key];
            if ($this->afterDelete !== null) ($this->afterDelete)($key);
            return new FixtureResult(['DeleteMarker' => true, 'VersionId' => $marker]);
        }

        public function copyObject(array $params): FixtureResult
        {
            [$source, $version] = explode('?versionId=', $params['CopySource']);
            $key = explode('/', rawurldecode($source), 2)[1];
            $this->headObject(['Key' => $key, 'VersionId' => rawurldecode($version)]);
            if (($params['IfNoneMatch'] ?? '') !== '*' || !empty($this->objects[$params['Key']])) {
                throw new \LogicException('unguarded copy');
            }
            return new FixtureResult(['VersionId' => $this->put($params['Key'])]);
        }
    }
}

namespace {
    use ArcadeCloud\Drive\RecycleBin\RecycleBinException;
    use ArcadeCloud\Drive\RecycleBin\RecycleBinService;
    use ArcadeCloud\Drive\RecycleBin\RecycleCatalog;
    use ArcadeCloud\Drive\RecycleBin\VersionedObjects;
    use ArcadeCloud\Drive\Storage\FileRecordRepository;
    use ArcadeCloud\Drive\Storage\FolderMutationRepository;
    use ArcadeCloud\Drive\Storage\UserStoragePath;
    use ArcadeCloud\Drive\Security\SessionManager;
    use ArcadeCloud\Drive\Storage\StorageUsageService;
    use Aws\S3\S3Client;

    if (PHP_SAPI !== 'cli') exit(1);
    final class Config { public const RUTA_RAIZ = 'Data/'; }
    spl_autoload_register(static function (string $class): void {
        $prefix = 'ArcadeCloud\\Drive\\';
        if (!str_starts_with($class, $prefix)) return;
        require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    });

    function check(bool $ok, string $label): void
    {
        if (!$ok) throw new RuntimeException($label);
        echo "OK $label\n";
    }

    $port = filter_var(getenv('RECYCLE_TEST_DB_PORT'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
    if (!$port) throw new RuntimeException('Set RECYCLE_TEST_DB_PORT to a disposable local MariaDB instance.');
    $db = new PDO("mysql:host=127.0.0.1;port=$port;dbname=recycle_fixture;charset=utf8mb4", 'root', '',
        [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $legacy = new mysqli('127.0.0.1', 'root', '', 'recycle_fixture', $port);
    $s3 = new S3Client();
    $catalog = new RecycleCatalog($db);
    $service = new RecycleBinService($catalog, new VersionedObjects($s3, 'mock-bucket'),
        new FileRecordRepository($legacy), new FolderMutationRepository($legacy), new UserStoragePath());

    function fixtureFile(PDO $db, S3Client $s3, string $parent, string $key, string $name): int
    {
        $db->prepare('INSERT INTO FileS3 (Nombre,Encriptado,Tamano,Ruta,Found,user_id_) VALUES (?,?,444,?,1,2)')
            ->execute([$name, $key, $parent]);
        $s3->put($parent . $key);
        return (int)$db->lastInsertId();
    }

    function fixtureFolder(PDO $db, string $key, string $parent, string $name): void
    {
        $db->prepare('INSERT INTO S3Folders (user_id_,Prefix,ParentPrefix,Nombre,Found) VALUES (2,?,?,?,1)')
            ->execute([$key, $parent, $name]);
    }

    function complete(RecycleBinService $service, string $operation, int $batch = 3): array
    {
        for ($i = 0; $i < 20; $i++) {
            $status = $service->advance(2, $operation, $batch);
            if (!in_array($status['state'], ['deleting', 'restoring'], true)) return $status;
        }
        throw new RuntimeException('Operation did not finish');
    }

    $first = fixtureFile($db, $s3, 'Data2/', 'uno.txt', 'Uno');
    $original = array_key_first($s3->objects['Data2/uno.txt']);
    $_SESSION = [];
    putenv('ARCADECLOUD_RECYCLE_BIN_ENABLED=1');
    $usage = new StorageUsageService($legacy, new SessionManager());
    check($usage->getUsage(2)['bytes'] === 444, 'baseline catalog storage count');
    $operation = $service->deleteFiles(2, [$first]);
    check($usage->getUsage(2)['bytes'] === 0, 'worker catalog revision invalidates cached totals');
    check($operation['state'] === 'available' && $s3->objects['Data2/uno.txt'][$original] === false, 'delete records marker without removing bytes');
    try {
        $service->beginRestore(3, $operation['operation_id']);
        check(false, 'owner isolation');
    } catch (RecycleBinException) {
        check(true, 'owner isolation');
    }
    $s3->failRestoreHead = 'Data2/uno.txt';
    $service->beginRestore(2, $operation['operation_id']);
    try {
        $service->advance(2, $operation['operation_id']);
        check(false, 'injected restore interruption');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'interrupted after marker removal', 'restore interrupted after marker removal');
    }
    check(complete($service, $operation['operation_id'])['state'] === 'restored'
        && array_key_first($s3->objects['Data2/uno.txt']) === $original, 'restore resumes and original version becomes active');
    check($usage->getUsage(2)['bytes'] === 444, 'catalog storage count is restored');

    $second = fixtureFile($db, $s3, 'Data2/', 'dos.txt', 'Dos');
    $third = fixtureFile($db, $s3, 'Data2/', 'tres.txt', 'Tres');
    $selection = $service->deleteFiles(2, [$second, $third]);
    $s3->failDelete = 'Data2/dos.txt';
    try {
        $service->advance(2, $selection['operation_id']);
        check(false, 'injected delete interruption');
    } catch (RuntimeException $e) {
        check($e->getMessage() === 'interrupted before delete', 'batch deletion interrupted after one file');
    }
    check(complete($service, $selection['operation_id'])['counts']['available'] === 2, 'batch deletion resumes');
    check($service->listing(2, 'Tres', 'file', '', 'date', 1)['items'][0]['id'] === $selection['operation_id'],
        'search includes files deleted as part of a selection');
    $members = $service->selectionItems(2, $selection['operation_id'], 1)['items'];
    $service->beginRestore(2, $selection['operation_id'], itemId: (int)$members[0]['id']);
    check(complete($service, $selection['operation_id'])['counts']['restored'] === 1, 'single member of batch can be restored');
    $service->beginRestore(2, $selection['operation_id']);
    check(complete($service, $selection['operation_id'])['counts']['restored'] === 2, 'batch restoration');

    fixtureFolder($db, 'Data2/raiz/', 'Data2/', 'Raíz');
    fixtureFolder($db, 'Data2/raiz/vacia/', 'Data2/raiz/', 'Vacía');
    fixtureFolder($db, 'Data2/raiz/sub/', 'Data2/raiz/', 'Sub');
    fixtureFile($db, $s3, 'Data2/raiz/sub/', 'viviente.txt', 'Vivo');
    $prior = fixtureFile($db, $s3, 'Data2/raiz/sub/', 'anterior.txt', 'Anterior');
    $service->deleteFiles(2, [$prior]);
    $folder = $service->deleteFolder(2, 'Data2/raiz/');
    check(complete($service, $folder['operation_id'], 1)['counts']['available'] === 4, 'manifest preserves tree and empty folders, excludes prior deletion');
    $service->beginRestore(2, $folder['operation_id']);
    check(complete($service, $folder['operation_id'], 1)['counts']['restored'] === 4
        && !$catalog->folderExists(2, 'Data3/raiz/vacia/') && $catalog->folderExists(2, 'Data2/raiz/vacia/'),
        'folder restored in batches with correct ownership and hierarchy');

    $conflict = fixtureFile($db, $s3, 'Data2/', 'conflict.txt', 'Mismo');
    $op = $service->deleteFiles(2, [$conflict]);
    fixtureFile($db, $s3, 'Data2/', 'other.txt', 'Mismo');
    try {
        $service->beginRestore(2, $op['operation_id']);
        check(false, 'visible name collision');
    } catch (RecycleBinException) {
        check(true, 'visible name collision detected');
    }
    $service->beginRestore(2, $op['operation_id'], '', true);
    check(complete($service, $op['operation_id'])['state'] === 'restored', 'keep both resolves visible name conflict');

    fixtureFolder($db, 'Data2/destino/', 'Data2/', 'Destino');
    for ($i = 0; $i < 26; $i++) {
        fixtureFolder($db, 'Data2/destino/sub' . $i . '/', 'Data2/destino/', 'Subcarpeta ' . $i);
    }
    $destinations = $service->destinations(2, 'Data2/destino/', 1);
    check(count($destinations['folders']) === 25 && $destinations['more']
        && count($service->destinations(2, 'Data2/destino/', 2)['folders']) === 1,
        'destination picker paginates folders without excluding later children');
    $move = fixtureFile($db, $s3, 'Data2/', 'alt.txt', 'Alterno');
    $op = $service->deleteFiles(2, [$move]);
    $service->beginRestore(2, $op['operation_id'], 'Otro', false, 'Data2/destino/');
    check(complete($service, $op['operation_id'])['state'] === 'restored'
        && $catalog->sql("SELECT COUNT(*) FROM FileS3 WHERE Ruta = 'Data2/destino/' AND Nombre = 'Otro' AND Found = 1")->fetchColumn() === 1,
        'alternate destination uses exact-version server-side copy');

    fixtureFolder($db, 'Data2/padre/', 'Data2/', 'Padre');
    $child = fixtureFile($db, $s3, 'Data2/padre/', 'nieto.txt', 'Nieto');
    $childOp = $service->deleteFiles(2, [$child]);
    $parentOp = $service->deleteFolder(2, 'Data2/padre/');
    complete($service, $parentOp['operation_id']);
    try {
        $service->beginRestore(2, $childOp['operation_id']);
        check(false, 'missing parent');
    } catch (RecycleBinException) {
        check(true, 'missing original folder prompts for a decision');
    }
    $service->beginRestore(2, $childOp['operation_id'], rebuild: true);
    check(complete($service, $childOp['operation_id'])['state'] === 'restored'
        && $catalog->folderExists(2, 'Data2/padre/'), 'explicit parent reconstruction keeps child in original path');

    $expired = fixtureFile($db, $s3, 'Data2/', 'expired.txt', 'Expirado');
    $original = array_key_first($s3->objects['Data2/expired.txt']);
    $op = $service->deleteFiles(2, [$expired]);
    unset($s3->objects['Data2/expired.txt'][$original]);
    $service->beginRestore(2, $op['operation_id']);
    check(complete($service, $op['operation_id'])['state'] === 'expired', 'expired S3 version is detected without deleting the marker');

    $later = fixtureFile($db, $s3, 'Data2/', 'later.txt', 'Posterior');
    $op = $service->deleteFiles(2, [$later]);
    $next = $s3->put('Data2/later.txt');
    $service->beginRestore(2, $op['operation_id']);
    check(complete($service, $op['operation_id'])['counts']['review'] === 1
        && array_key_first($s3->objects['Data2/later.txt']) === $next, 'later S3 version remains active');

    $stale = fixtureFile($db, $s3, 'Data2/', 'stale.txt', 'Venció');
    $staleVersion = array_key_first($s3->objects['Data2/stale.txt']);
    $op = $service->deleteFiles(2, [$stale]);
    $catalog->sql("UPDATE DriveRecycleOperations SET estimated_expiry = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE id = ?",
        [$op['operation_id']]);
    $catalog->sql("UPDATE DriveRecycleItems SET deleted_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 31 DAY) WHERE operation_id = ?",
        [$op['operation_id']]);
    $before = count($s3->calls);
    check($service->reconcileExpired() === 0, 'estimated date alone does not remove recoverable entries');
    unset($s3->objects['Data2/stale.txt'][$staleVersion]);
    check($service->reconcileExpired() === 1 && $service->status(2, $op['operation_id'])['state'] === 'expired'
        && $before === count($s3->calls), 'expiry reconciliation only reads S3');

    fixtureFolder($db, 'Data2/inconsistente/', 'Data2/', 'Inconsistente');
    $s3->put('Data2/inconsistente/no-catalogado');
    $before = count($s3->calls);
    $op = $service->deleteFolder(2, 'Data2/inconsistente/');
    check(complete($service, $op['operation_id'])['state'] === 'review'
        && $before === count($s3->calls), 'folder preflight abstains when active objects lack catalog provenance');

    for ($i = 0; $i < 30; $i++) {
        $file = fixtureFile($db, $s3, 'Data2/', 'page-' . $i, 'Página ' . $i);
        $service->deleteFiles(2, [$file]);
    }
    $page = $service->listing(2, 'Página', 'file', '', 'name', 1);
    check(count($page['items']) === 25 && $page['more'] && count($service->listing(2, 'Página', 'file', '', 'name', 2)['items']) === 5,
        'database pagination and filters');

    $guarded = fixtureFile($db, $s3, 'Data2/', 'guarded.txt', 'Control de acceso');
    $s3->afterDelete = static function (string $key) use ($db, $guarded): void {
        if ($key === 'Data2/guarded.txt') {
            $db->prepare("UPDATE FileS3 SET AccessType = 'secure', PasswordHash = ? WHERE id_ = ?")
                ->execute([password_hash('fixture secured', PASSWORD_DEFAULT), $guarded]);
        }
    };
    $guardedOp = $service->deleteFiles(2, [$guarded]);
    $s3->afterDelete = null;
    check($guardedOp['state'] === 'review' && $service->status(2, $guardedOp['operation_id'])['counts']['review'] === 1,
        'permission change after S3 response blocks publishing an obsolete restore snapshot');

    $s3->retention = 1;
    try {
        (new VersionedObjects($s3, 'mock-bucket'))->verifyPolicy('Data2/probe');
        check(false, 'short lifecycle policy');
    } catch (RecycleBinException) {
        check(true, 'short lifecycle blocks enrollment');
    }
    echo 'Peak PHP allocated memory: ' . memory_get_peak_usage(true) . " bytes\n";
}
