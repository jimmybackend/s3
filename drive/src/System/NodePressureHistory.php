<?php
declare(strict_types=1);
namespace ArcadeCloud\Drive\System;

/** Bounded, opportunistic node-local samples; no background polling or remote calls. */
final class NodePressureHistory
{
    private const INTERVAL = 300;
    private const RETENTION = 604800;
    private const MAX_SAMPLES = 2016;
    private const MAX_BYTES = 1048576;
    private const FIELDS = ['memory','disk','fpm','mysql','fpm_queue','admissible_bytes','active_reservations'];

    public static function observe(array $pressure, string $instanceId, string $source = 'web'): array
    {
        // A verified EC2 identity prevents combining different machines on reused disks.
        if (!preg_match('/^i-[a-f0-9]{8,17}$/D', $instanceId)) return self::unavailable();
        $base = trim((string)(getenv('ARCADECLOUD_NODE_HISTORY_DIR') ?: ''));
        if ($base === '') {
            $persistent = '/var/lib/arcadecloud-node-history';
            $base = is_dir($persistent) ? $persistent : sys_get_temp_dir() . '/arcadecloud-node-history-v1';
        }
        return self::record($base, $instanceId, $pressure, time(), $source);
    }

    private static function unavailable(): array
    {
        return ['available'=>false,'mode'=>'observed','interval_seconds'=>self::INTERVAL,'retention_seconds'=>self::RETENTION,'samples'=>[],'summary'=>[]];
    }

    public static function record(string $directory, string $instanceId, array $pressure, int $now, string $source = 'web'): array
    {
        $out = self::unavailable();
        if (!function_exists('posix_geteuid') || !preg_match('/^i-[a-f0-9]{8,17}$/D', $instanceId) || $now <= 0) return $out;
        if (!is_dir($directory) && !@mkdir($directory,0700,true) && !is_dir($directory)) return $out;
        clearstatcache(true,$directory);
        $root = realpath($directory);
        $st = @lstat($directory);
        if ($root === false || $root !== rtrim($directory,'/') || !is_array($st) || ($st['mode'] & 0170000) !== 0040000 || ($st['mode'] & 0077) !== 0 || $st['uid'] !== posix_geteuid()) return $out;
        $stem = $root . '/' . hash('sha256',$instanceId);
        $lock = self::openLock($stem . '.lock');
        if (!is_resource($lock)) return $out;
        try {
            if (!flock($lock,LOCK_EX|LOCK_NB)) return $out;
            $path = $stem . '.json';
            $samples = self::read($path);
            if ($samples === null) return $out;
            $cutoff = $now - self::RETENTION;
            $samples = array_values(array_filter($samples,static fn(array $s): bool => $s['at'] > $cutoff && $s['at'] <= $now));
            $last = $samples === [] ? null : $samples[count($samples)-1]['at'];
            $saved = true;
            if ($last === null || $now - $last >= self::INTERVAL) {
                $sample = ['at'=>$now,'source'=>$source === 'timer' ? 'timer' : 'web'];
                foreach (self::FIELDS as $field) {
                    $value = in_array($field,['memory','disk','fpm','mysql'],true)
                        ? ($pressure['metrics'][$field]['percent'] ?? null) : ($pressure[$field] ?? null);
                    $sample[$field] = self::number($value, in_array($field,['memory','disk','fpm','mysql'],true) ? 100 : PHP_INT_MAX);
                }
                $sample['state'] = in_array($pressure['state'] ?? null,['normal','warning','critical','unknown'],true) ? $pressure['state'] : 'unknown';
                $sample['partial'] = ($pressure['partial'] ?? true) !== false;
                $next = array_slice([...$samples,$sample],-self::MAX_SAMPLES);
                $saved = self::save($root,$path,$next);
                if ($saved) $samples = $next;
            }
            $summary = [];
            foreach (self::FIELDS as $field) {
                $values = array_values(array_filter(array_column($samples,$field),static fn($v): bool => $v !== null));
                $summary[$field] = ['observed'=>count($values),'min'=>$values===[]?null:min($values),'max'=>$values===[]?null:max($values),'mean'=>$values===[]?null:round(array_sum($values)/count($values),2)];
            }
            return array_replace($out,['available'=>true,'write_ok'=>$saved,'samples'=>array_slice($samples,-288),'sample_count'=>count($samples),'timer_samples'=>count(array_filter($samples,static fn(array $s): bool => ($s['source'] ?? '') === 'timer')),'summary'=>$summary,'first_at'=>$samples[0]['at'] ?? null,'last_at'=>$samples===[]?null:$samples[count($samples)-1]['at']]);
        } catch (\Throwable) { return $out; }
        finally { fclose($lock); }
    }

