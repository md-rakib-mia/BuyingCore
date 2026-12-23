<?php

namespace App\Http\Controllers;

use App\Http\Requests\Customer\AssistantMessageRequest;
use App\Models\AssistantConversation;
use App\Services\Assistant\AssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** JSON endpoints behind the floating chat widget (customer and admin panels). */
class AssistantController extends Controller
{
    public function ask(AssistantMessageRequest $request, AssistantService $assistant): JsonResponse
    {
        $conversation = null;

        if ($request->filled('conversation_id')) {
            // forUser() makes someone else's conversation id look nonexistent (404).
            $conversation = AssistantConversation::query()->forUser($request->user())->findOrFail((int) $request->input('conversation_id'));
            $this->authorize('view', $conversation);
        }

        $reply = $assistant->ask($request->user(), $conversation, $request->validated('message'));

        return response()->json([
            'reply' => $reply->text,
            'conversation_id' => $reply->conversationId,
            'notice' => $reply->notice,
        ]);
    }

    /** Earlier turns of one of the user's own conversations (for reopening the widget). */
    public function history(Request $request, int $conversation): JsonResponse
    {
        $this->authorize('use-assistant');

        $conv = AssistantConversation::query()->forUser($request->user())->findOrFail($conversation);
        $this->authorize('view', $conv);

        return response()->json([
            'messages' => $conv->messages()->orderByDesc('id')->limit(30)->get(['role', 'content'])->reverse()->values(),
        ]);
    }

    public function latest(Request $request): JsonResponse
    {
        $this->authorize('use-assistant');

        $conv = AssistantConversation::query()->forUser($request->user())->latest('id')->first(['id']);

        return response()->json(['conversation_id' => $conv?->id]);
    }
}
