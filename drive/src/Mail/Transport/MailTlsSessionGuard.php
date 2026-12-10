<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Mail\Transport;

use RuntimeException;

/** Additional fail-closed guard: does not replace peer verification at connection creation. */
final class MailTlsSessionGuard
{
    public function requireEncrypted(mixed $socket): void
    {
        if (!is_resource($socket) || get_resource_type($socket) !== 'stream') {
            throw new RuntimeException('Mail stream unavailable.');
        }
        $meta = stream_get_meta_data($socket);
        $protocol = $meta['crypto']['protocol'] ?? null;
        if (!in_array($protocol, ['TLSv1.2', 'TLSv1.3'], true)) {
            throw new RuntimeException('Verified TLS mail session required before authentication.');
        }
        $ssl = stream_context_get_options($socket)['ssl'] ?? [];
        if (($ssl['verify_peer'] ?? null) !== true
            || ($ssl['verify_peer_name'] ?? null) !== true
            || ($ssl['allow_self_signed'] ?? null) !== false
            || !is_string($ssl['peer_name'] ?? null) || $ssl['peer_name'] === '') {
            throw new RuntimeException('Required TLS peer policy missing.');
        }
    }
}
