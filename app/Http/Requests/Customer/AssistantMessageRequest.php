<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class AssistantMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('use-assistant') ?? false;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:1', 'max:'.(int) config('assistant.max_message_chars', 1000)],
            // Ownership of the conversation is checked by AssistantConversationPolicy in the controller.
            'conversation_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
