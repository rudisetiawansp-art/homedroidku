<?php

declare(strict_types=1);

namespace App\Modules\Ai;

final class OpenAiCompatibleProvider implements AiProviderInterface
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
        return 'openai';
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

        $endpoint = rtrim($this->baseUrl, '/') . '/chat/completions';
        $payload = json_encode([
            'model' => $this->model,
            'temperature' => 0.4,
            'max_tokens' => 1200,
            'messages' => [
                ['role' => 'system', 'content' => $systemInstruction],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $this->apiKey,
                ]),
                'content' => $payload === false ? '{}' : $payload,
                'timeout' => $this->timeoutSeconds,
                'ignore_errors' => true,
            ],
        ]);

        $raw = @file_get_contents($endpoint, false, $context);
        $status = 0;
        $respHeaders = $http_response_header ?? [];
        if (isset($respHeaders[0]) && preg_match('#^HTTP/\S+\s+(\d{3})#', $respHeaders[0], $m) === 1) {
            $status = (int) $m[1];
        }

        if ($raw === false || $status === 0) {
            return [
                'ok' => false,
                'error_code' => 'NETWORK_ERROR',
                'error_message' => 'Gagal menghubungi provider AI. Fitur non-AI tetap dapat digunakan.',
            ];
        }

        if ($status < 200 || $status >= 300) {
            return [
                'ok' => false,
                'error_code' => 'HTTP_' . $status,
                'error_message' => "Provider AI mengembalikan status HTTP {$status}. Coba lagi nanti.",
            ];
        }

        $decoded = json_decode($raw, true);
        $text = $decoded['choices'][0]['message']['content'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            return [
                'ok' => false,
                'error_code' => 'EMPTY_RESPONSE',
                'error_message' => 'Provider AI tidak mengembalikan teks draft.',
            ];
        }

        return ['ok' => true, 'text' => trim($text)];
    }
}
