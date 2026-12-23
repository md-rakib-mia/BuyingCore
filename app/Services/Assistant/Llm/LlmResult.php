<?php

namespace App\Services\Assistant\Llm;

/** Provider-neutral model answer. */
final class LlmResult
{
    /**
     * @param  array<int, array{id: string, name: string, args: array<string, mixed>}>  $toolCalls
     * @param  array<int, mixed>|null  $raw  Provider-specific content to echo back on the next call (e.g. thought signatures).
     */
    public function __construct(
        public readonly string $text,
        public readonly array $toolCalls = [],
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
        public readonly ?array $raw = null,
    ) {
    }
}
