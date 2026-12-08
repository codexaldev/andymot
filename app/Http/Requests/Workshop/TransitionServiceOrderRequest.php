<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ServiceOrderStatus;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TransitionServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');
        $user = $this->user();

        if (! $order instanceof ServiceOrder || $user === null) {
            return false;
        }

        $targetRaw = $this->input('to_status');
        $target = is_string($targetRaw) ? ServiceOrderStatus::tryFrom($targetRaw) : null;

        if ($target instanceof ServiceOrderStatus && $target->requiresCancellationPermission()) {
            return $user->can('cancel', $order);
        }

        return $user->can('transition', $order);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'to_status' => ['required', 'string', Rule::enum(ServiceOrderStatus::class)],
            'lock_version' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
