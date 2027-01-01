<?php

declare(strict_types=1);

return [
    'app_env' => 'production',
    'app_debug' => false,
    'app_name' => 'MyWork',
    'app_timezone' => 'Asia/Jakarta',
    'app_base_url' => 'http://127.0.0.1:8080',
    'storage_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage',
    'db_path' => dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'mywork.sqlite',
    'session_name' => 'mywork_session',
    'session_lifetime' => 7200,
    'login_max_attempts' => 5,
    'login_window_seconds' => 900,
    'upload_max_bytes' => 10485760,
    'ai_provider' => 'disabled',
    'ai_api_key' => '',
    'ai_model' => 'gemini-2.5-flash',
    'ai_base_url' => '',
    'ai_timeout_seconds' => 25,
    'ai_rate_limit_per_hour' => 20,
];
