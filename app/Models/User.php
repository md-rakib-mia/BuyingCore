<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    public const ROLE_OWNER_ADMIN = 'owner_admin';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_STAFF = 'staff';
    public const ROLE_CUSTOMER = 'customer';
    public const ROLE_SUPPLIER = 'supplier';

    /** Module permissions that can be granted to staff. */
    public const PERMISSIONS = [
        'orders', 'production', 'deliveries', 'invoices', 'payments',
        'customers', 'products', 'messages', 'reports', 'audit_logs',
        'merchandising', 'suppliers', 'qc', 'accounts', 'commercial',
        'settings', 'staff',
    ];

    /** Display names where plain title-casing is not enough. */
    public const PERMISSION_LABELS = [
        'merchandising' => 'Merchandising (enquiries, costing, quotations, samples)',
        'qc' => 'Quality control',
        'suppliers' => 'Suppliers & purchasing',
        'accounts' => 'Expenses & accounts',
        'commercial' => 'Export & commercial (L/C, invoices, packing lists)',
        'audit_logs' => 'Audit logs',
    ];

    public static function permissionLabel(string $permission): string
    {
        return self::PERMISSION_LABELS[$permission] ?? ucwords(str_replace('_', ' ', $permission));
    }

    /** Never available to anyone except the Owner Admin. */
    public const OWNER_ONLY_PERMISSIONS = ['settings', 'staff'];

    /**
     * role, is_active and must_change_password are deliberately NOT fillable
     * so they can never be set through mass assignment.
     */
    protected $fillable = [
        'name',
        'email',
        'username',
        'phone',
        'password',
        'terms_accepted_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'phone_index',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'sms_opt_in' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('phone')) {
                $normalized = PhoneNumber::normalize($user->phone);

                if ($normalized !== null) {
                    $user->phone = $normalized;
                }

                $user->phone_index = $normalized === null ? null : PhoneNumber::blindIndex($normalized);
            }
        });
    }

    // ----- Relationships -----

    public function permissions(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'customer_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'customer_id');
    }

    public function assistantConversations(): HasMany
    {
        return $this->hasMany(AssistantConversation::class);
    }

    // ----- Role and permission helpers -----

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isOwnerAdmin(): bool
    {
        return $this->role === self::ROLE_OWNER_ADMIN;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isStaff(): bool
    {
        return $this->role === self::ROLE_STAFF;
    }

    public function isSupplier(): bool
    {
        return $this->role === self::ROLE_SUPPLIER;
    }

    /** The first page after sign-in for this role. */
    public function homeUrl(): string
    {
        return match (true) {
            $this->isPrivileged() => route('admin.dashboard'),
            $this->isSupplier() => route('supplier.dashboard'),
            default => route('customer.dashboard'),
        };
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function isCustomer(): bool
    {
        return $this->role === self::ROLE_CUSTOMER;
    }

    /** Two-factor sign-in is switched on and the setup was confirmed with a valid code. */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /** True when the deployment requires 2FA for staff and this account has not set it up yet. */
    public function mustSetUpTwoFactor(): bool
    {
        return Setting::twoFactorRequired() && $this->isPrivileged() && ! $this->hasTwoFactor();
    }

    public function isPrivileged(): bool
    {
        return in_array($this->role, config('buyingcore.privileged_roles'), true);
    }

    public function canAccessAdminPanel(): bool
    {
        return $this->is_active && $this->isPrivileged();
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isOwnerAdmin()) {
            return true;
        }

        $ownerOnly = in_array($permission, self::OWNER_ONLY_PERMISSIONS, true);

        if ($this->isAdmin()) {
            return ! $ownerOnly;
        }

        if ($this->isStaff() && ! $ownerOnly) {
            return $this->permissions->contains('permission', $permission);
        }

        return false;
    }

    // ----- Scopes -----

    public function scopeCustomers(Builder $query): Builder
    {
        return $query->where('role', self::ROLE_CUSTOMER);
    }

    public function scopePrivileged(Builder $query): Builder
    {
        return $query->whereIn('role', config('buyingcore.privileged_roles'));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeByLogin(Builder $query, string $login): Builder
    {
        return $query->where(function (Builder $q) use ($login) {
            $q->where('email', $login)->orWhere('username', $login);
        });
    }

    public function scopeWherePhone(Builder $query, ?string $phone): Builder
    {
        return PhoneNumber::whereMatches($query, 'phone_index', $phone);
    }
}
