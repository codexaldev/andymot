<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateCompanyLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-company-settings') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxKb = (int) config('codexal.branding.logo_max_kb', 2048);

        return [
            'logo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.$maxKb],
        ];
    }
}
