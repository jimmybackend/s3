<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail\Setup;

use mysqli;
use RuntimeException;

final class MailCloudSchemaMigrationService
{
    private const MIGRATIONS = [
        '20261209_mail_cloud_accounts.sql' => [
            'MailCloudAccounts', 'MailCloudCredentials', 'MailCloudArchivePreferences', 'MailCloudEndpoints',
        ],
        '20261210_mail_cloud_oauth.sql' => ['MailCloudOAuthMetadata'],
        '20261210_mail_cloud_submission.sql' => [
            'MailCloudSubmissions', 'MailCloudDrafts', 'MailCloudSignatures', 'MailCloudContacts',
        ],
    ];

    public function __construct(private readonly mysqli $db)
    {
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
            throw new RuntimeException('Otra operación está preparando Mail Cloud. Reintenta en unos segundos.');
        }

        try {
            $existing = $this->existingTables();
            foreach (self::MIGRATIONS as $file => $tables) {
                if (array_diff($tables, $existing) !== []) {
                    $this->apply($file);
                }
            }

            if (array_diff(array_merge(...array_values(self::MIGRATIONS)), $this->existingTables()) !== []) {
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
            throw new RuntimeException('No se pudo consultar el esquema de Mail Cloud.');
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
            throw new RuntimeException('No se pudo iniciar la migración ' . $file);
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
                throw new RuntimeException('No se pudo terminar la migración ' . $file);
            }
        } while (true);
    }
}