    private static function number(mixed $v, int $max): int|float|null
    {
        return (is_int($v)||is_float($v)) && is_finite((float)$v) && $v>=0 && $v<=$max ? $v : null;
    }

    private static function privateFile(mixed $s): bool
    {
        return is_array($s) && ($s['mode'] & 0170000) === 0100000 && ($s['mode'] & 0077) === 0 && $s['uid'] === posix_geteuid() && $s['nlink'] === 1;
    }

    private static function openLock(string $path): mixed
    {
        $h = @fopen($path,'x+b');
        if (is_resource($h)) @chmod($path,0600);
        else {
            clearstatcache(true,$path);
            if (!self::privateFile(@lstat($path))) return false;
            $h = @fopen($path,'r+b');
        }
        if (!is_resource($h)) return false;
        clearstatcache(true,$path);
        $s = @lstat($path); $f = fstat($h);
        if (!self::privateFile($s) || !self::privateFile($f) || $s['ino']!==$f['ino'] || $s['dev']!==$f['dev']) { fclose($h); return false; }
        return $h;
    }

    private static function read(string $path): ?array
    {
        clearstatcache(true,$path);
        if (!file_exists($path) && !is_link($path)) return [];
        $s = @lstat($path);
        if (!self::privateFile($s) || $s['size'] > self::MAX_BYTES) return null;
        $h = @fopen($path,'rb');
        if (!is_resource($h)) return null;
        try {
            $f = fstat($h);
            if (!self::privateFile($f) || $f['ino']!==$s['ino'] || $f['dev']!==$s['dev']) return null;
            $raw = stream_get_contents($h,self::MAX_BYTES+1);
        } finally { fclose($h); }
        if (!is_string($raw) || strlen($raw)>self::MAX_BYTES) return null;
        $data = json_decode($raw,true);
        if (!is_array($data) || !array_is_list($data) || count($data)>self::MAX_SAMPLES) return null;
        $last = 0;
        foreach ($data as $row) {
            if (!is_array($row) || !is_int($row['at']??null) || $row['at']<=$last) return null;
            $last = $row['at'];
            foreach (self::FIELDS as $field) {
                if (!array_key_exists($field,$row) || ($row[$field]!==null && self::number($row[$field],in_array($field,['memory','disk','fpm','mysql'],true)?100:PHP_INT_MAX)===null)) return null;
            }
            if (!in_array($row['state']??null,['normal','warning','critical','unknown'],true) || !is_bool($row['partial']??null)) return null;
        }
        return $data;
    }

    private static function save(string $root,string $path,array $samples): bool
    {
        $json = json_encode($samples,JSON_THROW_ON_ERROR);
        if (strlen($json)>self::MAX_BYTES) return false;
        $free = @disk_free_space($root); $total = @disk_total_space($root);
        if ($free===false || $total===false || $total<=0 || $free-max(536870912,$total/10)<strlen($json)+65536) return false;
        $tmp = $path . '.tmp-' . bin2hex(random_bytes(8));
        $h = @fopen($tmp,'xb');
        if (!is_resource($h)) return false;
        try {
            @chmod($tmp,0600);
            if (fwrite($h,$json)!==strlen($json) || !fflush($h)) return false;
            fclose($h); $h=null;
            return @rename($tmp,$path);
        } finally { if (is_resource($h)) fclose($h); if (is_file($tmp)) @unlink($tmp); }
    }
}
