<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A fabric, trim, accessory or packaging item kept in stock. Quantity changes only through MaterialService. */
class Material extends Model
{
    public const CATEGORIES = ['fabric' => 'Fabric', 'trims' => 'Trims', 'accessories' => 'Accessories', 'packaging' => 'Packaging'];
    public const UNITS = ['m' => 'metre', 'yd' => 'yard', 'kg' => 'kg', 'g' => 'gram', 'pcs' => 'piece', 'set' => 'set', 'cone' => 'cone', 'roll' => 'roll'];

    /** on_hand_milli and is_active are not fillable: the service sets them. */
    protected $fillable = ['code', 'name', 'category', 'unit', 'reorder_level_milli'];

    protected function casts(): array
    {
        return ['reorder_level_milli' => 'integer', 'on_hand_milli' => 'integer', 'is_active' => 'boolean'];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MaterialMovement::class)->latest('id');
    }

    public function isLow(): bool
    {
        return $this->reorder_level_milli > 0 && $this->on_hand_milli <= $this->reorder_level_milli;
    }

    /** 1250 -> "1.250" (always three decimals, thousands separated). */
    public static function format(int $milli): string
    {
        $sign = $milli < 0 ? '-' : '';
        $abs = abs($milli);

        return $sign.number_format(intdiv($abs, 1000)).'.'.str_pad((string) ($abs % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** Plain 1250 -> "1.250" with no thousands separator, for form fields. */
    public static function plain(int $milli): string
    {
        return str_replace(',', '', self::format($milli));
    }
}
