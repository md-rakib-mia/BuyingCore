<?php

namespace App\Services\Assistant\Llm;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Shared HTTP behaviour: timeouts, bounded retries, status mapping, safe JSON decoding. */
abstract class HttpProvider implements LlmProvider
{
    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws ProviderException
     */
    protected function post(string $url, array $headers, array $body): array
    {
        try {
            $response = Http::withHeaders($headers)
                ->acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout((int) config('assistant.timeout_seconds', 20))
                ->retry(
                    (int) config('assistant.retries', 1) + 1,
                    (int) config('assistant.retry_sleep_ms', 400),
                    fn (\Throwable $e) => $e instanceof ConnectionException
                        || ($e instanceof RequestException && $e->response->serverError()),
                    throw: false,
                )
                ->post($url, $body);
        } catch (ConnectionException $e) {
            throw new ProviderException(ProviderException::TIMEOUT, $e);
        }

        return $this->decode($response);
    }

    /** @return array<string, mixed> */
    private function decode(Response $response): array
    {
        if ($response->status() === 401 || $response->status() === 403) {
            throw new ProviderException(ProviderException::AUTH);
        }

        if ($response->status() === 429) {
            throw new ProviderException(ProviderException::RATE_LIMITED);
        }

        if ($response->serverError()) {
            throw new ProviderException(ProviderException::SERVER);
        }

        if ($response->failed()) {
            throw new ProviderException(ProviderException::BAD_RESPONSE);
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new ProviderException(ProviderException::BAD_RESPONSE);
        }

        return $json;
    }

    protected function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
