<?php

namespace App\Services\Assistant;

/** What the controller shows after one question. */
final class AssistantReply
{
    /** @param  array<int, string>  $tools */
    public function __construct(
        public readonly string $text,
        public readonly ?int $conversationId,
        public readonly bool $usedFallback = false,
        public readonly ?string $notice = null,
        public readonly array $tools = [],
    ) {
    }
}
