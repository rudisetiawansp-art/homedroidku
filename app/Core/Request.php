<?php

declare(strict_types=1);

namespace App\Core;

final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @param array<string, string> $headers
     * @param array<string, mixed> $server
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $query = [],
        private readonly array $post = [],
        private readonly array $files = [],
        private readonly array $headers = [],
        private readonly array $server = []
    ) {
    }

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $normalizedPath = is_string($path) && $path !== '' ? $path : '/';
        if ($normalizedPath !== '/' && str_ends_with($normalizedPath, '/')) {
            $normalizedPath = rtrim($normalizedPath, '/');
        }

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_') && is_string($value)) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) && is_string($value)) {
                $headers[strtolower(str_replace('_', '-', $key))] = $value;
            }
        }

        return new self(
            method: $method,
            path: $normalizedPath,
            query: $_GET,
            post: $_POST,
            files: $_FILES,
            headers: $headers,
            server: $_SERVER
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function query(string $key, string $default = ''): string
    {
        $val = $this->query[$key] ?? $default;
        return is_scalar($val) ? trim((string) $val) : $default;
    }

    public function post(string $key, string $default = ''): string
    {
        $val = $this->post[$key] ?? $default;
        return is_scalar($val) ? (string) $val : $default;
    }

    public function postTrimmed(string $key, string $default = ''): string
    {
        return trim($this->post($key, $default));
    }

    /**
     * @return list<string>
     */
    public function postArray(string $key): array
    {
        $val = $this->post[$key] ?? [];
        if (!is_array($val)) {
            return [];
        }
        $out = [];
        foreach ($val as $item) {
            $out[] = is_scalar($item) ? (string) $item : '';
        }
        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;
        return is_array($file) ? $file : null;
    }

    public function header(string $name, string $default = ''): string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    public function ip(): string
    {
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '127.0.0.1');
        return $remote !== '' ? $remote : '127.0.0.1';
    }

    public function userAgent(): string
    {
        $ua = $this->header('user-agent', '');
        return mb_substr($ua, 0, 255);
    }

    public function isHttps(): bool
    {
        $https = strtolower((string) ($this->server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        $proto = strtolower($this->header('x-forwarded-proto', ''));
        return $proto === 'https';
    }

    public function wantsJson(): bool
    {
        $accept = strtolower($this->header('accept', ''));
        return str_contains($accept, 'application/json') || str_starts_with($this->path, '/health');
    }
}
