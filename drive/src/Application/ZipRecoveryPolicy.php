<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\Application;

use RuntimeException;

/** Pure recovery policy. Unknown is never treated as missing. */
final class ZipRecoveryPolicy
{
    public static function decide(string $object,string $catalog,bool $intent,bool $verified): string
    {
        if (!in_array($object,['missing','matching','conflict'],true)
            || !in_array($catalog,['missing','matching','conflict'],true)) throw new RuntimeException('Estado de recuperación inválido.');
        if ($object==='conflict'||$catalog==='conflict') return 'blocked';
        if ($object==='matching' && $catalog==='matching' && $intent && $verified) return 'confirmed';
        if ($object==='matching' && $catalog==='missing' && $intent && $verified) return 'restore_catalog';
        if ($object==='missing' && $catalog==='missing' && !$verified) return 'pending_copy';
        return 'blocked';
    }
}
