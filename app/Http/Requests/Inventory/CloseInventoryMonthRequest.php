<?php

declare(strict_types=1);

namespace App\Http\Requests\Inventory;

use App\Models\BranchStock;
use Illuminate\Foundation\Http\FormRequest;

final class CloseInventoryMonthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('closePeriod', BranchStock::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxYear = (int) date('Y') + 1;

        return [
            'year' => ['required', 'integer', 'min:2020', 'max:'.$maxYear],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }
}
