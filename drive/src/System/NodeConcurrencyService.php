<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\System;

/** Read-only, bounded probes. Never accepts URLs or commands from a request. */
final class NodeConcurrencyService
{
    private function loopback(string $path): ?string
    {
        if (!function_exists('curl_init')) return null;
        $ch = curl_init('http://127.0.0.1:9086/' . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 250,
            CURLOPT_TIMEOUT_MS => 700, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP]);
        try {
            $body = curl_exec($ch);
            return is_string($body) && curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200 && strlen($body) <= 16384 ? $body : null;
        } finally { curl_close($ch); }
    }

    public static function parseNginx(string $body): ?array
    {
        if (!preg_match('/Active connections:\s*(\d+)\s+server accepts handled requests\s+(\d+)\s+(\d+)\s+(\d+)\s+Reading:\s*(\d+)\s+Writing:\s*(\d+)\s+Waiting:\s*(\d+)/', $body, $m)) return null;
        return ['active' => (int)$m[1], 'accepted' => (int)$m[2], 'handled' => (int)$m[3], 'requests' => (int)$m[4],
            'reading' => (int)$m[5], 'writing' => (int)$m[6], 'waiting' => (int)$m[7]];
    }

    public static function parseFpm(string $body): ?array
    {
        $data = json_decode($body, true);
        if (!is_array($data)) return null;
        $out = [];
        foreach (['active processes', 'idle processes', 'total processes', 'listen queue', 'max listen queue', 'max active processes', 'max children reached', 'accepted conn', 'slow requests'] as $key) {
            if (!isset($data[$key]) || !is_numeric($data[$key]) || $data[$key] < 0) return null;
            $out[str_replace(' ', '_', $key)] = (int)$data[$key];
        }
        return $out;
    }

    private function configuredChildren(): ?int
    {
        // This is the installer-managed Drive pool only, not every pool on the host.
        $path = '/etc/php-fpm-drive.d/arcadecloud-drive.conf';
        $body = @file_get_contents($path, false, null, 0, 65536);
        if (!is_string($body) || !preg_match('/^\s*pm\.max_children\s*=\s*(\d+)\s*(?:;[^\r\n]*)?$/m', $body, $m)) return null;
        return (int)$m[1] > 0 ? (int)$m[1] : null;
    }

    private function tcpWebConnections(): ?int
    {
        // Kernel fallback: established TCP connections to web ports across all vhosts.
        $count = 0; $readable = false;
        foreach (['/proc/net/tcp', '/proc/net/tcp6'] as $file) {
            $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines)) continue;
            $readable = true;
            foreach ($lines as $line) {
                $fields = preg_split('/\s+/', trim($line));
                if (($fields[3] ?? '') !== '01') continue;
                $local = explode(':', (string)($fields[1] ?? ''));
                if (in_array(strtoupper((string)end($local)), ['0050','01BB'], true)) ++$count;
            }
        }
        return $readable ? $count : null;
    }

    private function credits(array $identity): array
    {
        // Opt-in: CloudWatch calls may incur charges; use the instance role, not S3 credentials.
        if (getenv('ARCADECLOUD_NODE_CLOUDWATCH') !== '1') return ['available' => false, 'reason' => 'CloudWatch no habilitado'];
        $id = (string)($identity['instance_id'] ?? '');
        $zone = (string)($identity['availability_zone'] ?? '');
        if (!preg_match('/^i-[a-f0-9]+$/', $id) || !preg_match('/^([a-z]{2}(?:-gov)?-[a-z]+-\d)[a-z]$/', $zone, $m)) return ['available' => false, 'reason' => 'Identidad EC2 no verificable'];
        $key = 'arcadecloud.node.credits.' . $id;
        if (!function_exists('apcu_fetch') || !function_exists('apcu_store') || !filter_var(ini_get('apc.enabled'), FILTER_VALIDATE_BOOLEAN)) return ['available' => false, 'reason' => 'Se requiere caché APCu para limitar consultas'];
        $cached = apcu_fetch($key, $hit);
        if ($hit && is_array($cached)) return $cached;
        if (!apcu_add($key . '.lock', 1, 30)) return ['available' => false, 'reason' => 'Consulta en curso'];
        $out = ['available' => false, 'reason' => 'CloudWatch no disponible o sin permisos'];
        try {
            $client = new \Aws\CloudWatch\CloudWatchClient(['version' => 'latest', 'region' => $m[1],
                'credentials' => \Aws\Credentials\CredentialProvider::instanceProfile(['timeout' => 1.0, 'retries' => 0]),
                'retries' => 0, 'http' => ['connect_timeout' => 1.0, 'timeout' => 3.0]]);
            $queries = [];
            foreach (['balance' => 'CPUCreditBalance', 'charged' => 'CPUSurplusCreditsCharged'] as $qid => $metric) {
                $queries[] = ['Id' => $qid, 'MetricStat' => ['Metric' => ['Namespace' => 'AWS/EC2', 'MetricName' => $metric,
                    'Dimensions' => [['Name' => 'InstanceId', 'Value' => $id]]], 'Period' => 300, 'Stat' => $qid === 'charged' ? 'Sum' : 'Average']];
            }
            $result = $client->getMetricData(['StartTime' => gmdate('c', time()-1800), 'EndTime' => gmdate('c'), 'ScanBy' => 'TimestampDescending', 'MetricDataQueries' => $queries]);
            foreach ($result['MetricDataResults'] ?? [] as $row) {
                if (!in_array($row['Id'] ?? '', ['balance','charged'], true) || !isset($row['Values'][0])) continue;
                $out[$row['Id']] = (float)$row['Values'][0];
                if ($row['Id'] === 'balance') {
                    $out['available'] = true; unset($out['reason']);
                    $stamp = $row['Timestamps'][0] ?? null;
                    $out['sample_at'] = $stamp instanceof \DateTimeInterface ? $stamp->format(DATE_ATOM) : (string)$stamp;
                }
            }
        } catch (\Throwable) { /* no credentials or SDK errors exposed */ }
        finally { apcu_store($key, $out, 300); apcu_delete($key . '.lock'); }
        return $out;
    }

    public function snapshot(array $capability, bool $includeCloudWatch = true): array
    {
        $nginx = $this->loopback('nginx-status');
        $fpm = $this->loopback('fpm-status?json');
        return ['nginx' => $nginx === null ? null : self::parseNginx($nginx),
            'web_tcp_established' => $this->tcpWebConnections(),
            'fpm' => $fpm === null ? null : self::parseFpm($fpm),
            'fpm_configured_children' => $this->configuredChildren(),
            'cpu_credits' => $includeCloudWatch ? $this->credits($capability) : ['available'=>false,'reason'=>'Sondeo autónomo sin CloudWatch'],
            'validated_users' => null];
    }
}
