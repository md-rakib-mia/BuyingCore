<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaMilestone extends Model
{
    public const STATE_DONE = 'done';
    public const STATE_OVERDUE = 'overdue';
    public const STATE_DUE_SOON = 'due_soon';
    public const STATE_UPCOMING = 'upcoming';

    /** completed_on, completed_by, last_alerted_on and created_by are set by TaService only. */
    protected $fillable = ['name', 'planned_date', 'responsible_id', 'notes'];

    protected function casts(): array
    {
        return [
            'planned_date' => 'date',
            'completed_on' => 'date',
            'last_alerted_on' => 'date',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('completed_on');
    }

    /** Milestones of orders that are still being worked on. */
    public function scopeOnLiveOrders(Builder $query): Builder
    {
        return $query->whereHas('order', fn ($o) => $o->whereNotIn('status', [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED]));
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->open()->whereDate('planned_date', '<', today());
    }

    public function isDone(): bool
    {
        return $this->completed_on !== null;
    }

    public function state(): string
    {
        if ($this->isDone()) {
            return self::STATE_DONE;
        }

        if ($this->planned_date->lt(today())) {
            return self::STATE_OVERDUE;
        }

        if ($this->planned_date->lte(today()->addDays((int) config('buyingcore.ta.due_soon_days')))) {
            return self::STATE_DUE_SOON;
        }

        return self::STATE_UPCOMING;
    }

    public function daysLate(): int
    {
        return $this->state() === self::STATE_OVERDUE ? (int) $this->planned_date->diffInDays(today()) : 0;
    }

    /** Days between planned and actual completion; positive = finished late. Null while open. */
    public function varianceDays(): ?int
    {
        return $this->isDone() ? (int) $this->planned_date->diffInDays($this->completed_on, false) : null;
    }

    public function badgeClass(): string
    {
        return match ($this->state()) {
            self::STATE_DONE => 'success',
            self::STATE_OVERDUE => 'danger',
            self::STATE_DUE_SOON => 'warning',
            default => 'secondary',
        };
    }

    public function stateLabel(): string
    {
        return match ($this->state()) {
            self::STATE_DONE => 'Done',
            self::STATE_OVERDUE => 'Overdue',
            self::STATE_DUE_SOON => 'Due soon',
            default => 'Upcoming',
        };
    }
}
