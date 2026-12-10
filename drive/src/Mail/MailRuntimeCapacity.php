<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail;

use mysqli;
use RuntimeException;

/** Bounds concurrent mailbox work across sessions sharing the Drive database. */
final class MailRuntimeCapacity
{
    public function __construct(private readonly mysqli $db)
    {
    }

    public function run(int $owner, callable $operation): array
    {
        if ($owner < 1) throw new RuntimeException('Mail owner unavailable.');
        $database = $this->db->query('SELECT DATABASE()')->fetch_row()[0] ?? null;
        if (!is_string($database) || $database === '') throw new RuntimeException('Mail database unavailable.');
        $prefix = 'mail-runtime:'.substr(hash('sha256', $database), 0, 24).':';
        $ownerLock = $prefix.'owner:'.$owner;
        if (!$this->acquire($ownerLock)) throw new RuntimeException('Mail runtime busy.', 429);
        try {
            foreach ([1, 2] as $slot) {
                $slotLock = $prefix.'slot:'.$slot;
                if (!$this->acquire($slotLock)) continue;
                try {
                    return $operation();
                } finally {
                    $this->query('SELECT RELEASE_LOCK(?)', $slotLock);
                }
            }
            throw new RuntimeException('Mail runtime busy.', 429);
        } finally {
            $this->query('SELECT RELEASE_LOCK(?)', $ownerLock);
        }
    }

    private function acquire(string $name): bool
    {
        return $this->query('SELECT GET_LOCK(?, 0)', $name) === 1;
    }

    private function query(string $sql, string $name): ?int
    {
        $statement = $this->db->prepare($sql);
        if (!$statement) throw new RuntimeException('Mail runtime lock unavailable.');
        try {
            $statement->bind_param('s', $name);
            if (!$statement->execute()) throw new RuntimeException('Mail runtime lock unavailable.');
            $row = $statement->get_result()->fetch_row();
            return isset($row[0]) ? (int)$row[0] : null;
        } finally {
            $statement->close();
        }
    }
}
