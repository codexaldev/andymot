<?php

declare(strict_types=1);

namespace App\Support\Math;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\DivisionByZeroException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Pure arbitrary-precision decimal calculator backed by brick/math.
 *
 * Enforces strict string|int|BigDecimal operands and HALF_UP rounding
 * without native PHP floats or round() (R-FIN-01..03).
 */
final class DecimalCalculator
{
    public const int SCALE_TOTAL = 2;

    public const int SCALE_UNIT = 4;

    public const int SCALE_TAX_BASE = 6;

    public function of(string|int|BigDecimal $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '') {
                throw new InvalidArgumentException('Decimal value cannot be empty.');
            }

            return BigDecimal::of($trimmed);
        }

        return BigDecimal::of($value);
    }

    public function add(
        string|int|BigDecimal $left,
        string|int|BigDecimal $right,
        int $scale = self::SCALE_TOTAL,
    ): string {
        $validScale = $this->normalizeScale($scale);

        return $this->of($left)
            ->plus($this->of($right))
            ->toScale($validScale, RoundingMode::HalfUp)
            ->__toString();
    }

    public function subtract(
        string|int|BigDecimal $left,
        string|int|BigDecimal $right,
        int $scale = self::SCALE_TOTAL,
    ): string {
        $validScale = $this->normalizeScale($scale);

        return $this->of($left)
            ->minus($this->of($right))
            ->toScale($validScale, RoundingMode::HalfUp)
            ->__toString();
    }

    public function multiply(
        string|int|BigDecimal $left,
        string|int|BigDecimal $right,
        int $scale = self::SCALE_TOTAL,
    ): string {
        $validScale = $this->normalizeScale($scale);

        return $this->of($left)
            ->multipliedBy($this->of($right))
            ->toScale($validScale, RoundingMode::HalfUp)
            ->__toString();
    }

    public function divide(
        string|int|BigDecimal $dividend,
        string|int|BigDecimal $divisor,
        int $scale = self::SCALE_UNIT,
    ): string {
        $validScale = $this->normalizeScale($scale);

        $divisorDecimal = $this->of($divisor);

        if ($divisorDecimal->isZero()) {
            throw DivisionByZeroException::divisionByZero();
        }

        return $this->of($dividend)
            ->dividedBy($divisorDecimal, $validScale, RoundingMode::HalfUp)
            ->__toString();
    }

    public function round(
        string|int|BigDecimal $value,
        int $scale = self::SCALE_TOTAL,
    ): string {
        $validScale = $this->normalizeScale($scale);

        return $this->of($value)
            ->toScale($validScale, RoundingMode::HalfUp)
            ->__toString();
    }

    public function roundTotal(string|int|BigDecimal $value): string
    {
        return $this->round($value, self::SCALE_TOTAL);
    }

    public function roundUnit(string|int|BigDecimal $value): string
    {
        return $this->round($value, self::SCALE_UNIT);
    }

    public function roundTaxBase(string|int|BigDecimal $value): string
    {
        return $this->round($value, self::SCALE_TAX_BASE);
    }

    /**
     * @param  iterable<int|string, string|int|BigDecimal>  $values
     */
    public function sum(iterable $values, int $scale = self::SCALE_TOTAL): string
    {
        $validScale = $this->normalizeScale($scale);

        $accumulator = BigDecimal::zero();

        foreach ($values as $value) {
            $accumulator = $accumulator->plus($this->of($value));
        }

        return $accumulator->toScale($validScale, RoundingMode::HalfUp)->__toString();
    }

    public function compare(string|int|BigDecimal $left, string|int|BigDecimal $right): int
    {
        return $this->of($left)->compareTo($this->of($right));
    }

    public function isZero(string|int|BigDecimal $value): bool
    {
        return $this->of($value)->isZero();
    }

    public function isPositive(string|int|BigDecimal $value): bool
    {
        return $this->of($value)->isPositive();
    }

    public function isNegative(string|int|BigDecimal $value): bool
    {
        return $this->of($value)->isNegative();
    }

    public function isGreaterThan(string|int|BigDecimal $left, string|int|BigDecimal $right): bool
    {
        return $this->of($left)->isGreaterThan($this->of($right));
    }

    public function isGreaterThanOrEqual(string|int|BigDecimal $left, string|int|BigDecimal $right): bool
    {
        return $this->of($left)->isGreaterThanOrEqualTo($this->of($right));
    }

    public function isLessThan(string|int|BigDecimal $left, string|int|BigDecimal $right): bool
    {
        return $this->of($left)->isLessThan($this->of($right));
    }

    public function percentage(
        string|int|BigDecimal $base,
        string|int|BigDecimal $ratePercent,
        int $scale = self::SCALE_TOTAL,
    ): string {
        $validScale = $this->normalizeScale($scale);

        return $this->of($base)
            ->multipliedBy($this->of($ratePercent))
            ->dividedBy(BigDecimal::of(100), $validScale, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * Extracts taxable base and IGV from a tax-inclusive gross total while
     * guaranteeing base + tax === total with HALF_UP rounding.
     *
     * @return array{base: string, tax: string, total: string}
     */
    public function extractTaxFromGross(
        string|int|BigDecimal $gross,
        string|int|BigDecimal $taxRatePercent,
    ): array {
        $totalDecimal = $this->of($gross)->toScale(self::SCALE_TOTAL, RoundingMode::HalfUp);
        $rateDecimal = $this->of($taxRatePercent);

        if ($rateDecimal->isNegative()) {
            throw new InvalidArgumentException('Tax rate cannot be negative.');
        }

        if ($rateDecimal->isZero()) {
            return [
                'base' => $totalDecimal->__toString(),
                'tax' => $this->roundTotal(0),
                'total' => $totalDecimal->__toString(),
            ];
        }

        $divisor = BigDecimal::one()->plus($rateDecimal->dividedBy(BigDecimal::of(100), 8, RoundingMode::HalfUp));
        $baseDecimal = $totalDecimal->dividedBy($divisor, self::SCALE_TOTAL, RoundingMode::HalfUp);
        $taxDecimal = $totalDecimal->minus($baseDecimal)->toScale(self::SCALE_TOTAL, RoundingMode::HalfUp);

        return [
            'base' => $baseDecimal->__toString(),
            'tax' => $taxDecimal->__toString(),
            'total' => $totalDecimal->__toString(),
        ];
    }

    /**
     * Calculates SUNAT invoice unit_base (6 decimals, HALF_UP) from a tax-inclusive unit price.
     */
    public function unitBaseFromGross(
        string|int|BigDecimal $grossUnitPrice,
        string|int|BigDecimal $taxRatePercent,
    ): string {
        $priceDecimal = $this->of($grossUnitPrice);
        $rateDecimal = $this->of($taxRatePercent);

        if ($rateDecimal->isNegative()) {
            throw new InvalidArgumentException('Tax rate cannot be negative.');
        }

        if ($rateDecimal->isZero()) {
            return $priceDecimal->toScale(self::SCALE_TAX_BASE, RoundingMode::HalfUp)->__toString();
        }

        $divisor = BigDecimal::one()->plus($rateDecimal->dividedBy(BigDecimal::of(100), 8, RoundingMode::HalfUp));

        return $priceDecimal
            ->dividedBy($divisor, self::SCALE_TAX_BASE, RoundingMode::HalfUp)
            ->__toString();
    }

    /**
     * @return int<0, max>
     */
    private function normalizeScale(int $scale): int
    {
        if ($scale < 0) {
            throw new InvalidArgumentException('Decimal scale must be zero or positive.');
        }

        return $scale;
    }
}
