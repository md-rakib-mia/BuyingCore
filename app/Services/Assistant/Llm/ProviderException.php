<?php

namespace App\Services\Assistant\Llm;

use RuntimeException;

/**
 * A provider call failed. Only the category is kept for monitoring; response bodies are never
 * stored or logged because they may echo the user's question or data.
 */
class ProviderException extends RuntimeException
{
    public const NOT_CONFIGURED = 'not_configured';
    public const AUTH = 'auth';
    public const RATE_LIMITED = 'rate_limited';
    public const TIMEOUT = 'timeout';
    public const SERVER = 'server';
    public const BAD_RESPONSE = 'bad_response';
    public const BLOCKED = 'blocked';

    public function __construct(public readonly string $category, ?\Throwable $previous = null)
    {
        parent::__construct("Assistant provider error: {$category}", 0, $previous);
    }
}
