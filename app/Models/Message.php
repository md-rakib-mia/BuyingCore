<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = ['customer_id', 'sender_id', 'from_customer', 'body'];

    protected function casts(): array
    {
        return [
            'from_customer' => 'boolean',
            'body' => 'encrypted',
            'read_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /** Thread scope: only this customer's messages. */
    public function scopeForCustomer(Builder $query, User $user): Builder
    {
        return $query->where('customer_id', $user->id);
    }

    /** Customer messages the admin team has not read yet. */
    public function scopeUnreadByAdmin(Builder $query): Builder
    {
        return $query->where('from_customer', true)->whereNull('read_at');
    }

    /** Admin replies the customer has not read yet. */
    public function scopeUnreadByCustomer(Builder $query): Builder
    {
        return $query->where('from_customer', false)->whereNull('read_at');
    }
}
