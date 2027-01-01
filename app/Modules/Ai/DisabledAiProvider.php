<?php

declare(strict_types=1);

namespace App\Modules\Ai;

final class DisabledAiProvider implements AiProviderInterface
{
    public function providerKey(): string
    {
        return 'disabled';
    }

    public function modelKey(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function generate(string $systemInstruction, string $userPrompt): array
    {
        return [
            'ok' => false,
            'error_code' => 'PROVIDER_DISABLED',
            'error_message' => 'AI Assistant belum diaktifkan. Konfigurasikan AI_PROVIDER dan AI_API_KEY melalui environment variable server (semua fitur inti MyWork tetap berjalan normal tanpa AI).',
        ];
    }
}
