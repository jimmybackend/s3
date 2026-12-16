<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Submission;

use mysqli;
use RuntimeException;

final class MailComposePreferencesRepository
{
    public function __construct(private readonly mysqli $db, private readonly int $owner)
    {
        if ($owner < 1 || $owner > 2147483647) throw new RuntimeException('Invalid mail preference owner.');
    }

    public function signature(int $account, int $revision): string
    {
        $stmt = $this->db->prepare("SELECT s.signature FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
            LEFT JOIN MailCloudSignatures s ON s.owner_id=a.owner_id AND s.account_id=a.id
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status='ready' AND u.userstatus='Activo'");
        if (!$stmt) throw new RuntimeException('Signature lookup unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('iii', $owner, $account, $revision);
            if (!$stmt->execute() || !($row = $stmt->get_result()->fetch_assoc())) throw new RuntimeException('Signature account unavailable.');
            return $row['signature'] ?? '';
        } finally {
            $stmt->close();
        }
    }

    public function saveSignature(int $account, int $revision, string $signature): string
    {
        if (strlen($signature) > 4096 || str_contains($signature, "\0") || !preg_match('//u', $signature)) {
            throw new RuntimeException('Invalid signature.', 400);
        }
        $stmt = $this->db->prepare("INSERT INTO MailCloudSignatures (owner_id,account_id,signature)
            SELECT a.owner_id,a.id,? FROM MailCloudAccounts a JOIN Users u ON u.id=a.owner_id
            WHERE a.owner_id=? AND a.id=? AND a.config_revision=? AND a.status='ready' AND u.userstatus='Activo'
            ON DUPLICATE KEY UPDATE signature=VALUES(signature)");
        if (!$stmt) throw new RuntimeException('Signature update unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('siii', $signature, $owner, $account, $revision);
            if (!$stmt->execute()) throw new RuntimeException('Signature update failed.');
        } finally {
            $stmt->close();
        }
        return $this->signature($account, $revision);
    }

    public function contacts(): array
    {
        $stmt = $this->db->prepare("SELECT c.email,c.display_name FROM MailCloudContacts c JOIN Users u ON u.id=c.owner_id
            WHERE c.owner_id=? AND u.userstatus='Activo' ORDER BY c.display_name,c.email LIMIT 100");
        if (!$stmt) throw new RuntimeException('Contact listing unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('i', $owner);
            if (!$stmt->execute()) throw new RuntimeException('Contact lookup failed.');
            return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } finally {
            $stmt->close();
        }
    }

    public function saveContact(string $email, string $name): void
    {
        $email = MailMimeComposer::address($email);
        $name = trim($name);
        if (strlen($name) > 120 || !preg_match('//u', $name) || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new RuntimeException('Invalid contact name.', 400);
        }
        $stmt = $this->db->prepare("INSERT INTO MailCloudContacts (owner_id,email,display_name)
            SELECT id,?,? FROM Users WHERE id=? AND userstatus='Activo'
            ON DUPLICATE KEY UPDATE display_name=VALUES(display_name)");
        if (!$stmt) throw new RuntimeException('Contact update unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('ssi', $email, $name, $owner);
            if (!$stmt->execute()) throw new RuntimeException('Contact update failed.');
        } finally {
            $stmt->close();
        }
    }

    public function editContact(string $original, string $email, string $name): void
    {
        $original = MailMimeComposer::address($original);
        $email = MailMimeComposer::address($email);
        $name = trim($name);
        if (strlen($name) > 120 || !preg_match('//u', $name) || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new RuntimeException('Invalid contact name.', 400);
        }
        $stmt = $this->db->prepare("UPDATE MailCloudContacts c JOIN Users u ON u.id=c.owner_id AND u.userstatus='Activo'
            SET c.email=?, c.display_name=? WHERE c.owner_id=? AND c.email=?");
        if (!$stmt) throw new RuntimeException('Contact update unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('ssis', $email, $name, $owner, $original);
            if (!$stmt->execute()) throw new RuntimeException('Contact update failed.');
        } catch (\mysqli_sql_exception $error) {
            if ($error->getCode() === 1062) throw new RuntimeException('Ya existe un contacto con ese correo.', 409);
            throw $error;
        } finally {
            $stmt->close();
        }
    }

    public function deleteContact(string $email): bool
    {
        $email = MailMimeComposer::address($email);
        $stmt = $this->db->prepare("DELETE c FROM MailCloudContacts c JOIN Users u ON u.id=c.owner_id AND u.userstatus='Activo'
            WHERE c.owner_id=? AND c.email=?");
        if (!$stmt) throw new RuntimeException('Contact deletion unavailable.');
        try {
            $owner = $this->owner;
            $stmt->bind_param('is', $owner, $email);
            if (!$stmt->execute()) throw new RuntimeException('Contact deletion failed.');
            return $stmt->affected_rows === 1;
        } finally {
            $stmt->close();
        }
    }

}
