<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    private const CACHE_KEY = 'buyingcore.settings';

    protected $fillable = ['key', 'value'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /** @return array<string, string|null> */
    public static function allCached(): array
    {
        return Cache::rememberForever(
            self::CACHE_KEY,
            fn () => static::query()->pluck('value', 'key')->all()
        );
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = static::allCached();

        return ($all[$key] ?? null) !== null ? $all[$key] : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value === null ? null : (string) $value]
        );
    }

    /** Current minimum order quantity per order line. */
    public static function moq(): int
    {
        return max(1, (int) static::get('default_moq', config('buyingcore.default_moq')));
    }

    public static function twoFactorRequired(): bool
    {
        $v = static::get('two_factor_required');
        return ($v === null || $v === '') ? (bool) config('buyingcore.two_factor.required', false) : filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }
}
