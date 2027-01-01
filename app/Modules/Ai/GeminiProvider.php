<?php

declare(strict_types=1);

namespace App\Modules\Ai;

final class GeminiProvider implements AiProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl,
        private readonly int $timeoutSeconds = 25
    ) {
    }

    public function providerKey(): string
    {
        return 'gemini';
    }

    public function modelKey(): string
    {
        return $this->model;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    public function generate(string $systemInstruction, string $userPrompt): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok' => false,
                'error_code' => 'MISSING_API_KEY',
                'error_message' => 'AI_API_KEY belum diatur pada environment variable server.',
            ];
        }

        $endpoint = rtrim($this->baseUrl, '/') . '/v1beta/models/' . rawurlencode($this->model) . ':generateContent';
        $payload = json_encode([
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $userPrompt]],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => 1200,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Pass API key in request header (never in URL query string)
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", [
                    'Content-Type: application/json',
                    'x-goog-api-key: ' . $this->apiKey,
                ]),
                'content' => $payload === false ? '{}' : $payload,
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($endpoint, false, $context);
        $status = $this->parseHttpStatus($http_response_header ?? []);

        if ($raw === false || $status === 0) {
            return [
                'ok' => false,
                'error_code' => 'NETWORK_ERROR',
                'error_message' => 'Gagal menghubungi layanan Gemini AI. Fitur non-AI tetap dapat digunakan.',
            ];
        }

        if ($status < 200 || $status >= 300) {
            return [
                'ok' => false,
                'error_code' => 'HTTP_' . $status,
                'error_message' => "Provider Gemini mengembalikan status HTTP {$status}. Coba lagi nanti.",
            ];
        }

        $decoded = json_decode($raw, true);
        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            return [
                'ok' => false,
                'error_code' => 'EMPTY_RESPONSE',
                'error_message' => 'Provider AI tidak mengembalikan teks draft.',
            ];
        }

        return ['ok' => true, 'text' => trim($text)];
    }

    /**
     * @param list<string> $headers
     */
    private function parseHttpStatus(array $headers): int
    {
        if (isset($headers[0]) && preg_match('#^HTTP/\S+\s+(\d{3})#', $headers[0], $m) === 1) {
            return (int) $m[1];
        }
        return 0;
    }
}
