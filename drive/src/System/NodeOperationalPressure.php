<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\System;

/** Pure, advisory pressure classification. No probes, mutations or user capacity estimates. */
final class NodeOperationalPressure
{
    private static function number(mixed $value): ?float
    {
        if (!is_int($value) && !is_float($value)) return null;
        return is_finite((float)$value) && $value >= 0 ? (float)$value : null;
    }

    private static function ratio(mixed $used, mixed $total): ?float
    {
        $u = self::number($used); $t = self::number($total);
        return $u === null || $t === null || $t <= 0 || $u > $t ? null : round(100 * $u / $t, 1);
    }

    private static function metric(?float $percent, float $warning, float $critical): array
    {
        return ['percent' => $percent, 'state' => $percent === null ? 'unknown' :
            ($percent >= $critical ? 'critical' : ($percent >= $warning ? 'warning' : 'normal'))];
    }

    public static function summarize(array $capability, array $db, array $concurrency, ?array $admission, array $activity): array
    {
        $available = self::ratio($capability['memory_available_bytes'] ?? null, $capability['memory_total_bytes'] ?? null);
        // Missing MemAvailable historically becomes zero in NodeCapabilityService.
        // Do not interpret that sentinel as measured exhaustion without a validity flag.
        if (($capability['memory_measurement_available'] ?? false) !== true) $available = null;
        $diskFree = self::ratio($capability['disk_free_bytes'] ?? null, $capability['disk_total_bytes'] ?? null);
        if (($capability['disk_measurement_available'] ?? false) !== true) $diskFree = null;
        $fpm = $concurrency['fpm'] ?? [];
        $queue = self::number($fpm['listen_queue'] ?? null);
        $busy = self::ratio($fpm['active_processes'] ?? null, $concurrency['fpm_configured_children'] ?? null);
        $mysql = ($db['advanced_available'] ?? false) === true
            ? self::ratio($db['threads_connected'] ?? null, $db['max_connections'] ?? null) : null;
        $metrics = [
            'memory' => self::metric($available === null ? null : round(100 - $available, 1), 85, 92),
            'disk' => self::metric($diskFree === null ? null : round(100 - $diskFree, 1), 80, 90),
            'fpm' => self::metric($busy, 80, 95),
            'mysql' => self::metric($mysql, 80, 95),
        ];
        if ($queue !== null && $queue > 0 && $metrics['fpm']['state'] !== 'critical') {
            $metrics['fpm']['state'] = 'warning';
        }
        $admissible = ($admission['available'] ?? false) === true ? self::number($admission['admissible_bytes'] ?? null) : null;
        $metrics['admission'] = ['percent' => null, 'state' => $admissible === null ? 'unknown' :
            ($admissible === 0.0 ? 'critical' : 'normal')];
        $states = array_column($metrics, 'state');
        $state = in_array('critical', $states, true) ? 'critical' :
            (in_array('warning', $states, true) ? 'warning' :
            (in_array('unknown', $states, true) ? 'unknown' : 'normal'));
        return [
            'state' => $state, 'partial' => in_array('unknown', $states, true),
            'metrics' => $metrics, 'fpm_queue' => $queue,
            'admissible_bytes' => $admissible,
            'active_reservations' => ($admission['available'] ?? false) === true ? self::number($admission['active'] ?? null) : null,
            'active_categories' => self::number($activity['active'] ?? null),
            'validated_users' => null,
            'heavy_work_advice' => in_array($state, ['critical','warning'], true) ? 'check_fastdrive' : 'check_requirements',
        ];
    }
}
