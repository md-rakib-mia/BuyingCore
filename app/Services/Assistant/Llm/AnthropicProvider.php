<?php

namespace App\Services\Assistant\Llm;

/**
 * Anthropic Messages API over plain HTTPS. Key in the x-api-key header; model from ANTHROPIC_MODEL.
 *
 * NOTE: shapes follow Anthropic's public API documentation but have not been exercised against the
 * live API in this repository (tests use Http::fake). See docs/ASSISTANT.md.
 */
class AnthropicProvider extends HttpProvider
{
    public function name(): string
    {
        return 'anthropic';
    }

    public function isConfigured(): bool
    {
        return filled(config('assistant.anthropic.api_key')) && filled(config('assistant.anthropic.model'));
    }

    public function complete(string $system, array $messages, array $tools): LlmResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderException(ProviderException::NOT_CONFIGURED);
        }

        $body = [
            'model' => (string) config('assistant.anthropic.model'),
            'max_tokens' => (int) config('assistant.max_output_tokens', 700),
            'system' => $system,
            'messages' => $this->wireMessages($messages),
        ];

        if ($tools !== []) {
            $body['tools'] = array_map(fn (array $t) => [
                'name' => $t['name'],
                'description' => $t['description'],
                'input_schema' => $t['parameters'],
            ], $tools);
        }

        $json = $this->post((string) config('assistant.anthropic.base_url'), [
            'x-api-key' => (string) config('assistant.anthropic.api_key'),
            'anthropic-version' => (string) config('assistant.anthropic.version'),
        ], $body);

        $blocks = $json['content'] ?? null;

        if (! is_array($blocks)) {
            throw new ProviderException(ProviderException::BAD_RESPONSE);
        }

        $text = '';
        $calls = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            if (($block['type'] ?? null) === 'text' && is_string($block['text'] ?? null)) {
                $text .= $block['text'];
            }

            if (($block['type'] ?? null) === 'tool_use' && is_string($block['name'] ?? null)) {
                $calls[] = [
                    'id' => (string) ($block['id'] ?? ''),
                    'name' => $block['name'],
                    'args' => is_array($block['input'] ?? null) ? $block['input'] : [],
                ];
            }
        }

        return new LlmResult(
            trim($text),
            $calls,
            $this->intOrNull($json['usage']['input_tokens'] ?? null),
            $this->intOrNull($json['usage']['output_tokens'] ?? null),
            $calls === [] ? null : $blocks,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    private function wireMessages(array $messages): array
    {
        $wire = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'user') {
                $wire[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => (string) $message['text']]]];
            } elseif ($message['role'] === 'assistant') {
                if (! empty($message['tool_calls'])) {
                    $wire[] = ['role' => 'assistant', 'content' => $message['raw'] ?? array_map(fn (array $c) => [
                        'type' => 'tool_use', 'id' => $c['id'], 'name' => $c['name'], 'input' => (object) $c['args'],
                    ], $message['tool_calls'])];
                } else {
                    $wire[] = ['role' => 'assistant', 'content' => [['type' => 'text', 'text' => (string) ($message['text'] ?? '')]]];
                }
            } else {
                $wire[] = ['role' => 'user', 'content' => array_map(fn (array $r) => [
                    'type' => 'tool_result',
                    'tool_use_id' => $r['id'],
                    'content' => json_encode($r['content'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ], $message['results'])];
            }
        }

        return $wire;
    }
}
