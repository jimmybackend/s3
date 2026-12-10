<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

interface MimeDecoder
{
    /** Parse a bounded RFC message stream; return untrusted headers and part descriptors.
     * HTML is not safe to render without a separate sanitizer.
     */
    public function inspect(mixed $messageStream, int $maxBytes, int $maxParts): array;

    /** Decode one MIME part to a writable stream, enforcing decoded byte limit. */
    public function extract(mixed $messageStream, string $partId, mixed $destination, int $maxBytes): void;
}
