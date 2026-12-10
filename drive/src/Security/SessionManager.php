<?php
declare(strict_types=1);

namespace ArcadeCloud\Drive\Security;

final class SessionManager
{
    public function __construct(private ?\Closure $nativeValidator = null) {}

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (PHP_SAPI !== 'cli') {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.cookie_httponly', '1');

            if (!headers_sent()) {
                $current = session_get_cookie_params();
                $secure = $this->isHttpsRequest();

                session_set_cookie_params([
                    'lifetime' => (int)($current['lifetime'] ?? 0),
                    'path' => (string)($current['path'] ?? '/'),
                    'domain' => (string)($current['domain'] ?? ''),
                    'secure' => $secure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }

        session_start();
    }

    private function isHttpsRequest(): bool
    {
        $https = strtolower(trim((string)($_SERVER['HTTPS'] ?? '')));
        if ($https !== '' && $https !== 'off' && $https !== '0') {
            return true;
        }

        $forwarded = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        return $forwarded === 'https';
    }

    public function closeWrite(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function snapshot(): array
    {
        return isset($_SESSION) && is_array($_SESSION) ? $_SESSION : [];
    }

    public function isAuthenticated(): bool
    {
        // Native sessions share all existing guards, including upload/mutation endpoints.
        if (isset($_SESSION['native_issued_at'])) {
            $now = time();
            if ($now - (int)$_SESSION['native_issued_at'] > 43200
                || $now - (int)($_SESSION['native_last_seen'] ?? 0) > 1800) {
                return false;
            }
            // Fail closed for native credentials even when another legacy endpoint is called directly.
            if ($this->nativeValidator === null || !($this->nativeValidator)(
                $this->userName(), $this->userId(), (string)$this->get('native_credential_fingerprint', '')
            )) {
                return false;
            }
            $_SESSION['native_last_seen'] = $now;
        }
        $authenticated = isset($_SESSION['usuario']) && trim((string)$_SESSION['usuario']) !== '';
        if ($authenticated && PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            try {
                (new \ArcadeCloud\Drive\System\NodePresenceStore())->touch($this->userId(), session_id());
            } catch (\Throwable) {
                // Observability must never prevent login or ordinary requests.
            }
        }
        return $authenticated;
    }

    public function requireAuthenticated(string $redirect = 'index.php'): void
    {
        if ($this->isAuthenticated()) {
            return;
        }
        header('Location: ' . $redirect);
        exit;
    }

    public function userId(): int
    {
        foreach (['user_id', 'user_id_', 'id_usuario', 'id_user', 'id'] as $key) {
            $value = $_SESSION[$key] ?? null;
            if ($value !== null && $value !== '' && ctype_digit((string)$value)) {
                return (int)$value;
            }
        }
        return 0;
    }

    public function userName(): string
    {
        return isset($_SESSION['usuario']) ? (string)$_SESSION['usuario'] : '';
    }

    public function systemRole(): string
    {
        return isset($_SESSION['system_role']) ? trim((string)$_SESSION['system_role']) : 'user';
    }

    public function isSuperAdmin(): bool
    {
        return hash_equals('superadmin', $this->systemRole());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function incrementLoginAttempt(string $identifier): int
    {
        $this->start();

        if (!isset($_SESSION['login_attempts']) || !is_array($_SESSION['login_attempts'])) {
            $_SESSION['login_attempts'] = [];
        }

        $current = (int)($_SESSION['login_attempts'][$identifier] ?? 0);
        $current++;
        $_SESSION['login_attempts'][$identifier] = $current;

        return $current;
    }

    public function establishAuthenticatedUser(
        string $email,
        int $userId,
        string $role,
        string $systemRole = 'user'
    ): void {
        $this->start();
        session_regenerate_id(true);
        // A fresh login starts a new authentication context. Native login reapplies its policy below.
        unset($_SESSION['native_issued_at'], $_SESSION['native_last_seen'], $_SESSION['native_credential_fingerprint'], $_SESSION['mail_oauth_pending_v1'], $_SESSION['mail_setup_csrf'], $_SESSION['mail_setup_last_attempt']);

        $_SESSION['usuario'] = $email;
        $_SESSION['user_id'] = $userId;
        $_SESSION['role'] = $role;
        $_SESSION['system_role'] = in_array($systemRole, ['user', 'admin', 'superadmin'], true)
            ? $systemRole
            : 'user';
        $_SESSION['show_counts'] = false;
        $_SESSION['show_metas'] = false;
        $_SESSION['media_hidden'] = true;
        $_SESSION['show_filters'] = true;
    }

    public function destroy(): void
    {
        $this->start();
        try { (new \ArcadeCloud\Drive\System\NodePresenceStore())->forget(session_id()); } catch (\Throwable) {}
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }

        session_destroy();
    }

    public function clearSecureAccessKeys(array $keys): void
    {
        if (!isset($_SESSION['secure_ok_files']) || !is_array($_SESSION['secure_ok_files'])) {
            return;
        }
        foreach (array_unique(array_filter(array_map('strval', $keys))) as $key) {
            unset($_SESSION['secure_ok_files'][$key]);
        }
    }
}
