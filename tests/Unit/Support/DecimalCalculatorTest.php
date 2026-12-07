<?php

declare(strict_types=1);

use App\Support\Math\DecimalCalculator;
use Brick\Math\Exception\DivisionByZeroException;

beforeEach(function (): void {
    $this->calculator = new DecimalCalculator;
});

test('performs exact decimal addition without binary float drift', function (): void {
    expect($this->calculator->add('0.1', '0.2'))->toBe('0.30')
        ->and($this->calculator->add('10.125', '0.005', 2))->toBe('10.13')
        ->and($this->calculator->add('100.1234', '0.0005', 4))->toBe('100.1239');
});

test('performs subtraction, multiplication, and division with HALF_UP rounding', function (): void {
    expect($this->calculator->subtract('10.00', '0.335', 2))->toBe('9.67')
        ->and($this->calculator->multiply('19.99', '3', 2))->toBe('59.97')
        ->and($this->calculator->multiply('1.005', '1', 2))->toBe('1.01')
        ->and($this->calculator->divide('10', '3', 4))->toBe('3.3333')
        ->and($this->calculator->divide('2', '3', 4))->toBe('0.6667')
        ->and($this->calculator->divide('1', '200', 2))->toBe('0.01');
});

test('rounds ties strictly HALF_UP instead of banker HALF_EVEN across scales 2, 4, and 6', function (): void {
    // Even and odd ties must both round away from zero (HALF_UP)
    expect($this->calculator->roundTotal('0.005'))->toBe('0.01')
        ->and($this->calculator->roundTotal('0.015'))->toBe('0.02')
        ->and($this->calculator->roundTotal('0.025'))->toBe('0.03')
        ->and($this->calculator->roundTotal('-0.005'))->toBe('-0.01')
        ->and($this->calculator->roundUnit('1.23445'))->toBe('1.2345')
        ->and($this->calculator->roundUnit('1.23455'))->toBe('1.2346')
        ->and($this->calculator->roundTaxBase('8.4745765'))->toBe('8.474577');
});

test('throws DivisionByZeroException when dividing by zero', function (): void {
    expect(fn (): string => $this->calculator->divide('100.00', '0'))
        ->toThrow(DivisionByZeroException::class);
});

test('rejects native float operands via strict types', function (): void {
    $invokeWithFloat = function (): void {
        /** @phpstan-ignore argument.type */
        $this->calculator->add(0.1, 0.2);
    };

    expect($invokeWithFloat)->toThrow(TypeError::class);
});

test('sums iterables, compares values, and calculates percentages accurately', function (): void {
    expect($this->calculator->sum(['10.10', '20.20', '30.305'], 2))->toBe('60.61')
        ->and($this->calculator->compare('10.00', '10'))->toBe(0)
        ->and($this->calculator->isZero('0.0000'))->toBeTrue()
        ->and($this->calculator->isPositive('0.0001'))->toBeTrue()
        ->and($this->calculator->isNegative('-0.0001'))->toBeTrue()
        ->and($this->calculator->isGreaterThan('10.01', '10.00'))->toBeTrue()
        ->and($this->calculator->isGreaterThanOrEqual('10.00', '10'))->toBeTrue()
        ->and($this->calculator->isLessThan('9.99', '10.00'))->toBeTrue()
        ->and($this->calculator->percentage('100.00', '18.0000'))->toBe('18.00');
});

test('extracts SUNAT IGV from gross total preserving base + tax === total and 6-decimal unit_base', function (): void {
    $exact = $this->calculator->extractTaxFromGross('118.00', '18.0000');
    expect($exact)->toBe([
        'base' => '100.00',
        'tax' => '18.00',
        'total' => '118.00',
    ]);

    $irregular = $this->calculator->extractTaxFromGross('10.00', '18.0000');
    expect($irregular['base'])->toBe('8.47')
        ->and($irregular['tax'])->toBe('1.53')
        ->and($this->calculator->add($irregular['base'], $irregular['tax']))->toBe($irregular['total']);

    $zeroTax = $this->calculator->extractTaxFromGross('55.50', '0.0000');
    expect($zeroTax)->toBe([
        'base' => '55.50',
        'tax' => '0.00',
        'total' => '55.50',
    ]);

    expect($this->calculator->unitBaseFromGross('118.0000', '18.0000'))->toBe('100.000000')
        ->and($this->calculator->unitBaseFromGross('10.0000', '18.0000'))->toBe('8.474576');
});
