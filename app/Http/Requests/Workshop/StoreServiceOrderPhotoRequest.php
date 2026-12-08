<?php

declare(strict_types=1);

namespace App\Http\Requests\Workshop;

use App\Models\ServiceOrder;
use Illuminate\Foundation\Http\FormRequest;

final class StoreServiceOrderPhotoRequest extends FormRequest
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
        $maxPhotoKb = max(50, (int) config('codexal.inspection_photos.max_kb', 300));

        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'photo' => ['required', 'file', 'max:'.$maxPhotoKb],
            'caption' => ['nullable', 'string', 'max:120'],
        ];
    }
}
