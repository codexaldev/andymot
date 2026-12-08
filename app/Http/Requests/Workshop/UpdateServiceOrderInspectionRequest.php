<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\ExteriorConditionTag;
use App\Enums\InspectionItemStatus;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateServiceOrderInspectionRequest extends FormRequest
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
        $rules = [
            'lock_version' => ['required', 'integer', 'min:1'],
            'exterior_condition_tags' => ['sometimes', 'array'],
            'exterior_condition_tags.*' => ['string', Rule::enum(ExteriorConditionTag::class)],
            'exterior_notes' => ['nullable', 'string', 'max:1000'],
            'valuables_notes' => ['nullable', 'string', 'max:1000'],
        ];

        foreach (ServiceOrderInspection::CHECKLIST_FIELDS as $field) {
            $rules[$field] = ['required', 'string', Rule::enum(InspectionItemStatus::class)];
        }

        return $rules;
    }
}
