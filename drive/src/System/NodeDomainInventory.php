<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\System;

/** Explicit local pool inventory, not a discovery of live Nginx routing. */
final class NodeDomainInventory
{
    private const POOLS = [
        'drive' => '/etc/php-fpm-drive.d/arcadecloud-drive.conf',
    ];

    public static function snapshot(): array
    {
        $rows = [];
        foreach (self::POOLS as $app => $path) {
            $body = @file_get_contents($path, false, null, 0, 65537);
            $rows[$app] = is_string($body) && strlen($body) <= 65536
                ? self::parsePool($body) : null;
        }
        // Other deployments must be inspected before adding trusted pool paths.
        return ['drive'=>$rows['drive'],'chat'=>null,'campus'=>null,
            'scope'=>'local_config_only','routing_verified'=>false,'shared_capacity_verified'=>false];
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
