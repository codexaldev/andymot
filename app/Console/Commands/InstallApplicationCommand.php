<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\TaxRegime;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CompanySetting;
use App\Models\DocumentSeries;
use App\Models\User;
use Database\Seeders\PaymentCatalogSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxRateSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Idempotent, resumable production/staging installer for CODEXAL / Andy Motors (CA-10-05).
 */
final class InstallApplicationCommand extends Command
{
    protected $signature = 'app:install
        {--business-name= : Razón social de la empresa}
        {--trade-name= : Nombre comercial}
        {--ruc= : RUC de 11 dígitos}
        {--tax-regime=RMT : Régimen tributario (NRUS, RER, RMT, GENERAL)}
        {--currency=PEN : Moneda base (PEN, USD)}
        {--address= : Dirección fiscal}
        {--branch-code=SUC-01 : Código de la sucursal principal}
        {--branch-name=Sede Principal : Nombre de la sucursal principal}
        {--admin-name=Administrador General : Nombre del Administrador General}
        {--admin-email=admin@codexal.local : Correo del Administrador General}
        {--admin-password= : Contraseña inicial (obligatoria en producción si el usuario aún no existe)}';

    protected $description = 'Instalador inicial idempotente y reanudable de CODEXAL (empresa, sucursal principal, series, roles y Administrador General).';

