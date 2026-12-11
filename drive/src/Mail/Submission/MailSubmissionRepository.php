<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use mysqli;
use RuntimeException;

/** Owner-scoped journal. A submission ID is never automatically released for another attempt. */
final class MailSubmissionRepository
{
    public function __construct(private readonly mysqli $db, private readonly int $owner)
    {
        if ($owner < 1 || $owner > 2147483647) throw new RuntimeException('Invalid submission owner.');
    }

    public function claim(string $id, int $account, int $revision, string $payloadHash): array
    {
        $this->validateId($id);
        if ($account < 1 || $revision < 1 || !preg_match('/\A[a-f0-9]{64}\z/D', $payloadHash)) {
            throw new RuntimeException('Invalid outbound submission context.');
        }
        $owner = $this->owner;
        $nonce = random_bytes(16);
        $payload = hex2bin($payloadHash);
        $statement = $this->db->prepare("INSERT INTO MailCloudSubmissions
            (owner_id,submission_id,account_id,config_revision,payload_sha256,attempt_nonce)
            SELECT a.owner_id,?,a.id,a.config_revision,?,?
            FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status='ready' AND u.userstatus='Activo'
            ON DUPLICATE KEY UPDATE submission_id=MailCloudSubmissions.submission_id");
        if (!$statement) throw new RuntimeException('Mail submission statement unavailable.');
        try {
            $statement->bind_param('sssiii', $id, $payload, $nonce, $owner, $account, $revision);
            if (!$statement->execute()) throw new RuntimeException('Mail submission claim failed.');
        } finally {
            $statement->close();
        }

        $row = $this->load($id);
        if ($row === null || (int)$row['account_id'] !== $account || (int)$row['config_revision'] !== $revision
            || !hash_equals($row['payload_sha256'], $payload)) {
            throw new RuntimeException('Mail submission identity or authorisation changed.');
        }
        if (hash_equals($row['attempt_nonce'], $nonce)) return ['attempt'=>$nonce, 'outcome'=>'submitting'];
        return $this->publicResult($row);
    }

    public function status(string $id): ?array
    {
        $this->validateId($id);
        $row = $this->load($id);
        return $row === null ? null : $this->publicResult($row);
    }

    public function finish(string $id, #[\SensitiveParameter] string $nonce, array $receipt, bool $hasCopy = false, bool $hasArchive = false): array
    {
        $this->validateId($id);
        $outcome = $receipt['outcome'] ?? null;
        $accepted = $receipt['accepted_recipients'] ?? null;
        $rejected = $receipt['rejected_recipients'] ?? null;
        if (!in_array($outcome, ['accepted','rejected','unknown'], true) || strlen($nonce) !== 16
            || !is_array($accepted) || !array_is_list($accepted) || !is_array($rejected) || !array_is_list($rejected)
            || count($accepted) + count($rejected) > 100) throw new RuntimeException('Invalid submission receipt.');
        foreach ($accepted as $email) {
            if (!is_string($email) || MailMimeComposer::address($email) !== $email) throw new RuntimeException('Invalid recipient receipt.');
        }
        foreach ($rejected as $failure) {
            if (!is_array($failure) || !is_string($failure['recipient'] ?? null)
                || MailMimeComposer::address($failure['recipient']) !== $failure['recipient']
                || !is_int($failure['code'] ?? null) || $failure['code'] < 200 || $failure['code'] > 599) {
                throw new RuntimeException('Invalid rejection receipt.');
            }
        }
        $receipt = ['outcome'=>$outcome, 'accepted_recipients'=>$accepted, 'rejected_recipients'=>$rejected];
        if ($hasCopy && $outcome === 'accepted') $receipt['sent_copy'] = 'pending';
        if ($hasArchive && $outcome === 'accepted') $receipt['drive_copy'] = ['status'=>'pending'];
        if ($outcome !== 'rejected') return $this->recordOutcome($id, $nonce, $receipt);

        // A definitively rejected delivery can be edited as a new draft.
        // Keep the original submission ID and receipt so it cannot send again.
        if (!$this->db->begin_transaction()) throw new RuntimeException('Draft recovery unavailable.');
        try {
            $draft = bin2hex(random_bytes(16));
            $statement = $this->db->prepare("UPDATE MailCloudDrafts SET draft_id=?,updated_at=CURRENT_TIMESTAMP
                WHERE owner_id=? AND draft_id=?");
            if (!$statement) throw new RuntimeException('Draft recovery unavailable.');
            try {
                $owner = $this->owner;
                $statement->bind_param('sis', $draft, $owner, $id);
                if (!$statement->execute()) throw new RuntimeException('Draft recovery failed.');
                if ($statement->affected_rows === 1) $receipt['draft_id'] = $draft;
            } finally {
                $statement->close();
            }
            $receipt = $this->recordOutcome($id, $nonce, $receipt);
            if (!$this->db->commit()) throw new RuntimeException('Draft recovery failed.');
            return $receipt;
        } catch (\Throwable $error) {
            $this->db->rollback();
            throw $error;
        }
    }

    private function recordOutcome(string $id, string $nonce, array $receipt): array
    {
        $json = json_encode($receipt, JSON_THROW_ON_ERROR);
        $statement = $this->db->prepare("UPDATE MailCloudSubmissions SET outcome=?,receipt=?,finished_at=CURRENT_TIMESTAMP
            WHERE owner_id=? AND submission_id=? AND attempt_nonce=? AND outcome='submitting'");
        if (!$statement) throw new RuntimeException('Mail submission receipt unavailable.');
        try {
            $owner = $this->owner;
            $outcome = $receipt['outcome'];
            $statement->bind_param('ssiss', $outcome, $json, $owner, $id, $nonce);
            if (!$statement->execute() || $statement->affected_rows !== 1) throw new RuntimeException('Mail submission receipt was not recorded.');
            return $receipt;
        } finally {
            $statement->close();
        }
    }

    public function finishSentCopy(string $id, #[\SensitiveParameter] string $nonce, array $receipt, string $copy, ?array $archive = null): array
    {
        $this->validateId($id);
        if (!in_array($copy, ['stored','already_stored','provider_managed','unavailable','unknown'], true)) {
            throw new RuntimeException('Invalid sent copy result.');
        }
        $receipt['sent_copy'] = $copy;
        if ($archive !== null) $receipt['drive_copy'] = $archive;
        $json = json_encode($receipt, JSON_THROW_ON_ERROR);
        $statement = $this->db->prepare("UPDATE MailCloudSubmissions SET receipt=?
            WHERE owner_id=? AND submission_id=? AND attempt_nonce=? AND outcome='accepted'
            AND JSON_UNQUOTE(JSON_EXTRACT(receipt,'$.sent_copy'))='pending'");
        if (!$statement) throw new RuntimeException('Sent copy receipt unavailable.');
        try {
            $owner = $this->owner;
            $statement->bind_param('siss', $json, $owner, $id, $nonce);
            if (!$statement->execute() || $statement->affected_rows !== 1) throw new RuntimeException('Sent copy receipt was not recorded.');
            return $receipt;
        } finally {
            $statement->close();
        }
    }

    private function validateId(string $id): void
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $id)) throw new RuntimeException('Invalid submission ID.');
    }

    private function publicResult(#[\SensitiveParameter] array $row): array
    {
        if ($row['receipt'] !== null) return json_decode($row['receipt'], true, 6, JSON_THROW_ON_ERROR);
        return ['outcome'=>$row['outcome']];
    }

    private function load(string $id): ?array
    {
        $statement = $this->db->prepare("SELECT s.account_id,s.config_revision,s.payload_sha256,s.attempt_nonce,s.outcome,s.receipt
            FROM MailCloudSubmissions s JOIN Users u ON u.id=s.owner_id
            WHERE s.owner_id=? AND s.submission_id=? AND u.userstatus='Activo'");
        if (!$statement) throw new RuntimeException('Mail submission lookup unavailable.');
        try {
            $owner = $this->owner;
            $statement->bind_param('is', $owner, $id);
            if (!$statement->execute()) throw new RuntimeException('Mail submission lookup failed.');
            return $statement->get_result()->fetch_assoc() ?: null;
        } finally {
            $statement->close();
        }
    }
}
