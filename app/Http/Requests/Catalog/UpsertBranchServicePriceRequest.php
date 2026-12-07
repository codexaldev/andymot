<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalog;

use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;

final class UpsertBranchServicePriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageBranchPrice', Service::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'price' => ['required', 'numeric', 'min:0', 'regex:/^\d{1,8}(\.\d{1,4})?$/'],
        ];
    }
}
