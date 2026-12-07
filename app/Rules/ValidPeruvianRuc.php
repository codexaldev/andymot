<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\Validation\PeruvianRucValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final class ValidPeruvianRuc implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! PeruvianRucValidator::isValid($value)) {
            $fail('validation.custom.ruc.sunat_checksum')->translate();
        }
    }
}
