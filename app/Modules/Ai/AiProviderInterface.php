<?php

declare(strict_types=1);

namespace App\Modules\Ai;

interface AiProviderInterface
{
    public function providerKey(): string;

    public function modelKey(): string;

    public function isConfigured(): bool;

    /**
     * Send system + user prompt to AI backend and return draft text.
     *
     * @return array{ok: bool, text?: string, error_code?: string, error_message?: string}
     */
    public function generate(string $systemInstruction, string $userPrompt): array;
}
