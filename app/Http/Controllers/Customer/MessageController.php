<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\SendMessageRequest;
use App\Models\Message;
use App\Services\MessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class MessageController extends Controller
{
    public function index(Request $request, MessageService $messages): View
    {
        $customer = $request->user();
        $this->authorize('viewThread', [Message::class, $customer]);

        $thread = $messages->thread($customer);
        $messages->markReadByCustomer($customer);

        return view('customer.messages.index', ['thread' => $thread, 'lastId' => (int) $thread->max('id')]);
    }

    public function store(SendMessageRequest $request, MessageService $messages): RedirectResponse|JsonResponse
    {
        $customer = $request->user();
        $this->authorize('sendInThread', [Message::class, $customer]);

        $message = $messages->sendFromCustomer($customer, $request->validated('body'));

        if ($request->expectsJson()) {
            return response()->json(['message' => $this->present($message)], 201);
        }

        return redirect()->route('customer.messages.index')->with('success', 'Message sent.');
    }

    /** Polling endpoint: messages newer than ?after=ID. */
    public function poll(Request $request, MessageService $messages): JsonResponse
    {
        $customer = $request->user();
        $this->authorize('viewThread', [Message::class, $customer]);

        $after = max(0, (int) $request->query('after'));
        $new = $messages->thread($customer, $after);

        if ($new->contains(fn (Message $m) => ! $m->from_customer)) {
            $messages->markReadByCustomer($customer);
        }

        return response()->json([
            'messages' => $new->map(fn (Message $m) => $this->present($m))->values(),
            'unread' => $messages->unreadForCustomer($customer),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Message $m): array
    {
        return [
            'id' => $m->id,
            'mine' => (bool) $m->from_customer,
            'body' => $m->body,
            'at' => $m->created_at?->timezone(config('app.timezone'))->format('d M Y, H:i'),
        ];
    }
}
