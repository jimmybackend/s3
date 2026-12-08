<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\System;

/** Explicit local pool inventory, not a discovery of live Nginx routing. */
final class NodeDomainInventory
{
    private const POOLS = [
        'drive' => ['/etc/php-fpm-drive.d/drive.conf', '/etc/php-fpm-drive.d/arcadecloud-drive.conf'],
        'chat' => ['/etc/php-fpm.d/www.conf'],
        'campus' => ['/etc/php-fpm.d/campusvidaplena.conf'],
        'mcma' => ['/etc/php-fpm-mcma.d/mcma.conf'],
    ];

    public static function snapshot(): array
    {
        $rows = [];
        foreach (self::POOLS as $app => $paths) {
            $rows[$app] = self::readPool($paths);
        }
        return $rows + ['scope'=>'local_config_only','routing_verified'=>false,'shared_capacity_verified'=>false];
    }

    public static function drivePool(): ?array
    {
        return self::readPool(self::POOLS['drive']);
    }

    /** Fixed candidates only; ambiguity or unreadable config remains unknown. */
    private static function readPool(array $paths): ?array
    {
        $found = array_values(array_filter($paths, static fn(string $path): bool => is_file($path)));
        if (count($found) !== 1) return null;
        $body = @file_get_contents($found[0], false, null, 0, 65537);
        return is_string($body) && strlen($body) <= 65536 ? self::parsePool($body) : null;
    }

    public static function parsePool(string $body): ?array
    {
        if (strlen($body)>65536) return null;
        $values = [];
        $sections = 0;
        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            $line = trim(explode(';',$line,2)[0]);
            if ($line === '' || str_starts_with($line,'#')) continue;
            if (preg_match('/^\[[^\]]+\]$/D',$line)) { ++$sections; continue; }
            if (preg_match('/^include\s*=/i',$line)) return null;
            if (!preg_match('/^(pm|pm\.max_children|pm\.max_requests|pm\.process_idle_timeout)\s*=\s*(.+)$/D',$line,$m)) continue;
            if (isset($values[$m[1]])) return null;
            $values[$m[1]] = trim($m[2]);
        }
        if ($sections!==1 || !in_array($values['pm']??null,['static','dynamic','ondemand'],true) ||
            !preg_match('/^[1-9][0-9]{0,4}$/D',$values['pm.max_children']??'')) return null;
        $requests = $values['pm.max_requests']??null;
        return ['mode'=>$values['pm'],'max_children'=>(int)$values['pm.max_children'],
            'max_requests'=>is_string($requests)&&preg_match('/^\d{1,9}$/D',$requests)?(int)$requests:null,
            'configured_only'=>true];
    }
}
