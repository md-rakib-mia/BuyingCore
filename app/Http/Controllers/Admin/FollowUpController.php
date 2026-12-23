<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FollowUpTaskRequest;
use App\Models\Delivery;
use App\Models\FollowUpTask;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Follow-up dashboard: what needs chasing today. Sections appear only when the user may see the
 * underlying module, so this page never reveals data the user could not open elsewhere.
 */
class FollowUpController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('view-follow-ups');

        $user = $request->user();

        return view('admin.followups.index', [
            'tasks' => FollowUpTask::query()->open()->with(['order:id,order_number', 'assignee:id,name'])->orderByRaw('due_date IS NULL')->orderBy('due_date')->limit(50)->get(),
            'lateOrders' => $user->hasPermission('orders')
                ? Order::query()->whereNotIn('status', [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED])
                    ->whereDate('requested_date', '<', today())->orderBy('requested_date')->limit(25)->get(['id', 'order_number', 'customer_name', 'status', 'requested_date'])
                : collect(),
            'delayedDeliveries' => $user->hasPermission('deliveries')
                ? Delivery::query()->delayed()->with('order:id,order_number')->orderBy('expected_delivery_date')->limit(25)->get()
                : collect(),
            'overdueInvoices' => $user->hasPermission('invoices')
                ? Invoice::query()->overdue()->with(['order:id,order_number', 'customer:id,name'])->orderBy('due_date')->limit(25)->get()
                : collect(),
            'staff' => User::query()->privileged()->active()->orderBy('name')->get(['id', 'name']),
            'orders' => $user->hasPermission('orders') ? Order::query()->whereNotIn('status', [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED])->latest('id')->limit(100)->get(['id', 'order_number']) : collect(),
        ]);
    }

    public function store(FollowUpTaskRequest $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();
        $this->assertAssignee($data['assigned_to'] ?? null);

        $task = new FollowUpTask([
            'order_id' => $data['order_id'],
            'title' => $data['title'],
            'details' => $data['details'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'assigned_to' => $data['assigned_to'] ?? null,
            'status' => FollowUpTask::STATUS_OPEN,
        ]);
        $task->forceFill(['created_by' => $request->user()->id])->save();

        $audit->log('followup.created', $task, ['order_id' => $task->order_id], $request->user());

        return back()->with('success', 'Follow-up task added.');
    }

    public function update(Request $request, FollowUpTask $task, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('view-follow-ups');

        $status = $request->validate(['status' => ['required', 'in:open,done']])['status'];

        $task->status = $status;
        $task->forceFill(['completed_at' => $status === FollowUpTask::STATUS_DONE ? now() : null])->save();

        $audit->log('followup.'.($status === FollowUpTask::STATUS_DONE ? 'completed' : 'reopened'), $task, [], $request->user());

        return back()->with('success', $status === FollowUpTask::STATUS_DONE ? 'Task marked done.' : 'Task reopened.');
    }

    private function assertAssignee(mixed $id): void
    {
        if ($id !== null && ! User::query()->privileged()->active()->whereKey((int) $id)->exists()) {
            throw ValidationException::withMessages(['assigned_to' => 'Choose an active team member.']);
        }
    }
}
