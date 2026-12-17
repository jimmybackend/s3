<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Core;

use ArcadeCloud\Drive\Application\DrivePageService;
use ArcadeCloud\Drive\Application\FileKeyRotationService;
use ArcadeCloud\Drive\Application\FileListService;
use ArcadeCloud\Drive\Application\FileMutationService;
use ArcadeCloud\Drive\Application\MoveJobService;
use ArcadeCloud\Drive\Application\FolderMutationService;
use ArcadeCloud\Drive\Application\FolderQueryService;
use ArcadeCloud\Drive\Application\UploadDestinationService;
use ArcadeCloud\Drive\Aws\AwsCostService;
use ArcadeCloud\Drive\Aws\CostExplorerGateway;
use ArcadeCloud\Drive\Aws\Ec2Gateway;
use ArcadeCloud\Drive\Aws\FileRecordLocator;
use ArcadeCloud\Drive\Aws\PersonalAwsConfig;
use ArcadeCloud\Drive\Aws\PersonalTotpService;
use ArcadeCloud\Drive\Aws\RdsGateway;
use ArcadeCloud\Drive\Media\MediaPlaylistRepository;
use ArcadeCloud\Drive\Media\MediaPlaylistService;
use ArcadeCloud\Drive\Media\ThumbnailService;
use ArcadeCloud\Drive\RecycleBin\RecycleBinService;
use ArcadeCloud\Drive\RecycleBin\RecycleCatalog;
use ArcadeCloud\Drive\RecycleBin\VersionedObjects;
use PDO;
use ArcadeCloud\Drive\Security\AuthenticationRepository;
use ArcadeCloud\Drive\Security\AuthenticationService;
use ArcadeCloud\Drive\Security\PasswordChangeService;
use ArcadeCloud\Drive\Security\PersonalToolAccessService;
use ArcadeCloud\Drive\Security\SessionManager;
use ArcadeCloud\Drive\Security\UserDirectoryRepository;
use ArcadeCloud\Drive\Security\UserProfileRepository;
use ArcadeCloud\Drive\Security\UserProfileService;
use ArcadeCloud\Drive\Sharing\ShareAccessService;
use ArcadeCloud\Drive\Sharing\ShareFileRepository;
use ArcadeCloud\Drive\Sharing\ShareLinkService;
use ArcadeCloud\Drive\Sharing\ShareObjectStorage;
use ArcadeCloud\Drive\Sharing\ShareTokenStore;
use ArcadeCloud\Drive\Storage\FileRecordRepository;
use ArcadeCloud\Drive\Storage\FolderMutationRepository;
use ArcadeCloud\Drive\Storage\FolderRepository;
use ArcadeCloud\Drive\Storage\MoveJobStore;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use ArcadeCloud\Drive\Storage\StorageUsageService;
use ArcadeCloud\Drive\Storage\UserStoragePath;
use ArcadeCloud\Drive\Storage\UserStorageProvisioner;
use ArcadeCloud\Drive\Upload\AdminMultipartUploadService;
use ArcadeCloud\Drive\Upload\PublicDropzoneUploadService;
use ArcadeCloud\Drive\Upload\PublicSharedBrowserRepository;
use ArcadeCloud\Drive\Upload\PublicSharedBrowserService;
use ArcadeCloud\Drive\Upload\SingleUploadService;
use ArcadeCloud\Drive\Upload\UploadCatalogRepository;
use ArcadeCloud\Drive\Upload\UploadTaskStore;
use ArcadeCloud\Drive\View\FolderTreeRenderer;
use Aws\S3\S3Client;
use mysqli;

