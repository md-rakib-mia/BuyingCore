<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\SendMessageRequest;
use App\Models\Message;
use App\Models\User;
use App\Services\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', Message::class);

        $threads = User::query()->customers()->whereHas('messages')
            ->withCount(['messages as unread_count' => fn ($q) => $q->unreadByAdmin()])
            ->withMax('messages', 'created_at')
            ->orderByDesc('unread_count')->orderByDesc('messages_max_created_at')
            ->paginate(20);

        return view('admin.messages.index', ['threads' => $threads]);
    }

    public function show(User $customer, MessageService $messages): View
    {
        abort_unless($customer->isCustomer(), 404);
        $this->authorize('viewThread', [Message::class, $customer]);

        $thread = $messages->thread($customer);
        $messages->markReadByStaff($customer);

        return view('admin.messages.thread', ['customer' => $customer, 'thread' => $thread, 'lastId' => (int) $thread->max('id')]);
    }

    public function reply(SendMessageRequest $request, User $customer, MessageService $messages): RedirectResponse|JsonResponse
    {
        abort_unless($customer->isCustomer(), 404);
        $this->authorize('sendInThread', [Message::class, $customer]);

        $message = $messages->replyAsStaff($customer, $request->user(), $request->validated('body'));

        if ($request->expectsJson()) {
            return response()->json(['message' => $this->present($message)], 201);
        }

        return back()->with('success', 'Reply sent.');
    }

    public function poll(Request $request, User $customer, MessageService $messages): JsonResponse
    {
        abort_unless($customer->isCustomer(), 404);
        $this->authorize('viewThread', [Message::class, $customer]);

        $new = $messages->thread($customer, max(0, (int) $request->query('after')));

        if ($new->contains(fn (Message $m) => $m->from_customer)) {
            $messages->markReadByStaff($customer);
        }

        return response()->json(['messages' => $new->map(fn (Message $m) => $this->present($m))->values()]);
    }

    /** @return array<string, mixed> */
    private function present(Message $m): array
    {
        return [
            'id' => $m->id,
            'mine' => ! $m->from_customer,
            'body' => $m->body,
            'at' => $m->created_at?->timezone(config('app.timezone'))->format('d M Y, H:i'),
        ];
    }
}
