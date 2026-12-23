<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

class AssignOrderFactoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Order|null $order */
        $order = $this->route('order');

        return $order !== null && $this->user()?->can('assignFactory', $order) === true;
    }

    protected function prepareForValidation(): void
    {
        // Treat empty string or "0" as explicit factory unassignment.
        $raw = $this->input('factory_id');
        if ($raw === '' || $raw === '0' || $raw === 0) {
            $this->merge(['factory_id' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'factory_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function factoryId(): ?int
    {
        $id = $this->validated('factory_id');

        return $id !== null ? (int) $id : null;
    }
}