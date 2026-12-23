<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A manufacturing factory or raw-material vendor.
 * Sensitive fields (phone, address, notes) are encrypted at rest.
 */
class Supplier extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const TYPE_MATERIAL = 'material';
    public const TYPE_FACTORY = 'factory';

    public const TYPES = [
        self::TYPE_MATERIAL,
        self::TYPE_FACTORY,
    ];

    public const TYPE_LABELS = [
        self::TYPE_MATERIAL => 'Material supplier',
        self::TYPE_FACTORY => 'Factory',
    ];

    /**
     * `is_active` is toggled only via the dedicated controller action.
     * `lines_count`, `workers_count`, and `daily_capacity_pcs` are managed by FactoryComplianceService.
     */
    protected $fillable = [
        'name',
        'type',
        'contact_person',
        'email',
        'phone',
        'address',
        'payment_terms',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'address' => 'encrypted',
            'notes' => 'encrypted',
            'is_active' => 'boolean',
            'lines_count' => 'integer',
            'workers_count' => 'integer',
            'daily_capacity_pcs' => 'integer',
        ];
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** Portal logins belonging to this supplier. */
    public function logins(): HasMany
    {
        return $this->hasMany(User::class)
            ->where('role', User::ROLE_SUPPLIER)
            ->orderBy('name');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(FactoryCertificate::class)->orderBy('expires_on');
    }

    public function isFactory(): bool
    {
        return $this->type === self::TYPE_FACTORY;
    }

    public function scopeFactories(Builder $query): Builder
    {
        return $query->where('type', self::TYPE_FACTORY);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        // Escape LIKE wildcards so literal "%" or "_" does not match all rows.
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(
            fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('contact_person', 'like', $like)
        );
    }
}