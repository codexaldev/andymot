<?php

declare(strict_types=1);

use App\Support\Validation\PeruvianRucValidator;

test('accepts valid SUNAT RUC numbers across all authorized prefixes', function (string $ruc): void {
    expect(PeruvianRucValidator::isValid($ruc))->toBeTrue();
})->with([
    'SUNAT official RUC (prefix 20)' => '20131312955',
    'Seeded business RUC (prefix 20)' => '20601234565',
    'Natural person RUC (prefix 10)' => '10'.'12345678'.PeruvianRucValidator::calculateCheckDigit('1012345678'),
    'Foreign/other entity RUC (prefix 15)' => '15'.'12345678'.PeruvianRucValidator::calculateCheckDigit('1512345678'),
    'Legacy RUC (prefix 17)' => '17'.'12345678'.PeruvianRucValidator::calculateCheckDigit('1712345678'),
]);

test('handles modulo-11 complement 10 (-> 0) and 11 (-> 1) edge cases', function (): void {
    // 2000000006 -> 2*5 + 6*2 = 22 -> 22 % 11 = 0 -> complement 11 -> check digit 1
    expect(PeruvianRucValidator::calculateCheckDigit('2000000006'))->toBe(1)
        ->and(PeruvianRucValidator::isValid('20000000061'))->toBeTrue();

    // 2000000001 -> 2*5 + 1*2 = 12 -> 12 % 11 = 1 -> complement 10 -> check digit 0
    expect(PeruvianRucValidator::calculateCheckDigit('2000000001'))->toBe(0)
        ->and(PeruvianRucValidator::isValid('20000000010'))->toBeTrue();
});

test('rejects invalid SUNAT RUC numbers', function (string $ruc): void {
    expect(PeruvianRucValidator::isValid($ruc))->toBeFalse();
})->with([
    'invalid check digit' => '20131312954',
    'too short' => '2013131295',
    'too long' => '201313129550',
    'invalid prefix 30' => '30131312955',
    'invalid prefix 00' => '00131312955',
    'non-numeric characters' => '2013131295A',
    'empty string' => '',
]);
