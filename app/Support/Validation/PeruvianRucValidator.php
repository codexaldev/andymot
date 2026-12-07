<?php

declare(strict_types=1);

namespace App\Support\Validation;

use InvalidArgumentException;

/**
 * Validates Peruvian SUNAT RUC numbers using official prefix and modulo-11 check digit rules.
 */
final class PeruvianRucValidator
{
    /** @var list<string> */
    private const array VALID_PREFIXES = ['10', '15', '17', '20'];

    /** @var list<int> */
    private const array WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

    public static function isValid(string $ruc): bool
    {
        $normalized = trim($ruc);

        if (preg_match('/^\d{11}$/', $normalized) !== 1) {
            return false;
        }

        $prefix = substr($normalized, 0, 2);

        if (! in_array($prefix, self::VALID_PREFIXES, true)) {
            return false;
        }

        $expectedCheckDigit = self::calculateCheckDigit(substr($normalized, 0, 10));
        $actualCheckDigit = (int) $normalized[10];

        return $actualCheckDigit === $expectedCheckDigit;
    }

    public static function calculateCheckDigit(string $firstTenDigits): int
    {
        if (preg_match('/^\d{10}$/', $firstTenDigits) !== 1) {
            throw new InvalidArgumentException('Exactly 10 digits are required to calculate the SUNAT RUC check digit.');
        }

        $sum = 0;

        foreach (self::WEIGHTS as $index => $weight) {
            $sum += ((int) $firstTenDigits[$index]) * $weight;
        }

        $complement = 11 - ($sum % 11);

        if ($complement === 10) {
            return 0;
        }

        if ($complement === 11) {
            return 1;
        }

        return $complement;
    }
}
