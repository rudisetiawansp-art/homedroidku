<?php

declare(strict_types=1);

namespace App\Core;

final class Config
{
    /** @var array<string, mixed> */
    private array $values;
    private string $rootPath;

    /**
     * @param array<string, mixed> $overrides
     */
    public function __construct(string $rootPath, array $overrides = [])
    {
        $this->rootPath = rtrim($rootPath, "/\\");
        $this->loadDotEnv($this->rootPath . DIRECTORY_SEPARATOR . '.env');

        /** @var array<string, mixed> $defaults */
        $defaults = require $this->rootPath . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';

        $storagePath = $this->env('APP_STORAGE_PATH', (string) $defaults['storage_path']);
        $storagePath = $this->resolvePath($storagePath);

        $defaultDbPath = $storagePath . DIRECTORY_SEPARATOR . 'mywork.sqlite';
        $dbPathRaw = $this->env('DB_PATH', $defaultDbPath);
        $dbPath = $dbPathRaw === ':memory:' ? ':memory:' : $this->resolvePath($dbPathRaw);

        $port = $this->env('PORT', '');
        $baseUrl = $this->env('APP_BASE_URL', $port !== '' ? "http://127.0.0.1:{$port}" : (string) $defaults['app_base_url']);

        $this->values = array_merge($defaults, [
            'root_path' => $this->rootPath,
            'app_env' => $this->env('APP_ENV', (string) $defaults['app_env']),
            'app_debug' => $this->envBool('APP_DEBUG', (bool) $defaults['app_debug']),
            'app_name' => $this->env('APP_NAME', (string) $defaults['app_name']),
            'app_timezone' => $this->env('APP_TIMEZONE', (string) $defaults['app_timezone']),
            'app_base_url' => rtrim($baseUrl, '/'),
            'storage_path' => $storagePath,
            'db_path' => $dbPath,
            'session_name' => $this->env('SESSION_NAME', (string) $defaults['session_name']),
            'session_lifetime' => max(300, $this->envInt('SESSION_LIFETIME', (int) $defaults['session_lifetime'])),
            'login_max_attempts' => max(1, $this->envInt('LOGIN_MAX_ATTEMPTS', (int) $defaults['login_max_attempts'])),
            'login_window_seconds' => max(60, $this->envInt('LOGIN_WINDOW_SECONDS', (int) $defaults['login_window_seconds'])),
            'upload_max_bytes' => max(1024, $this->envInt('UPLOAD_MAX_BYTES', (int) $defaults['upload_max_bytes'])),
            'ai_provider' => strtolower($this->env('AI_PROVIDER', (string) $defaults['ai_provider'])),
            'ai_api_key' => $this->env('AI_API_KEY', (string) $defaults['ai_api_key']),
            'ai_model' => $this->env('AI_MODEL', (string) $defaults['ai_model']),
            'ai_base_url' => rtrim($this->env('AI_BASE_URL', (string) $defaults['ai_base_url']), '/'),
            'ai_timeout_seconds' => max(5, min(60, $this->envInt('AI_TIMEOUT_SECONDS', (int) $defaults['ai_timeout_seconds']))),
            'ai_rate_limit_per_hour' => max(1, $this->envInt('AI_RATE_LIMIT_PER_HOUR', (int) $defaults['ai_rate_limit_per_hour'])),
        ], $overrides);

        if (isset($overrides['storage_path']) && !isset($overrides['db_path'])) {
            $this->values['storage_path'] = $this->resolvePath((string) $overrides['storage_path']);
            $this->values['db_path'] = $this->values['storage_path'] . DIRECTORY_SEPARATOR . 'mywork.sqlite';
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function getString(string $key, string $default = ''): string
    {
        $val = $this->values[$key] ?? $default;
        return is_scalar($val) ? (string) $val : $default;
    }

    public function getInt(string $key, int $default = 0): int
    {
        $val = $this->values[$key] ?? $default;
        return is_numeric($val) ? (int) $val : $default;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        return (bool) ($this->values[$key] ?? $default);
    }

    public function isDebug(): bool
    {
        return $this->getBool('app_debug', false) && $this->getString('app_env') !== 'production';
    }

    public function rootPath(string $subPath = ''): string
    {
        if ($subPath === '') {
            return $this->rootPath;
        }
        return $this->rootPath . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subPath), DIRECTORY_SEPARATOR);
    }

    public function storagePath(string $subPath = ''): string
    {
        $base = rtrim($this->getString('storage_path'), "/\\");
        if ($subPath === '') {
            return $base;
        }
        return $base . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $subPath), DIRECTORY_SEPARATOR);
    }

    private function resolvePath(string $path): string
    {
        if ($path === '' || $path === ':memory:') {
            return $path;
        }
        // Absolute on Windows (C:\... or \\...) or Unix (/...)
        if (preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/])/', $path) === 1) {
            return $path;
        }
        return $this->rootPath . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), "./\\");
    }

    private function env(string $key, string $default): string
    {
        $val = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($val === false || $val === null || $val === '') {
            return $default;
        }
        return (string) $val;
    }

    private function envBool(string $key, bool $default): bool
    {
        $raw = $this->env($key, $default ? 'true' : 'false');
        return in_array(strtolower(trim($raw)), ['1', 'true', 'yes', 'on'], true);
    }

    private function envInt(string $key, int $default): int
    {
        $raw = $this->env($key, (string) $default);
        return is_numeric($raw) ? (int) $raw : $default;
    }

    private function loadDotEnv(string $file): void
    {
        if (!is_file($file) || !is_readable($file)) {
            return;
        }
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if ($key === '') {
                continue;
            }
            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"'))
                || (str_starts_with($val, "'") && str_ends_with($val, "'"))
            ) {
                $val = substr($val, 1, -1);
            }
            // Do not overwrite real environment variables
            if (getenv($key) === false && !isset($_ENV[$key]) && !isset($_SERVER[$key])) {
                $_ENV[$key] = $val;
                putenv("{$key}={$val}");
            }
        }
    }
}
