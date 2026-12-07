<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final class ValidPeruvianWhatsapp implements ValidationRule
{
    public static function normalize(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '51') && strlen($digits) === 11) {
            return '+'.$digits;
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '9')) {
            return '+51'.$digits;
        }

        return '+'.$digits;
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('El número de WhatsApp debe tener formato peruano válido (+51 9XXXXXXXX).');

            return;
        }

        $normalized = self::normalize($value);

        if ($normalized === null || preg_match('/^\+519\d{8}$/', $normalized) !== 1) {
            $fail('El número de WhatsApp debe corresponder a un celular de Perú (+51 9XXXXXXXX).');
        }
    }
}
