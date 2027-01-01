<?php

declare(strict_types=1);

namespace App\Modules\Ai;

final class MockAiProvider implements AiProviderInterface
{
    public function __construct(
        private readonly bool $simulateError = false,
        private readonly string $model = 'mock-v1'
    ) {
    }

    public function providerKey(): string
    {
        return $this->simulateError ? 'mock_error' : 'mock';
    }

    public function modelKey(): string
    {
        return $this->model;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function generate(string $systemInstruction, string $userPrompt): array
    {
        if ($this->simulateError) {
            return [
                'ok' => false,
                'error_code' => 'UPSTREAM_UNAVAILABLE',
                'error_message' => 'Layanan AI sedang tidak tersedia. Semua fitur non-AI MyWork tetap dapat digunakan seperti biasa.',
            ];
        }

        $preview = mb_substr(trim($userPrompt), 0, 180);
        return [
            'ok' => true,
            'text' => "[Draft AI — Perlu Review Pengguna]\n\n"
                . "Ringkasan & saran berdasarkan konteks terpilih:\n"
                . "- Konteks diterima (" . mb_strlen($userPrompt) . " karakter): {$preview}\n"
                . "- Langkah yang disarankan: tinjau poin utama, sesuaikan dengan kebutuhan aktual, lalu salin ke formulir operasional secara manual.\n"
                . "- Catatan: AI tidak mengubah data operasional secara otomatis.",
        ];
    }
}
