<?php

declare(strict_types=1);

namespace App\Modules\Ai;

use App\Core\Config;

final class AiProviderFactory
{
    public static function create(Config $config): AiProviderInterface
    {
        $provider = strtolower(trim($config->getString('ai_provider', 'disabled')));
        $apiKey = trim($config->getString('ai_api_key', ''));
        $model = trim($config->getString('ai_model', 'gemini-2.5-flash'));
        $baseUrl = trim($config->getString('ai_base_url', ''));
        $timeout = $config->getInt('ai_timeout_seconds', 25);
        $appEnv = strtolower($config->getString('app_env', 'production'));

        // Deterministic mock adapters ONLY allowed outside production (for automated tests)
        if ($appEnv !== 'production' && in_array($provider, ['mock', 'mock_error'], true)) {
            return new MockAiProvider($provider === 'mock_error', $model !== '' ? $model : 'mock-v1');
        }

        if ($provider === 'gemini') {
            return new GeminiProvider(
                apiKey: $apiKey,
                model: $model !== '' ? $model : 'gemini-2.5-flash',
                baseUrl: $baseUrl !== '' ? $baseUrl : 'https://generativelanguage.googleapis.com',
                timeoutSeconds: $timeout
            );
        }

        if ($provider === 'openai') {
            return new OpenAiCompatibleProvider(
                apiKey: $apiKey,
                model: $model !== '' ? $model : 'gpt-4o-mini',
                baseUrl: $baseUrl !== '' ? $baseUrl : 'https://api.openai.com/v1',
                timeoutSeconds: $timeout
            );
        }

        return new DisabledAiProvider();
    }
}