final class DriveApplication
{
    private mysqli $db;
    private S3Client $s3;
    private string $bucket;
    private ?\UploadFactory $uploadFactory = null;
    private ?SessionManager $session = null;
    private ?AuthenticationRepository $authenticationRepository = null;
    private ?AuthenticationService $authenticationService = null;
    private ?UserProfileRepository $userProfileRepository = null;
    private ?UserProfileService $userProfileService = null;
    private ?PasswordChangeService $passwordChangeService = null;
    private ?CostExplorerGateway $costExplorerGateway = null;
    private ?AwsCostService $awsCostService = null;
    private ?PersonalAwsConfig $personalAwsConfig = null;
    private ?PersonalToolAccessService $personalToolAccessService = null;
    private ?PersonalTotpService $personalTotpService = null;
    private ?FileRecordLocator $fileRecordLocator = null;
    private ?FileRecordRepository $fileRecordRepository = null;
    private ?FileMutationService $fileMutationService = null;
    private ?RecycleBinService $recycleBin = null;
    private ?MoveJobStore $moveJobStore = null;
    private ?MoveJobService $moveJobService = null;
    private ?FileKeyRotationService $fileKeyRotationService = null;
    private ?FolderRepository $folderRepository = null;
    private ?FolderMutationRepository $folderMutationRepository = null;
    private ?FolderMutationService $folderMutationService = null;
    private ?FolderQueryService $folderQueryService = null;
    private ?MediaPlaylistRepository $mediaPlaylistRepository = null;
    private ?MediaPlaylistService $mediaPlaylistService = null;
    private ?ThumbnailService $thumbnailService = null;
    private ?UploadCatalogRepository $uploadCatalogRepository = null;
    private ?UploadTaskStore $uploadTaskStore = null;
    private ?SingleUploadService $singleUploadService = null;
    private ?UserDirectoryRepository $userDirectoryRepository = null;
    private ?AdminMultipartUploadService $adminMultipartUploadService = null;
    private ?PublicDropzoneUploadService $publicDropzoneUploadService = null;
    private ?PublicSharedBrowserRepository $publicSharedBrowserRepository = null;
    private ?PublicSharedBrowserService $publicSharedBrowserService = null;
    private ?FileListService $fileListService = null;
    private ?DrivePageService $drivePageService = null;
    private ?UploadDestinationService $uploadDestinationService = null;
    private ?StorageUsageService $storageUsageService = null;
    private ?UserStoragePath $userStoragePath = null;
    private ?UserStorageProvisioner $userStorageProvisioner = null;
    private ?StorageObjectNameCodec $storageObjectNameCodec = null;
    private ?ShareFileRepository $shareFileRepository = null;
    private ?ShareTokenStore $shareTokenStore = null;
    private ?ShareObjectStorage $shareObjectStorage = null;
    private ?ShareLinkService $shareLinkService = null;
    private ?ShareAccessService $shareAccessService = null;

    private function __construct(mysqli $db)
    {
        $this->db = $db;
        $this->s3 = \Config::getS3();
        $this->bucket = \Config::getBucket();
    }

    public static function boot(mysqli $db): self
    {
        return new self($db);
    }

    public function db(): mysqli
    {
        return $this->db;
    }

    public function s3(): S3Client
    {
        return $this->s3;
    }

    public function bucket(): string
    {
        return $this->bucket;
    }

    public function ec2Gateway(?string $region = null): Ec2Gateway
    {
        return new Ec2Gateway($region ?? \Config::getRegion());
    }

    public function rdsGateway(?string $region = null): RdsGateway
    {
        return new RdsGateway($region ?? \Config::getRegion());
    }

    public function session(): SessionManager
    {
        return $this->session ??= new SessionManager(function (string $email, int $userId, string $fingerprint): bool {
            $user = $this->authenticationRepository()->findUserByEmail($email);
            return $user !== null && (int)$user['id'] === $userId && $user['userstatus'] === 'Activo'
                && $fingerprint !== '' && hash_equals($fingerprint, hash('sha256', (string)$user['password']));
        });
    }

    public function authenticationRepository(): AuthenticationRepository
    {
        return $this->authenticationRepository ??= new AuthenticationRepository($this->db);
    }

    public function authenticationService(): AuthenticationService
    {
        return $this->authenticationService ??= new AuthenticationService(
            $this->authenticationRepository(),
            $this->session()
        );
    }

    public function userProfileRepository(): UserProfileRepository
    {
        return $this->userProfileRepository ??= new UserProfileRepository($this->db);
    }

    public function userProfileService(): UserProfileService
    {
        return $this->userProfileService ??= new UserProfileService(
            $this->userProfileRepository(),
            $this->s3,
            $this->bucket,
            $this->userStoragePath()
        );
    }

    public function passwordChangeService(): PasswordChangeService
    {
        return $this->passwordChangeService ??= new PasswordChangeService(
            $this->userProfileRepository()
        );
    }

    public function costExplorerGateway(): CostExplorerGateway
    {
        return $this->costExplorerGateway ??= new CostExplorerGateway(
            \Config::getAwsCredentials(),
            'us-east-1'
        );
    }

    public function awsCostService(): AwsCostService
    {
        return $this->awsCostService ??= new AwsCostService($this->costExplorerGateway());
    }

    public function personalAwsConfig(): PersonalAwsConfig
    {
        if ($this->personalAwsConfig === null) {
            $path = trim((string)(getenv('ARCADECLOUD_PERSONAL_AWS_CONFIG') ?: ''));
            if ($path === '') $path = '/etc/arcadecloud-drive/personal-aws.json';
            $this->personalAwsConfig = new PersonalAwsConfig($path);
        }
        return $this->personalAwsConfig;
    }

