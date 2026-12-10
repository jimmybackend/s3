<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Setup;

use mysqli;
use RuntimeException;
use Throwable;

final class MailCloudSchemaMigrationService
{
    private const MIGRATIONS = [
        '20261209_mail_cloud_accounts.sql' => [
            'MailCloudAccounts', 'MailCloudCredentials', 'MailCloudArchivePreferences', 'MailCloudEndpoints',
        ],
        '20261210_mail_cloud_archive.sql' => ['MailCloudArchiveObjects'],
        '20261210_mail_cloud_archive_jobs.sql' => ['MailCloudArchiveJobs'],
        '20261210_mail_cloud_attachment_jobs.sql' => ['MailCloudAttachmentJobs'],
        '20261210_mail_cloud_backup_jobs.sql' => ['MailCloudBackupJobs'],
        '20261210_mail_cloud_history.sql' => ['MailCloudHistory'],
        '20261210_mail_cloud_local_retention.sql' => ['MailCloudLocalRetention'],
        '20261210_mail_cloud_oauth.sql' => ['MailCloudOAuthMetadata'],
        '20261210_mail_cloud_submission.sql' => [
            'MailCloudSubmissions', 'MailCloudDrafts', 'MailCloudSignatures', 'MailCloudContacts',
        ],
    ];

    public function __construct(private readonly mysqli $db)
    {
    }

    public function isReady(): bool
    {
        return array_diff(array_merge(...array_values(self::MIGRATIONS)), $this->existingTables()) === [];
    }

    public static function failureMessage(Throwable $error): string
    {
        return match ((int)$error->getCode()) {
            1044, 1142, 1143, 1227 => 'MariaDB denegó un permiso para preparar las tablas de Mail Cloud.',
            1005, 1215, 1824, 3780 => 'MariaDB no pudo crear una tabla o una clave foránea de Mail Cloud. Revisa que el esquema de ArcadeCloud esté completo.',
            1205, 1213 => 'MariaDB está ocupada preparando Mail Cloud. Espera unos segundos y vuelve a guardar.',
            default => 'MariaDB no pudo preparar las tablas de Mail Cloud.',
        };
    }

    public function reconcile(): void
    {
        $database = $this->db->query('SELECT DATABASE()');
        $name = $database === false ? null : ($database->fetch_row()[0] ?? null);
        if (!is_string($name) || $name === '') {
            throw new RuntimeException('Selecciona la base de datos de ArcadeCloud.');
        }

        $lock = 'arcadecloud-mail-' . substr(hash('sha256', $name), 0, 40);
        $result = $this->db->query("SELECT GET_LOCK('$lock', 5)");
        if ($result === false || (int)($result->fetch_row()[0] ?? 0) !== 1) {
            throw new RuntimeException('Otra operación está preparando Mail Cloud. Reintenta en unos segundos.', 1205);
        }

        try {
            $existing = $this->existingTables();
            foreach (self::MIGRATIONS as $file => $tables) {
                if (array_diff($tables, $existing) !== []) {
                    $this->apply($file);
                }
            }

            if (!$this->isReady()) {
                throw new RuntimeException('Faltan tablas de Mail Cloud después de migrar.');
            }
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('$lock')");
        }
    }

    private function existingTables(): array
    {
        $result = $this->db->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'"
        );
        if ($result === false) {
            throw new RuntimeException('No se pudo consultar el esquema de Mail Cloud.', $this->db->errno);
        }

        return array_column($result->fetch_all(MYSQLI_NUM), 0);
    }

    private function apply(string $file): void
    {
        $sql = file_get_contents(dirname(__DIR__, 3) . '/migrations/' . $file);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('No se pudo leer la migración ' . $file);
        }

        // Los archivos de la lista contienen exclusivamente CREATE TABLE IF NOT EXISTS.
        if (!$this->db->multi_query($sql)) {
            throw new RuntimeException('No se pudo iniciar la migración ' . $file, $this->db->errno);
        }
        do {
            $result = $this->db->store_result();
            if ($result !== false) {
                $result->free();
            }
            if (!$this->db->more_results()) {
                break;
            }
            if (!$this->db->next_result()) {
                throw new RuntimeException('No se pudo terminar la migración ' . $file, $this->db->errno);
            }
        } while (true);
    }
}
