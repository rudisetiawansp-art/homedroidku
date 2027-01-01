<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    private bool $started = false;
    private bool $timedOut = false;

    public function __construct(private readonly Config $config)
    {
    }

    public function start(Request $request): void
    {
        if ($this->started) {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            $lifetime = $this->config->getInt('session_lifetime', 7200);
            $sessionName = $this->config->getString('session_name', 'mywork_session');
            $isHttps = $request->isHttps() || str_starts_with($this->config->getString('app_base_url'), 'https://');

            $saveDir = $this->config->storagePath('sessions');
            if (!is_dir($saveDir)) {
                @mkdir($saveDir, 0750, true);
            }
            if (is_dir($saveDir) && is_writable($saveDir)) {
                session_save_path($saveDir);
            }

            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_httponly', '1');
            ini_set('session.gc_maxlifetime', (string) $lifetime);

            session_name($sessionName);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_start();
        }

        $this->started = true;

        // Enforce inactivity timeout
        $lifetime = $this->config->getInt('session_lifetime', 7200);
        $now = time();
        $lastActivity = isset($_SESSION['_last_activity']) ? (int) $_SESSION['_last_activity'] : null;

        if ($lastActivity !== null && ($now - $lastActivity) > $lifetime) {
            $this->timedOut = true;
            $this->resetData();
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
        }

        $_SESSION['_last_activity'] = $now;
    }

    public function wasTimedOut(): bool
    {
        return $this->timedOut;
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

    public function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?: '/',
                    'domain' => $params['domain'] ?: '',
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
            session_destroy();
        }
        $this->started = false;
    }

    public function flash(string $type, string $message): void
    {
        $flashes = $_SESSION['_flashes'] ?? [];
        if (!is_array($flashes)) {
            $flashes = [];
        }
        $flashes[] = ['type' => $type, 'message' => $message];
        $_SESSION['_flashes'] = $flashes;
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    public function consumeFlashes(): array
    {
        $flashes = $_SESSION['_flashes'] ?? [];
        unset($_SESSION['_flashes']);
        return is_array($flashes) ? array_values($flashes) : [];
    }

    private function resetData(): void
    {
        $_SESSION = [];
    }
}
