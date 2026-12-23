<?php

return [

    'enabled' => (bool) env('ASSISTANT_ENABLED', false),

    // "gemini" or "anthropic"
    'provider' => env('ASSISTANT_PROVIDER', 'gemini'),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL'),
        'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL'),
        'base_url' => 'https://api.anthropic.com/v1/messages',
        'version' => '2023-06-01',
    ],

    'timeout_seconds' => 20,
    'retries' => 1,
    'retry_sleep_ms' => 400,
    'max_output_tokens' => 700,
    'max_tool_rounds' => 3,

    // Conversation and abuse limits.
    'history_turns' => 8,
    'max_message_chars' => 1000,
    'rate_limit_per_minute' => 10,
    'rate_limit_per_day' => 200,

];
