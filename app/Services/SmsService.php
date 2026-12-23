<?php

namespace App\Services;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Text messages to opted-in customers. Best effort: a broken gateway never breaks the order, invoice or status
 * change that triggered the message. "sent" means the gateway accepted the request, not that a phone received it.
 *
 * Sent only when: SMS is enabled, the customer is an active customer who ticked "SMS updates", the stored mobile number
 * is valid, and the customer's daily limit is not used up. The number and the text are never logged.
 */
class SmsService
{
    public const MAX_LENGTH = 320;

    public function enabled(): bool
    {
        return in_array(config('sms.driver'), ['log', 'http'], true);
    }

    /** @return 'sent'|'failed'|'skipped' */
    public function send(User $user, string $kind, string $message): string
    {
        if (! $this->enabled() || ! $user->isCustomer() || ! $user->is_active || ! $user->sms_opt_in) {
            return 'skipped';
        }

        $number = PhoneNumber::normalize((string) $user->phone);
        $text = $this->clean($message);

        if ($number === null || $text === '') {
            return $this->record($user, $kind, 'skipped');
        }

        // Attempts count, not only successes, so a flapping gateway cannot be retried without limit (parallel requests may overshoot by one).
        $limit = max(0, (int) config('sms.daily_limit_per_user'));
        $today = DB::table('sms_logs')->where('user_id', $user->id)->whereIn('outcome', ['sent', 'failed'])->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= $limit) {
            return $this->record($user, $kind, 'skipped');
        }

        try {
            $ok = config('sms.driver') === 'log' ? true : $this->post($number, $text);
        } catch (Throwable $e) {
            Log::warning('SMS could not be sent', ['kind' => $kind, 'user_id' => $user->id, 'error' => $e::class]);
            $ok = false;
        }

        if (config('sms.driver') === 'log') {
            Log::info('SMS (log driver)', ['kind' => $kind, 'user_id' => $user->id]);
        }

        return $this->record($user, $kind, $ok ? 'sent' : 'failed');
    }

    private function post(string $number, string $text): bool
    {
        $url = (string) config('sms.url');

        if (! str_starts_with($url, 'https://')) {
            throw new \RuntimeException('The SMS gateway URL must start with https://');
        }

        $fields = array_filter([
            config('sms.key_field') => config('sms.api_key'),
            config('sms.sender_field') => config('sms.sender_id'),
            config('sms.to_field') => $this->gatewayNumber($number),
            config('sms.message_field') => $text,
        ], fn ($v) => $v !== '' && $v !== null);

        $response = Http::asForm()->timeout((int) config('sms.timeout_seconds'))->post($url, $fields);

        if (! $response->successful()) {
            return false;
        }

        $match = (string) config('sms.success_match');

        return $match === '' || str_contains($response->body(), $match);
    }

    /** PhoneNumber::normalize gives +8801XXXXXXXXX; gateways usually want 8801XXXXXXXXX. */
    private function gatewayNumber(string $normalized): string
    {
        return ltrim($normalized, '+');
    }

    private function clean(string $message): string
    {
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $message) ?? '');

        return mb_substr($text, 0, self::MAX_LENGTH);
    }

    private function record(User $user, string $kind, string $outcome): string
    {
        DB::table('sms_logs')->insert(['user_id' => $user->id, 'kind' => $kind, 'outcome' => $outcome, 'created_at' => now()]);

        return $outcome;
    }
}
