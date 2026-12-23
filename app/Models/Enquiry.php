<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Enquiry extends Model
{
    public const STATUS_NEW = 'new';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_CONVERTED = 'converted';
    public const STATUS_CLOSED = 'closed';

    public const LABELS = [
        self::STATUS_NEW => 'New',
        self::STATUS_IN_REVIEW => 'In review',
        self::STATUS_QUOTED => 'Quoted',
        self::STATUS_ACCEPTED => 'Accepted',
        self::STATUS_CONVERTED => 'Converted to order',
        self::STATUS_CLOSED => 'Closed',
    ];

    public const SOURCE_PORTAL = 'portal';
    public const SOURCE_STAFF = 'staff';

    /** enquiry_number, customer_id, status, source and created_by are set by the service. */
    protected $fillable = ['title', 'description', 'target_date'];

    protected function casts(): array
    {
        return [
            'description' => 'encrypted',
            'target_date' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function styles(): HasMany
    {
        return $this->hasMany(Style::class)->orderBy('id');
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->latest('id');
    }

    /** Styles and the quotation can change only until the buyer has accepted or the enquiry is finished. */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_NEW, self::STATUS_IN_REVIEW, self::STATUS_QUOTED], true);
    }

    /** Staff can still edit the request itself (title, notes, styles). */
    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_NEW, self::STATUS_IN_REVIEW], true);
    }

    public function statusLabel(): string
    {
        return self::LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function scopeForCustomer(Builder $query, User $user): Builder
    {
        return $query->where('customer_id', $user->id);
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return array_key_exists((string) $status, self::LABELS) ? $query->where('status', $status) : $query;
    }
}
