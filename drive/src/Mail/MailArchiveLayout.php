<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Mail;

use ArcadeCloud\Drive\Storage\UserStoragePath;
use InvalidArgumentException;

/** Logical archive destination only; never accepts a physical path from a client. */
final class MailArchiveLayout
{
    public function __construct(private UserStoragePath $paths) {}

    /** Account ID must come from a server-side account ownership check. */
    public function destination(int $userId, int $accountId, string $kind): array
    {
        if ($userId <= 0 || $accountId <= 0) {
            throw new InvalidArgumentException('Invalid mail archive identity.');
        }
        $leaf = match ($kind) {
            'message' => 'Correos',
            'attachment' => 'Adjuntos',
            'received' => 'Correos',
            'sent' => 'Correos',
            'backup' => 'Respaldos',
            default => throw new InvalidArgumentException('Invalid mail archive kind.'),
        };
        $folders = ['Email', 'Cuenta-' . $accountId, $leaf];
        if ($kind === 'received' || $kind === 'sent') {
            $folders[] = $kind === 'received' ? 'Recibidos' : 'Enviados';
        }
        return [
            'root' => $this->paths->rootForUser($userId),
            'folders' => $folders,
        ];
    }
}
