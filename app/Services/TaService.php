<?php

namespace App\Services;

use App\Models\Order;
use App\Models\TaMilestone;
use App\Models\User;
use App\Services\Concerns\CleansInput;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Time & Action calendar: dated milestones per order (yarn booking, PP approval, cutting, ex-factory ...).
 *
 * Policy (also in docs/ASSUMPTIONS.md):
 *  - Milestones can only be created or changed while the order is live (not delivered or cancelled).
 *  - The template is worked backwards from a target (ex-factory) date; dates can be edited afterwards.
 *  - A milestone is completed on a date that is today or earlier, never in the future.
 *  - Nothing forces milestones to be completed in order: real factories overlap steps.
 *
 * Callers must authorize first (OrderPolicy::update); this class holds no permission checks.
 */
class TaService
{
    use CleansInput;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * @return array<int, TaMilestone>
     *
     * @throws ValidationException
     */
    public function generate(Order $order, mixed $targetDate, User $actor): array
    {
        $errors = [];
        $target = $this->parseDate($targetDate, 'target_date', $errors);

        if ($target === null && ! isset($errors['target_date'])) {
            $errors['target_date'] = 'Choose the delivery (ex-factory) date.';
        }

        if ($target !== null && $target->lt(today())) {
            $errors['target_date'] = 'The delivery date cannot be in the past.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($order, $target, $actor) {
            // Lock the order first so two clicks cannot create the template twice.
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $this->assertLive($locked);

            if ($locked->taMilestones()->exists()) {
                throw ValidationException::withMessages(['target_date' => 'This order already has a T&A calendar. Edit or add milestones instead.']);
            }

            $made = [];

            foreach ((array) config('buyingcore.ta.template') as [$name, $daysBefore]) {
                $milestone = new TaMilestone([
                    'name' => $name,
                    'planned_date' => $target->copy()->subDays((int) $daysBefore),
                    'responsible_id' => null,
                    'notes' => null,
                ]);
                $milestone->forceFill(['order_id' => $locked->id, 'created_by' => $actor->id])->save();
                $made[] = $milestone;
            }

            $this->audit->log('ta.generated', $locked, ['target_date' => $target->toDateString(), 'milestones' => count($made)], $actor);

            return $made;
        });
    }

    /**
     * @param  array<string, mixed>  $data  name, planned_date, responsible_id?, notes?
     *
     * @throws ValidationException
     */
    public function add(Order $order, array $data, User $actor): TaMilestone
    {
        $clean = $this->clean($data);

        return DB::transaction(function () use ($order, $clean, $actor) {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $this->assertLive($locked);

            if ($locked->taMilestones()->count() >= (int) config('buyingcore.ta.max_milestones_per_order')) {
                throw ValidationException::withMessages(['name' => 'This order already has the maximum number of milestones.']);
            }

            $milestone = new TaMilestone($clean);
            $milestone->forceFill(['order_id' => $locked->id, 'created_by' => $actor->id])->save();

            $this->audit->log('ta.added', $milestone, ['order_id' => $locked->id, 'name' => $clean['name'], 'planned_date' => $clean['planned_date']->toDateString()], $actor);

            return $milestone;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(TaMilestone $milestone, array $data, User $actor): TaMilestone
    {
        $clean = $this->clean($data);

        return DB::transaction(function () use ($milestone, $clean, $actor) {
            $locked = $this->lockMilestone($milestone);
            $this->assertLive($locked->order);

            $before = ['name' => $locked->name, 'planned_date' => $locked->planned_date->toDateString(), 'responsible_id' => $locked->responsible_id];

            // A moved date or a new owner is news worth alerting again.
            $moved = ! $locked->planned_date->equalTo($clean['planned_date']) || $locked->responsible_id !== ($clean['responsible_id'] ?? null);

            $locked->fill($clean);
            $moved && $locked->last_alerted_on = null;
            $locked->save();

            $this->audit->log('ta.updated', $locked, ['order_id' => $locked->order_id, 'before' => $before, 'after' => ['name' => $locked->name, 'planned_date' => $locked->planned_date->toDateString(), 'responsible_id' => $locked->responsible_id]], $actor);

            return $locked;
        });
    }

    /** @throws ValidationException */
    public function complete(TaMilestone $milestone, mixed $date, User $actor): TaMilestone
    {
        $errors = [];
        $on = $this->parseDate($date, 'completed_on', $errors) ?? today();

        if ($on->gt(today())) {
            $errors['completed_on'] = 'A milestone cannot be completed on a future date.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($milestone, $on, $actor) {
            $locked = $this->lockMilestone($milestone);
            $this->assertLive($locked->order);

            if ($locked->isDone()) {
                throw ValidationException::withMessages(['completed_on' => 'This milestone is already completed.']);
            }

            $locked->forceFill(['completed_on' => $on, 'completed_by' => $actor->id])->save();

            $this->audit->log('ta.completed', $locked, ['order_id' => $locked->order_id, 'planned_date' => $locked->planned_date->toDateString(), 'completed_on' => $on->toDateString(), 'variance_days' => $locked->varianceDays()], $actor);

            return $locked;
        });
    }

    /** @throws ValidationException */
    public function reopen(TaMilestone $milestone, User $actor): TaMilestone
    {
        return DB::transaction(function () use ($milestone, $actor) {
            $locked = $this->lockMilestone($milestone);
            $this->assertLive($locked->order);

            if (! $locked->isDone()) {
                throw ValidationException::withMessages(['completed_on' => 'This milestone is not completed.']);
            }

            $locked->forceFill(['completed_on' => null, 'completed_by' => null, 'last_alerted_on' => null])->save();

            $this->audit->log('ta.reopened', $locked, ['order_id' => $locked->order_id], $actor);

            return $locked;
        });
    }

    /** @throws ValidationException */
    public function delete(TaMilestone $milestone, User $actor): void
    {
        DB::transaction(function () use ($milestone, $actor) {
            $locked = $this->lockMilestone($milestone);
            $this->assertLive($locked->order);

            $this->audit->log('ta.deleted', $locked, ['order_id' => $locked->order_id, 'name' => $locked->name, 'was_done' => $locked->isDone()], $actor);
            $locked->delete();
        });
    }

    // --------------------------------------------------------------- helpers

    private function lockMilestone(TaMilestone $milestone): TaMilestone
    {
        // Lock before reading anything else (MySQL REPEATABLE READ: see docs/ASSUMPTIONS.md).
        $locked = TaMilestone::query()->whereKey($milestone->getKey())->lockForUpdate()->firstOrFail();
        $locked->setRelation('order', Order::query()->findOrFail($locked->order_id));

        return $locked;
    }

    /** @throws ValidationException */
    private function assertLive(Order $order): void
    {
        if (in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_DELIVERED], true)) {
            throw ValidationException::withMessages(['name' => 'The T&A calendar of a '.strtolower(Order::LABELS[$order->status]).' order is read-only.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name: string, planned_date: Carbon, responsible_id: ?int, notes: ?string}
     *
     * @throws ValidationException
     */
    private function clean(array $data): array
    {
        $errors = [];

        $name = $this->text($data['name'] ?? null, 100);
        $name === null && $errors['name'] = 'Enter the milestone name.';

        $planned = $this->parseDate($data['planned_date'] ?? null, 'planned_date', $errors);
        $planned === null && ! isset($errors['planned_date']) && $errors['planned_date'] = 'Choose the planned date.';

        $responsible = null;
        if (filled($data['responsible_id'] ?? null)) {
            $responsible = (int) $data['responsible_id'];
            if (! User::query()->privileged()->active()->whereKey($responsible)->exists()) {
                $errors['responsible_id'] = 'Choose an active team member.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['name' => $name, 'planned_date' => $planned, 'responsible_id' => $responsible, 'notes' => $this->text($data['notes'] ?? null, 255)];
    }
}
