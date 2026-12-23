<?php

namespace App\Services;

use App\Mail\TaDigestMail;
use App\Models\TaMilestone;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Daily Time & Action alerts, one email digest per person (not one per milestone).
 *
 * Who is told: the milestone's responsible person; else the order's creator if still an active team
 * member; else every active Owner Admin. Customers are never emailed from here.
 *
 * What is told: milestones that are overdue or due within TA_DUE_SOON_DAYS. A milestone is mentioned
 * once when it first qualifies, and then again every TA_REPEAT_DAYS while it stays overdue.
 * A milestone is marked "alerted" only after its email was accepted by the mail transport, so a
 * broken SMTP server means it is retried tomorrow instead of being silently lost.
 */
class TaAlertService
{
    /** @return array{milestones:int,recipients:int,failed:int} */
    public function run(): array
    {
        $soon = today()->addDays((int) config('buyingcore.ta.due_soon_days'));
        $repeatBefore = today()->subDays(max(1, (int) config('buyingcore.ta.repeat_days')));

        $due = TaMilestone::query()
            ->open()->onLiveOrders()
            ->whereDate('planned_date', '<=', $soon)
            ->where(function ($q) use ($repeatBefore) {
                $q->whereNull('last_alerted_on')
                    ->orWhere(fn ($r) => $r->whereDate('planned_date', '<', today())->whereDate('last_alerted_on', '<=', $repeatBefore));
            })
            ->with(['order:id,order_number,created_by,requested_date', 'responsible:id,name,email,is_active'])
            ->orderBy('planned_date')
            ->get();

        $byRecipient = [];
        $users = [];

        foreach ($due as $milestone) {
            foreach ($this->recipientsFor($milestone) as $user) {
                $users[$user->id] = $user;
                $byRecipient[$user->id][] = $milestone;
            }
        }

        $alerted = [];
        $failed = 0;

        foreach ($byRecipient as $userId => $items) {
            try {
                Mail::to($users[$userId]->email)->send(new TaDigestMail($users[$userId]->name, collect($items)->map(fn (TaMilestone $m) => [
                    'order' => $m->order->order_number,
                    'name' => $m->name,
                    'planned' => $m->planned_date->format('d M Y'),
                    'late' => $m->daysLate(),
                ])->all()));

                foreach ($items as $m) {
                    $alerted[$m->id] = true;
                }
            } catch (Throwable $e) {
                $failed++;
                Log::error('T&A alert email could not be sent to user '.$userId.': '.$e->getMessage());
            }
        }

        if ($alerted !== []) {
            TaMilestone::query()->whereIn('id', array_keys($alerted))->update(['last_alerted_on' => today()]);
        }

        return ['milestones' => count($alerted), 'recipients' => count($byRecipient) - $failed, 'failed' => $failed];
    }

    /** @return Collection<int, User> */
    private function recipientsFor(TaMilestone $milestone): Collection
    {
        $active = fn () => User::query()->privileged()->active();

        if ($milestone->responsible && $milestone->responsible->is_active) {
            return collect([$milestone->responsible]);
        }

        if ($milestone->order->created_by && ($creator = $active()->whereKey($milestone->order->created_by)->first())) {
            return collect([$creator]);
        }

        return User::query()->active()->where('role', User::ROLE_OWNER_ADMIN)->get();
    }
}
