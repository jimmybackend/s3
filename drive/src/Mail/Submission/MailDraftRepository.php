<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use mysqli;
use RuntimeException;

final class MailDraftRepository
{
    public function __construct(private readonly mysqli $db, private readonly int $owner)
    {
        if ($owner < 1 || $owner > 2147483647) throw new RuntimeException('Invalid draft owner.');
    }

    public function save(string $id, int $account, int $configRevision, int $version, #[\SensitiveParameter] array $fields): array
    {
        $json = json_encode($fields, JSON_THROW_ON_ERROR);
        if (strlen($json) > 1100000) throw new RuntimeException('Draft exceeds size limit.', 413);
        if ($version === 0) {
            $sql = "INSERT INTO MailCloudDrafts (owner_id,draft_id,account_id,fields)
                SELECT a.owner_id,?,a.id,? FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
                LEFT JOIN MailCloudSubmissions s ON s.owner_id=a.owner_id AND s.submission_id=?
                WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status='ready'
                AND u.userstatus='Activo' AND s.submission_id IS NULL";
        } else {
            $sql = "UPDATE MailCloudDrafts d JOIN Users u ON u.id=d.owner_id
                JOIN MailCloudAccounts a ON a.owner_id=d.owner_id AND a.id=? AND a.config_revision=? AND a.status='ready'
                LEFT JOIN MailCloudSubmissions s ON s.owner_id=d.owner_id AND s.submission_id=d.draft_id
                SET d.fields=?,d.account_id=a.id,d.version=d.version+1
                WHERE d.owner_id=? AND d.draft_id=? AND d.version=? AND u.userstatus='Activo' AND s.submission_id IS NULL";
        }
        $statement = $this->db->prepare($sql);
        if (!$statement) throw new RuntimeException('Draft statement unavailable.');
        try {
            $owner = $this->owner;
            if ($version === 0) $statement->bind_param('sssiii', $id, $json, $id, $owner, $account, $configRevision);
            else $statement->bind_param('iisisi', $account, $configRevision, $json, $owner, $id, $version);
            if (!$statement->execute() || $statement->affected_rows !== 1) throw new RuntimeException('Draft was changed or is no longer available.', 409);
            return ['id'=>$id, 'version'=>$version+1];
        } catch (\mysqli_sql_exception $error) {
            if ($error->getCode() === 1062) throw new RuntimeException('Draft already exists.', 409);
            throw $error;
        } finally {
            $statement->close();
        }
    }

    public function listing(): array
    {
        $statement = $this->db->prepare("SELECT d.draft_id,d.version,JSON_UNQUOTE(JSON_EXTRACT(d.fields,'$.subject')) AS subject,a.email
            FROM MailCloudDrafts d JOIN MailCloudAccounts a ON a.owner_id=d.owner_id AND a.id=d.account_id
            JOIN Users u ON u.id=d.owner_id
            LEFT JOIN MailCloudSubmissions s ON s.owner_id=d.owner_id AND s.submission_id=d.draft_id
            WHERE d.owner_id=? AND u.userstatus='Activo' AND s.submission_id IS NULL
            ORDER BY d.updated_at DESC,d.draft_id DESC LIMIT 50");
        if (!$statement) throw new RuntimeException('Draft listing unavailable.');
        try {
            $owner = $this->owner;
            $statement->bind_param('i', $owner);
            if (!$statement->execute()) throw new RuntimeException('Draft listing unavailable.');
            $result = $statement->get_result();
            $drafts = [];
            while ($row = $result->fetch_assoc()) {
                $drafts[] = ['id'=>$row['draft_id'], 'version'=>(int)$row['version'], 'subject'=>$row['subject'], 'email'=>$row['email']];
            }
            return $drafts;
        } finally {
            $statement->close();
        }
    }

    public function load(string $id): array
    {
        $statement = $this->db->prepare("SELECT d.account_id,d.version,d.fields
            FROM MailCloudDrafts d JOIN Users u ON u.id=d.owner_id
            LEFT JOIN MailCloudSubmissions s ON s.owner_id=d.owner_id AND s.submission_id=d.draft_id
            WHERE d.owner_id=? AND d.draft_id=? AND u.userstatus='Activo' AND s.submission_id IS NULL");
        if (!$statement) throw new RuntimeException('Draft lookup unavailable.');
        try {
            $owner = $this->owner;
            $statement->bind_param('is', $owner, $id);
            if (!$statement->execute() || !($row = $statement->get_result()->fetch_assoc())) {
                throw new RuntimeException('Draft no longer available.', 409);
            }
            return ['id'=>$id, 'account'=>(string)$row['account_id'], 'version'=>(int)$row['version'],
                'fields'=>json_decode($row['fields'], true, 8, JSON_THROW_ON_ERROR)];
        } finally {
            $statement->close();
        }
    }
}