    public function handle(): int
    {
        $interactive = ! (bool) $this->option('no-interaction');

        $businessName = $this->resolveOption('business-name', 'Razón social', 'ANDY MOTORS E.I.R.L.', $interactive);
        $tradeName = $this->resolveOption('trade-name', 'Nombre comercial', 'Andy Motors', $interactive);
        $ruc = $this->resolveOption('ruc', 'RUC (11 dígitos)', '20601234565', $interactive);

        $rawRegime = strtoupper($this->resolveOption('tax-regime', 'Régimen tributario (NRUS/RER/RMT/GENERAL)', 'RMT', $interactive));
        $taxRegime = TaxRegime::tryFrom($rawRegime) ?? TaxRegime::Rmt;

        $rawCurrency = strtoupper($this->resolveOption('currency', 'Moneda base (PEN/USD)', 'PEN', $interactive));
        $currency = CurrencyCode::tryFrom($rawCurrency) ?? CurrencyCode::Pen;

        $address = $this->resolveOption('address', 'Dirección fiscal', 'Av. Principal 123, Lima, Perú', $interactive);
        $branchCode = strtoupper($this->resolveOption('branch-code', 'Código de sucursal principal', 'SUC-01', $interactive));
        $branchName = $this->resolveOption('branch-name', 'Nombre de sucursal principal', 'Sede Principal', $interactive);
        $adminName = $this->resolveOption('admin-name', 'Nombre del Administrador General', 'Administrador General', $interactive);
        $adminEmail = Str::lower($this->resolveOption('admin-email', 'Correo del Administrador General', 'admin@codexal.local', $interactive));

        $adminPasswordOption = $this->option('admin-password');
        $adminPassword = is_string($adminPasswordOption) && trim($adminPasswordOption) !== ''
            ? trim($adminPasswordOption)
            : null;

        $existingAdmin = User::query()->where('email', $adminEmail)->first();

        if (! $existingAdmin instanceof User && $adminPassword === null) {
            if ($interactive) {
                $secret = $this->secret('Contraseña inicial del Administrador General (mín. 10 caracteres)');
                $adminPassword = is_string($secret) && trim($secret) !== '' ? trim($secret) : null;
            }

            if ($adminPassword === null) {
                $envPassword = config('codexal.bootstrap_admin.password');
                if (is_string($envPassword) && trim($envPassword) !== '') {
                    $adminPassword = trim($envPassword);
                } elseif (! app()->isProduction()) {
                    $adminPassword = 'Codexal#2026!';
                } else {
                    $this->error('En producción debes proporcionar --admin-password o configurar CODEXAL_BOOTSTRAP_ADMIN_PASSWORD.');

                    return self::FAILURE;
                }
            }
        }

        $summary = DB::transaction(function () use (
            $businessName,
            $tradeName,
            $ruc,
            $taxRegime,
            $currency,
            $address,
            $branchCode,
            $branchName,
            $adminName,
            $adminEmail,
            $adminPassword,
        ): array {
            // 1. Roles, permissions, tax rates, payment catalogs (idempotent)
            RolesAndPermissionsSeeder::seedRolesAndPermissions();
            (new TaxRateSeeder)->run();
            (new PaymentCatalogSeeder)->run();

            // 2. Company settings (create if missing, never overwrite existing live customization)
            $companyCreated = false;
            $company = CompanySetting::query()->first();
            if (! $company instanceof CompanySetting) {
                $company = CompanySetting::query()->create([
                    'business_name' => $businessName,
                    'trade_name' => $tradeName,
                    'ruc' => $ruc,
                    'tax_regime' => $taxRegime,
                    'currency_code' => $currency,
                    'currency_symbol' => $currency->symbol(),
                    'primary_color' => '#1D4ED8',
                    'address' => $address,
                    'receipt_footer' => 'Gracias por confiar en nuestro taller especializado en mototaxis Bajaj.',
                    'whatsapp_templates' => CompanySetting::defaultWhatsappTemplates(),
                ]);
                $companyCreated = true;
            }

            // 3. Main branch (idempotent by code or existing main branch)
            $branchCreated = false;
            $branch = Branch::query()->where('code', $branchCode)->first()
                ?? Branch::query()->where('is_main', true)->first();

            if (! $branch instanceof Branch) {
                $branch = Branch::query()->create([
                    'code' => $branchCode,
                    'name' => $branchName,
                    'address' => $address,
                    'fiscal_address' => $address,
                    'ubigeo' => '150101',
                    'sunat_establishment_code' => '0000',
                    'is_main' => true,
                    'is_active' => true,
                ]);
                $branchCreated = true;
            }

            // 4. Default document series for main branch (idempotent per branch_id + series)
            $seriesDefaults = [
                [DocumentSeriesType::ServiceOrder, 'OS01'],
                [DocumentSeriesType::InternalSaleNote, 'NV01'],
                [DocumentSeriesType::Quote, 'COT01'],
                [DocumentSeriesType::Factura, 'F001'],
                [DocumentSeriesType::Boleta, 'B001'],
                [DocumentSeriesType::CreditNoteFactura, 'FC01'],
                [DocumentSeriesType::CreditNoteBoleta, 'BC01'],
                [DocumentSeriesType::DebitNoteFactura, 'FD01'],
                [DocumentSeriesType::DebitNoteBoleta, 'BD01'],
            ];

            $seriesCreatedCount = 0;
            foreach ($seriesDefaults as [$type, $seriesCode]) {
                $existingSeries = DocumentSeries::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branch->id)
                    ->where('series', $seriesCode)
                    ->exists();

                if (! $existingSeries) {
                    DocumentSeries::query()->create([
                        'branch_id' => $branch->id,
                        'document_type' => $type,
                        'series' => $seriesCode,
                        'current_number' => 0,
                        'number_padding' => 8,
                        'is_default' => true,
                        'is_active' => true,
                    ]);
                    $seriesCreatedCount++;
                }
            }

            // 5. General Admin user (idempotent, must_change_password = true on creation)
            $adminCreated = false;
            $admin = User::query()->where('email', $adminEmail)->first();
            if (! $admin instanceof User) {
                $admin = User::query()->create([
                    'branch_id' => null,
                    'name' => $adminName,
                    'email' => $adminEmail,
                    'email_verified_at' => now(),
                    'password' => Hash::make((string) $adminPassword),
                    'is_active' => true,
                    'must_change_password' => true,
                    'password_changed_at' => null,
                ]);
                $adminCreated = true;
            }

            if (! $admin->hasRole(UserRole::GeneralAdmin->value)) {
                $admin->syncRoles([UserRole::GeneralAdmin->value]);
            }

            return [
                'company_created' => $companyCreated,
                'company_trade_name' => $company->trade_name,
                'branch_created' => $branchCreated,
                'branch_code' => $branch->code,
                'series_created' => $seriesCreatedCount,
                'admin_created' => $adminCreated,
                'admin_email' => $admin->email,
            ];
        });

        $this->info('Instalación CODEXAL completada de forma idempotente:');
        $this->line(sprintf(' - Empresa: %s (%s)', $summary['company_trade_name'], $summary['company_created'] ? 'creada' : 'existente preservada'));
        $this->line(sprintf(' - Sucursal principal: %s (%s)', $summary['branch_code'], $summary['branch_created'] ? 'creada' : 'existente preservada'));
        $this->line(sprintf(' - Series documentales nuevas creadas: %d', $summary['series_created']));
        $this->line(sprintf(' - Administrador General: %s (%s)', $summary['admin_email'], $summary['admin_created'] ? 'creado con must_change_password=true' : 'existente preservado'));

        return self::SUCCESS;
    }

    private function resolveOption(string $name, string $label, string $default, bool $interactive): string
    {
        $val = $this->option($name);
        if (is_string($val) && trim($val) !== '') {
            return trim($val);
        }

        if ($interactive) {
            $answer = $this->ask($label, $default);

            return is_string($answer) && trim($answer) !== '' ? trim($answer) : $default;
        }

        return $default;
    }
}
