<?php

namespace App\Services\Assistant\Llm;

/**
 * Normalised conversation format used between AssistantService and providers:
 *   ['role' => 'user', 'text' => string]
 *   ['role' => 'assistant', 'text' => ?string, 'tool_calls' => [['id','name','args']], 'raw' => ?array]
 *   ['role' => 'tool', 'results' => [['id','name','content' => array]]]
 */
interface LlmProvider
{
    public function name(): string;

    /** API key and model name are both present. */
    public function isConfigured(): bool;

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     *
     * @throws ProviderException
     */
    public function complete(string $system, array $messages, array $tools): LlmResult;
}
