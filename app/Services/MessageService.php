<?php

namespace App\Services;

use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * One thread per customer, keyed by messages.customer_id. Bodies are encrypted at rest (model cast).
 * Callers authorize first (MessagePolicy); this service only enforces data rules.
 */
class MessageService
{
    public const MAX_LENGTH = 2000;
    public const PAGE = 50;

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** The customer writes into their own thread. */
    public function sendFromCustomer(User $customer, string $body): Message
    {
        return $this->store($customer, $customer, true, $body);
    }

    /** A team member replies into a customer's thread. */
    public function replyAsStaff(User $customer, User $staff, string $body): Message
    {
        return $this->store($customer, $staff, false, $body);
    }

    /**
     * Latest messages of a thread, oldest first, optionally only those after $afterId (polling).
     * Bounded: never more than PAGE rows.
     *
     * @return Collection<int, Message>
     */
    public function thread(User $customer, ?int $afterId = null): Collection
    {
        $query = Message::query()->forCustomer($customer);

        if ($afterId !== null) {
            return $query->where('id', '>', $afterId)->orderBy('id')->limit(self::PAGE)->get();
        }

        return $query->orderByDesc('id')->limit(self::PAGE)->get()->reverse()->values();
    }

    /** Customer opened the thread: admin replies become read. Returns the number marked. */
    public function markReadByCustomer(User $customer): int
    {
        return Message::query()->forCustomer($customer)->unreadByCustomer()->update(['read_at' => now()]);
    }

    /** A team member opened the thread: customer messages become read. */
    public function markReadByStaff(User $customer): int
    {
        return Message::query()->forCustomer($customer)->unreadByAdmin()->update(['read_at' => now()]);
    }

    public function unreadForCustomer(User $customer): int
    {
        return Message::query()->forCustomer($customer)->unreadByCustomer()->count();
    }

    private function store(User $customer, User $sender, bool $fromCustomer, string $body): Message
    {
        $body = trim($body);

        if ($body === '' || mb_strlen($body) > self::MAX_LENGTH) {
            throw ValidationException::withMessages(['body' => 'Write a message of up to '.self::MAX_LENGTH.' characters.']);
        }

        $message = new Message(['customer_id' => $customer->getKey(), 'sender_id' => $sender->getKey(), 'from_customer' => $fromCustomer, 'body' => $body]);
        $message->save();

        // The body is never logged: only that a message was sent and by which side.
        $this->audit->log('message.sent', $message, ['from_customer' => $fromCustomer], $sender);

        return $message;
    }
}
