<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Enums\DocumentSeriesType;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SettleServiceOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('serviceOrder');

        return $order instanceof ServiceOrder
            && ($this->user()?->can('settle', $order) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'document_type' => [
                'required',
                'string',
                Rule::in([
                    DocumentSeriesType::InternalSaleNote->value,
                    DocumentSeriesType::Boleta->value,
                    DocumentSeriesType::Factura->value,
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
