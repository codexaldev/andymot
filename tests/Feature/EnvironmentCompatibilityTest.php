<?php

declare(strict_types=1);

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\TaxRate;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('application environment uses Peruvian Spanish locale and America/Lima timezone', function (): void {
    expect(config('app.locale'))->toBe('es')
        ->and(config('app.fallback_locale'))->toBe('es')
        ->and(config('app.timezone'))->toBe('America/Lima')
        ->and(config('app.faker_locale'))->toBe('es_PE')
        ->and(config('database.connections.mariadb.driver'))->toBe('mariadb');
});

test('database connection runs a compatible MySQL 8.4+ or MariaDB 10.11+ engine', function (): void {
    $driver = DB::connection()->getDriverName();
    $versionString = (string) DB::connection()->getPdo()->query('SELECT VERSION()')->fetchColumn();

    expect($driver)->toBeIn(['mysql', 'mariadb']);

    if (str_contains(strtolower($versionString), 'mariadb')) {
        preg_match('/(\d+\.\d+)/', $versionString, $matches);
        expect(version_compare($matches[1] ?? '0.0', '10.11', '>='))->toBeTrue();
    } else {
        preg_match('/(\d+\.\d+)/', $versionString, $matches);
        expect(version_compare($matches[1] ?? '0.0', '8.4', '>='))->toBeTrue();
    }
});

test('database CHECK constraints enforce valid tax regime, currency, and tax rate range', function (): void {
    $insertInvalidRegime = static function (): void {
        DB::table('company_settings')->insert([
            'business_name' => 'Test',
            'trade_name' => 'Test',
            'ruc' => '20601234565',
            'tax_regime' => 'INVALID',
            'currency_code' => 'PEN',
            'currency_symbol' => 'S/',
            'primary_color' => '#1D4ED8',
            'address' => 'Lima',
        ]);
    };

    $insertInvalidRate = static function (): void {
        DB::table('tax_rates')->insert([
            'code' => 'BAD_RATE',
            'name' => 'Bad Rate',
            'rate' => '150.0000',
            'is_default' => false,
            'is_active' => true,
        ]);
    };

    expect($insertInvalidRegime)->toThrow(QueryException::class)
        ->and($insertInvalidRate)->toThrow(QueryException::class);
});

test('database seeders are idempotent and seed Andy Motors defaults, IGV 18%, main branch, and general admin', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $admin = User::query()->role(UserRole::GeneralAdmin->value)->first();

    expect(CompanySetting::query()->count())->toBe(1)
        ->and(CompanySetting::query()->first()?->trade_name)->toBe('Andy Motors')
        ->and(TaxRate::query()->where('code', 'IGV')->first()?->rate)->toBe('18.0000')
        ->and(Branch::query()->where('is_main', true)->count())->toBe(1)
        ->and($admin)->not->toBeNull()
        ->and($admin?->must_change_password)->toBeTrue();
});
