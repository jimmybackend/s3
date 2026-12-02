<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Upload;

use ArcadeCloud\Drive\Sharing\ShareTokenStore;
use ArcadeCloud\Drive\Storage\StorageObjectNameCodec;
use RuntimeException;

final class PublicUploadInvitation
{
    private const LIFETIME = 7 * 86400;

    public function __construct(private ShareTokenStore $tokens)
    {
    }

    public function issue(int $ownerId, string $label): string
    {
        return $this->tokens->create(self::folderScope($ownerId, $label) + [
            'expira' => gmdate(DATE_ATOM, time() + self::LIFETIME),
        ]);
    }

    public static function folderScope(int $ownerId, string $label): array
    {
        $label = trim($label);
        if ($ownerId <= 0 || preg_match('~\A[\p{L}\p{N}][\p{L}\p{M}\p{N} ._()#-]{0,79}\z~u', $label) !== 1
            || str_contains($label, '..')) {
            throw new RuntimeException('Escribe una referencia válida de hasta 80 caracteres.', 400);
        }

        return [
            'user_id' => $ownerId,
            'label' => $label,
            'folder' => (new StorageObjectNameCodec())->createFolderObjectName($label),
        ];
    }

    public function find(string $token): ?array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/', $token)) {
            return null;
        }

        $grant = $this->tokens->find($token);
        if (!$grant || (int)($grant['user_id'] ?? 0) <= 0
            || strtotime((string)($grant['expira'] ?? '')) <= time()) {
            return null;
        }

        return $grant;
    }
}
