<?php

namespace App\Policies;

use App\Models\Message;
use App\Models\User;
use App\Policies\Concerns\Ownership;

/**
 * Each customer has exactly one message thread, keyed by customer_id. Thread-level checks take the
 * customer as an extra argument: Gate::authorize('viewThread', [Message::class, $customer]).
 */
class MessagePolicy
{
    use Ownership;

    /** Admin inbox. */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('messages');
    }

    public function viewThread(User $user, User $customer): bool
    {
        if (! $customer->isCustomer()) {
            return false;
        }

        return $this->ownsAsCustomer($user, $customer->getKey()) || $user->hasPermission('messages');
    }

    /** Customers write into their own thread; staff reply into any customer's thread. */
    public function sendInThread(User $user, User $customer): bool
    {
        return $this->viewThread($user, $customer);
    }

    public function view(User $user, Message $message): bool
    {
        return $this->ownsAsCustomer($user, $message->customer_id) || $user->hasPermission('messages');
    }

    /** Only the admin side marks customer messages as read. */
    public function markRead(User $user, Message $message): bool
    {
        return $user->hasPermission('messages');
    }
}
