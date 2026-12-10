<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

interface SmtpTransport
{
    /** Submit RFC message stream with authorized sender and explicit envelope recipients.
     * Implementations return accepted/rejected recipients and accepted/rejected/unknown DATA outcome.
     * Unknown outcome must never be retried automatically.
     */
    public function submit(string $sender, array $recipients, mixed $messageStream, int $maxBytes): array;
}