    public function personalToolAccessService(): PersonalToolAccessService
    {
        return $this->personalToolAccessService ??= new PersonalToolAccessService(
            $this->session(),
            $this->personalAwsConfig(),
            1
        );
    }

    public function personalTotpService(): PersonalTotpService
    {
        return $this->personalTotpService ??= new PersonalTotpService($this->personalAwsConfig());
    }

    public function fileRecordLocator(): FileRecordLocator
    {
        return $this->fileRecordLocator ??= new FileRecordLocator($this->db);
    }

    public function fileRecordRepository(): FileRecordRepository
    {
        return $this->fileRecordRepository ??= new FileRecordRepository($this->db);
    }

    public function fileMutationService(): FileMutationService
    {
        return $this->fileMutationService ??= new FileMutationService(
            $this->fileRecordRepository(),
            $this->s3,
            $this->bucket,
            recycleBin: RecycleBinService::enabled() ? fn() => $this->recycleBin() : null
        );
    }

    public function recycleBin(): RecycleBinService
    {
        if ($this->recycleBin === null) {
            $db = new PDO(
                'mysql:host=' . getenv('DB_HOST') . ';port=' . (getenv('DB_PORT') ?: '3306')
                    . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4',
                (string)getenv('DB_USER'),
                (string)getenv('DB_PASSWORD'),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 5]
            );
            $db->exec("SET time_zone = '+00:00'");
            $this->recycleBin = new RecycleBinService(
                new RecycleCatalog($db), new VersionedObjects($this->s3, $this->bucket),
                $this->fileRecordRepository(), $this->folderMutationRepository(), $this->userStoragePath()
            );
        }
        return $this->recycleBin;
    }

    public function moveJobStore(): MoveJobStore
    {
        if ($this->moveJobStore === null) {
            $directory = trim((string)(getenv('ARCADECLOUD_MOVE_JOB_DIR') ?: ''));
            if ($directory === '') {
                $directory = sys_get_temp_dir() . '/arcadecloud-drive-move-jobs';
            }
            $this->moveJobStore = new MoveJobStore($directory);
        }
        return $this->moveJobStore;
    }

    public function moveJobService(): MoveJobService
    {
        return $this->moveJobService ??= new MoveJobService(
            $this->fileMutationService(),
            $this->folderMutationService(),
            $this->fileRecordRepository(),
            $this->folderMutationRepository(),
            $this->userStoragePath(),
            $this->moveJobStore()
        );
    }

    public function fileKeyRotationService(): FileKeyRotationService
    {
        return $this->fileKeyRotationService ??= new FileKeyRotationService(
            $this->db,
            $this->s3,
            $this->bucket,
            $this->fileRecordLocator(),
            $this->storageObjectNameCodec()
        );
    }

    public function folderRepository(): FolderRepository
    {
        return $this->folderRepository ??= new FolderRepository($this->db);
    }

    public function folderMutationRepository(): FolderMutationRepository
    {
        return $this->folderMutationRepository ??= new FolderMutationRepository($this->db);
    }

    public function folderMutationService(): FolderMutationService
    {
        return $this->folderMutationService ??= new FolderMutationService(
            $this->folderMutationRepository(),
            $this->userStoragePath(),
            $this->storageObjectNameCodec(),
            $this->s3,
            $this->bucket,
            RecycleBinService::enabled() ? fn() => $this->recycleBin() : null
        );
    }

    public function folderQueryService(): FolderQueryService
    {
        return $this->folderQueryService ??= new FolderQueryService(
            $this->folderRepository(),
            $this->userStoragePath()
        );
    }

    public function mediaPlaylistRepository(): MediaPlaylistRepository
    {
        return $this->mediaPlaylistRepository ??= new MediaPlaylistRepository($this->db);
    }

    public function mediaPlaylistService(): MediaPlaylistService
    {
        return $this->mediaPlaylistService ??= new MediaPlaylistService(
            $this->mediaPlaylistRepository(),
            $this->userStoragePath()
        );
    }

    public function thumbnailService(): ThumbnailService
    {
        return $this->thumbnailService ??= new ThumbnailService(
            $this->db,
            $this->s3,
            $this->bucket,
            sys_get_temp_dir() . '/arcadecloud-drive-thumbnails'
        );
    }

    public function uploadFactory(): \UploadFactory
    {
        if ($this->uploadFactory === null) {
            require_once dirname(__DIR__, 2) . '/upload/UploadFactory.php';
            $this->uploadFactory = new \UploadFactory(
                $this->db,
                $this->s3,
                $this->bucket,
                $this->storageObjectNameCodec(),
                $this->session(),
                \UploadStateStore::defaultDirectory()
            );
        }
        return $this->uploadFactory;
    }

    public function uploadCatalogRepository(): UploadCatalogRepository
    {
        return $this->uploadCatalogRepository ??= new UploadCatalogRepository($this->db);
    }

    public function uploadTaskStore(): UploadTaskStore
    {
        if ($this->uploadTaskStore === null) {
            $directory = trim((string)(getenv('ARCADECLOUD_UPLOAD_TASK_DIR') ?: ''));
            if ($directory === '') {
                $directory = sys_get_temp_dir() . '/arcadecloud-drive-upload-tasks';
            }
            $this->uploadTaskStore = new UploadTaskStore($directory);
        }
        return $this->uploadTaskStore;
    }

    public function singleUploadService(): SingleUploadService
    {
        return $this->singleUploadService ??= new SingleUploadService(
            $this->s3,
            $this->bucket,
            $this->uploadCatalogRepository(),
            $this->storageObjectNameCodec()
        );
    }

    public function userDirectoryRepository(): UserDirectoryRepository
    {
        return $this->userDirectoryRepository ??= new UserDirectoryRepository($this->db);
    }

    public function adminMultipartUploadService(): AdminMultipartUploadService
    {
        return $this->adminMultipartUploadService ??= new AdminMultipartUploadService(
            $this->userDirectoryRepository(),
            $this->userStorageProvisioner(),
            $this->uploadCatalogRepository(),
            $this->s3,
            $this->bucket,
            sys_get_temp_dir() . '/arcadecloud-public-upload-state',
            $this->uploadTaskStore()
        );
    }

    public function publicDropzoneUploadService(): PublicDropzoneUploadService
    {
        return $this->publicDropzoneUploadService ??= new PublicDropzoneUploadService(
            $this->s3,
            $this->bucket,
            (string)\Config::RUTA_COMPARTIDA,
            $this->storageObjectNameCodec(),
            $this->uploadCatalogRepository()
        );
    }

    public function publicSharedBrowserRepository(): PublicSharedBrowserRepository
    {
        return $this->publicSharedBrowserRepository ??= new PublicSharedBrowserRepository($this->db);
    }

    public function publicSharedBrowserService(): PublicSharedBrowserService
    {
        return $this->publicSharedBrowserService ??= new PublicSharedBrowserService(
            $this->s3,
            $this->bucket,
            (string)\Config::RUTA_COMPARTIDA,
            $this->publicSharedBrowserRepository()
        );
    }

    public function userStoragePath(): UserStoragePath
    {
        return $this->userStoragePath ??= new UserStoragePath();
    }

    public function storageObjectNameCodec(): StorageObjectNameCodec
    {
        return $this->storageObjectNameCodec ??= new StorageObjectNameCodec();
    }

    public function fileListService(): FileListService
    {
        return $this->fileListService ??= new FileListService($this->db);
    }

    public function drivePageService(): DrivePageService
    {
        return $this->drivePageService ??= new DrivePageService(
            $this->fileListService(),
            $this->userStoragePath()
        );
    }

    public function uploadDestinationService(): UploadDestinationService
    {
        return $this->uploadDestinationService ??= new UploadDestinationService(
            $this->db,
            $this->userStoragePath()
        );
    }

    public function storageUsageService(): StorageUsageService
    {
        return $this->storageUsageService ??= new StorageUsageService(
            $this->db,
            $this->session()
        );
    }

    public function userStorageProvisioner(): UserStorageProvisioner
    {
        return $this->userStorageProvisioner ??= new UserStorageProvisioner(
            $this->db,
            $this->s3,
            $this->bucket,
            $this->userStoragePath()
        );
    }

    public function folderTreeRenderer(int $userId): FolderTreeRenderer
    {
        return new FolderTreeRenderer($this->db, $userId, $this->userStoragePath());
    }

    public function shareFileRepository(): ShareFileRepository
    {
        return $this->shareFileRepository ??= new ShareFileRepository($this->db);
    }

    public function shareTokenStore(): ShareTokenStore
    {
        return $this->shareTokenStore ??= new ShareTokenStore(dirname(__DIR__, 2) . '/tokens.json');
    }

    public function shareObjectStorage(): ShareObjectStorage
    {
        return $this->shareObjectStorage ??= new ShareObjectStorage($this->s3, $this->bucket);
    }

    public function shareLinkService(): ShareLinkService
    {
        return $this->shareLinkService ??= new ShareLinkService(
            $this->shareFileRepository(),
            $this->shareTokenStore()
        );
    }

    public function shareAccessService(): ShareAccessService
    {
        return $this->shareAccessService ??= new ShareAccessService(
            $this->shareFileRepository(),
            $this->shareTokenStore(),
            $this->shareObjectStorage()
        );
    }
}
