<?php

namespace App\Services\Assistant\Llm;

/**
 * Google Gemini generateContent over plain HTTPS. The API key travels in the x-goog-api-key header,
 * never in the URL, so it cannot end up in access logs. Model name comes from GEMINI_MODEL.
 *
 * NOTE: the request/response shapes follow Google's public REST documentation but this class has not
 * been exercised against the live API in this repository (tests use Http::fake). See docs/ASSISTANT.md.
 */
class GeminiProvider extends HttpProvider
{
    public function name(): string
    {
        return 'gemini';
    }

    public function isConfigured(): bool
    {
        return filled(config('assistant.gemini.api_key')) && filled(config('assistant.gemini.model'));
    }

    public function complete(string $system, array $messages, array $tools): LlmResult
    {
        if (! $this->isConfigured()) {
            throw new ProviderException(ProviderException::NOT_CONFIGURED);
        }

        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $this->contents($messages),
            'generationConfig' => ['maxOutputTokens' => (int) config('assistant.max_output_tokens', 700)],
        ];

        if ($tools !== []) {
            $body['tools'] = [['functionDeclarations' => array_map(fn (array $t) => [
                'name' => $t['name'],
                'description' => $t['description'],
                'parameters' => $t['parameters'],
            ], $tools)]];
        }

        $url = rtrim((string) config('assistant.gemini.base_url'), '/').'/models/'
            .rawurlencode((string) config('assistant.gemini.model')).':generateContent';

        $json = $this->post($url, ['x-goog-api-key' => (string) config('assistant.gemini.api_key')], $body);

        if (($json['promptFeedback']['blockReason'] ?? null) !== null) {
            throw new ProviderException(ProviderException::BLOCKED);
        }

        $candidate = $json['candidates'][0] ?? null;
        $parts = is_array($candidate) ? ($candidate['content']['parts'] ?? null) : null;

        if (! is_array($parts)) {
            throw new ProviderException(
                ($candidate['finishReason'] ?? null) === 'SAFETY' ? ProviderException::BLOCKED : ProviderException::BAD_RESPONSE
            );
        }

        $text = '';
        $calls = [];

        foreach ($parts as $i => $part) {
            if (! is_array($part)) {
                continue;
            }

            if (isset($part['text']) && is_string($part['text']) && empty($part['thought'])) {
                $text .= $part['text'];
            }

            if (isset($part['functionCall']['name']) && is_string($part['functionCall']['name'])) {
                $args = $part['functionCall']['args'] ?? [];
                $calls[] = [
                    'id' => (string) ($part['functionCall']['id'] ?? 'call_'.$i),
                    'name' => $part['functionCall']['name'],
                    'args' => is_array($args) ? $args : [],
                ];
            }
        }

        return new LlmResult(
            trim($text),
            $calls,
            $this->intOrNull($json['usageMetadata']['promptTokenCount'] ?? null),
            $this->intOrNull($json['usageMetadata']['candidatesTokenCount'] ?? null),
            $calls === [] ? null : $parts,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @return array<int, array<string, mixed>>
     */
    private function contents(array $messages): array
    {
        $contents = [];

        foreach ($messages as $message) {
            if ($message['role'] === 'user') {
                $contents[] = ['role' => 'user', 'parts' => [['text' => (string) $message['text']]]];
            } elseif ($message['role'] === 'assistant') {
                if (! empty($message['tool_calls'])) {
                    $contents[] = ['role' => 'model', 'parts' => $message['raw'] ?? array_map(fn (array $c) => [
                        'functionCall' => ['name' => $c['name'], 'args' => (object) $c['args']],
                    ], $message['tool_calls'])];
                } else {
                    $contents[] = ['role' => 'model', 'parts' => [['text' => (string) ($message['text'] ?? '')]]];
                }
            } else {
                $contents[] = ['role' => 'user', 'parts' => array_map(fn (array $r) => [
                    'functionResponse' => ['name' => $r['name'], 'response' => ['result' => $r['content']]],
                ], $message['results'])];
            }
        }

        return $contents;
    }
}
