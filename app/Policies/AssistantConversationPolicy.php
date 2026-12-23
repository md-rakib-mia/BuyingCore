<?php

namespace App\Policies;

use App\Models\AssistantConversation;
use App\Models\User;

/**
 * Conversations are private to their owner. Not even an Owner Admin may read another user's
 * assistant conversation through the app.
 */
class AssistantConversationPolicy
{
    public function view(User $user, AssistantConversation $conversation): bool
    {
        return $user->is_active && (int) $conversation->user_id === (int) $user->getKey();
    }

    public function delete(User $user, AssistantConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }
}
