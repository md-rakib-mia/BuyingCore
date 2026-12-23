<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes append-only audit entries.
 *
 * Metadata is sanitised before it is stored: keys that look sensitive (passwords,
 * OTPs, tokens, keys, contact details, addresses, free-text notes and message
 * bodies) are replaced with "[redacted]", long strings are truncated, and nesting
 * is capped. Callers should still log identifiers and field names, not values.
 */
class AuditLogger
{
    private const SENSITIVE_FRAGMENTS = [
        'password', 'passcode', 'otp', 'token', 'secret', 'api_key', 'apikey', 'authorization',
        'phone', 'contact_number', 'address', 'email', 'notes', 'body',
    ];

    /** Redacted only when they appear as a whole word in the key, for example "pin" or "user_pin". */
    private const SENSITIVE_WORDS = ['pin', 'cvv'];

    private const MAX_STRING = 300;
    private const MAX_DEPTH = 3;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(string $action, ?Model $entity = null, array $metadata = [], ?User $actor = null): ActivityLog
    {
        $actor ??= auth()->user();

        return ActivityLog::create([
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'entity_type' => $entity !== null ? class_basename($entity) : null,
            'entity_id' => $entity?->getKey(),
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
            'metadata' => $metadata === [] ? null : $this->sanitize($metadata),
        ]);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sanitize(array $data, int $depth = 0): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitiveKey($key)) {
                $clean[$key] = '[redacted]';

                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $depth >= self::MAX_DEPTH ? '[nested data omitted]' : $this->sanitize($value, $depth + 1);
            } elseif (is_string($value)) {
                $clean[$key] = mb_strlen($value) > self::MAX_STRING ? mb_substr($value, 0, self::MAX_STRING).'…' : $value;
            } elseif (is_scalar($value) || $value === null) {
                $clean[$key] = $value;
            } else {
                $clean[$key] = '[unsupported value]';
            }
        }

        return $clean;
    }

    private function isSensitiveKey(string $key): bool
    {
        $key = strtolower($key);

        if (array_intersect(self::SENSITIVE_WORDS, preg_split('/[^a-z0-9]+/', $key) ?: []) !== []) {
            return true;
        }

        foreach (self::SENSITIVE_FRAGMENTS as $fragment) {
            if (str_contains($key, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
