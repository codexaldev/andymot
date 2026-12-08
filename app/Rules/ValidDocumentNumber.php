<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\DocumentType;
use App\Support\Validation\PeruvianRucValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final readonly class ValidDocumentNumber implements ValidationRule
{
    public function __construct(
        private ?string $documentType,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('El número de documento no es válido.');

            return;
        }

        $normalized = strtoupper(trim($value));
        $type = $this->documentType !== null ? DocumentType::tryFrom($this->documentType) : null;

        if (! $type instanceof DocumentType) {
            return;
        }

        match ($type) {
            DocumentType::Dni => $this->validateDni($normalized, $fail),
            DocumentType::Ruc => $this->validateRuc($normalized, $fail),
            DocumentType::Ce => $this->validateAlphanumeric($normalized, 8, 12, 'El Carnet de Extranjería debe tener entre 8 y 12 caracteres alfanuméricos.', $fail),
            DocumentType::Passport => $this->validateAlphanumeric($normalized, 6, 15, 'El Pasaporte debe tener entre 6 y 15 caracteres alfanuméricos.', $fail),
            DocumentType::None => $fail('Selecciona un tipo de documento SUNAT válido (DNI, RUC, CE o Pasaporte).'),
        };
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    private function validateDni(string $value, Closure $fail): void
    {
        if (preg_match('/^\d{8}$/', $value) !== 1) {
            $fail('El DNI debe contener exactamente 8 dígitos numéricos.');
        }
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    private function validateRuc(string $value, Closure $fail): void
    {
        if (! PeruvianRucValidator::isValid($value)) {
            $fail('El RUC ingresado no es válido según el dígito verificador de SUNAT.');
        }
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    private function validateAlphanumeric(string $value, int $min, int $max, string $message, Closure $fail): void
    {
        $pattern = '/^[A-Z0-9-]{'.$min.','.$max.'}$/';

        if (preg_match($pattern, $value) !== 1) {
            $fail($message);
        }
    }
}
