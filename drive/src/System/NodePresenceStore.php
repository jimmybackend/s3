<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\System;

/** Node-local, best-effort presence; never records raw session IDs, email addresses or IPs. */
final class NodePresenceStore
{
    public function __construct(private ?string $directory = null) {}

    private function directory(): string
    {
        $dir = $this->directory ?? sys_get_temp_dir() . '/arcadecloud-node-presence';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Presence unavailable');
        if (is_link($dir) || !is_writable($dir) || (fileperms($dir) & 0077) !== 0
            || (function_exists('posix_geteuid') && fileowner($dir) !== posix_geteuid())) throw new \RuntimeException('Presence unavailable');
        return $dir;
    }

    public function touch(int $user, string $session): void
    {
        if ($user <= 0 || $session === '') return;
        $file = $this->directory() . '/' . hash('sha256', $session) . '.json';
        clearstatcache(true, $file);
        if (is_file($file) && time() - (int)filemtime($file) < 30) return;
        $tmp = tempnam($this->directory(), '.presence-');
        if ($tmp === false) throw new \RuntimeException('Presence unavailable');
        try {
            if (file_put_contents($tmp, json_encode(['user' => $user, 'seen' => time()], JSON_THROW_ON_ERROR)) === false
                || !rename($tmp, $file)) throw new \RuntimeException('Presence unavailable');
        } finally { if (is_file($tmp)) @unlink($tmp); }
    }

    public function forget(string $session): void
    {
        if ($session !== '') @unlink($this->directory() . '/' . hash('sha256', $session) . '.json');
    }

    public function snapshot(): array
    {
        $now = time(); $online = []; $active = []; $sessions = 0;
        foreach (glob($this->directory() . '/*.json') ?: [] as $file) {
            $row = json_decode((string)@file_get_contents($file), true);
            if (!is_array($row) || (int)($row['user'] ?? 0) <= 0) continue;
            $age = $now - (int)($row['seen'] ?? 0);
            if ($age > 86400) { @unlink($file); continue; }
            if ($age < 0 || $age > 300) continue;
            $active[(int)$row['user']] = true;
            if ($age <= 120) { $online[(int)$row['user']] = true; ++$sessions; }
        }
        return ['online_available' => true, 'online_users' => count($online), 'active_5m' => count($active), 'sessions' => $sessions];
    }
}
