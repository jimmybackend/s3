<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

/** Authenticated account-scoped session; implementations must bound all reads. */
interface ImapTransport
{
    /** Return mailbox descriptors including UIDVALIDITY where available. */
    public function folders(): array;

    /** Return at most limit message summaries using mailbox-scoped UIDs. */
    public function summaries(string $mailbox, ?int $beforeUid, int $limit): array;

    /** Write original RFC message without marking it read. Destination is a writable stream. */
    public function fetchRaw(string $mailbox, int $uidValidity, int $uid, mixed $destination, int $maxBytes): void;

    public function close(): void;
}
