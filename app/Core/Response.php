<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly int $status = 200,
        private readonly string $body = '',
        private readonly array $headers = [],
        private readonly ?string $filePath = null
    ) {
    }

    /**
     * @param array<string, string> $headers
     */
    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        return new self(
            status: $status,
            body: $html,
            headers: array_merge([
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'Pragma' => 'no-cache',
            ], $headers)
        );
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return new self(
            status: $status,
            body: $json === false ? '{}' : $json,
            headers: array_merge([
                'Content-Type' => 'application/json; charset=UTF-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            ], $headers)
        );
    }

    public static function redirect(string $location, int $status = 302): self
    {
        // Prevent CRLF header injection
        $safeLocation = str_replace(["\r", "\n"], '', $location);
        return new self(
            status: $status,
            body: '',
            headers: [
                'Location' => $safeLocation,
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            ]
        );
    }

    public static function download(string $filePath, string $downloadName, string $mimeType): self
    {
        $cleanName = preg_replace('/[^\w.\- ()]+/u', '_', basename($downloadName)) ?: 'document';
        $size = is_file($filePath) ? (string) filesize($filePath) : '0';

        return new self(
            status: 200,
            body: '',
            headers: [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'attachment; filename="' . $cleanName . '"',
                'Content-Length' => $size,
                'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
                'X-Content-Type-Options' => 'nosniff',
            ],
            filePath: $filePath
        );
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        http_response_code($this->status);

        $securityHeaders = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; font-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'",
        ];

        foreach (array_merge($securityHeaders, $this->headers) as $name => $value) {
            header("{$name}: {$value}", true);
        }

        if ($this->filePath !== null && is_file($this->filePath)) {
            readfile($this->filePath);
            return;
        }

        echo $this->body;
    }
}
