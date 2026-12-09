<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ReminderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreServiceReminderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reminders.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'client_id' => ['nullable', 'integer', 'exists:clients,id'],
            'source_service_order_id' => ['nullable', 'integer', 'exists:service_orders,id'],
            'reminder_type' => ['required', 'string', Rule::in(ReminderType::values())],
            'title' => ['nullable', 'string', 'max:160'],
            'due_at' => ['nullable', 'date'],
            'due_mileage_km' => ['nullable', 'integer', 'min:1', 'max:9999999'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
