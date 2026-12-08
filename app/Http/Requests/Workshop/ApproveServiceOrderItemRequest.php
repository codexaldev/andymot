<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ServiceOrderItemApprovalStatus;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ApproveServiceOrderItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');

        return $order instanceof ServiceOrder
            && ($this->user()?->can('update', $order) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'approval_status' => ['required', 'string', Rule::enum(ServiceOrderItemApprovalStatus::class)],
        ];
    }
}
