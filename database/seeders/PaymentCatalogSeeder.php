<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CurrencyCode;
use App\Enums\YapeAccountProvider;
use App\Models\Bank;
use App\Models\CompanySetting;
use App\Models\PaymentTerm;
use App\Models\YapeAccount;
use Illuminate\Database\Seeder;

/**
 * Idempotent seeder for shared Peruvian payment catalogs (banks, Yape/Plin accounts, and payment terms).
 */
final class PaymentCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $companyName = (string) (CompanySetting::query()->value('business_name') ?? 'Empresa Operadora S.A.C.');

        $banks = [
            'BCP-PEN' => [
                'name' => 'Banco de Crédito del Perú (BCP)',
                'short_name' => 'BCP',
                'account_number' => '191-2045891-0-45',
                'cci' => '00219100204589104556',
                'account_holder' => $companyName,
                'currency_code' => CurrencyCode::Pen,
            ],
            'IBK-PEN' => [
                'name' => 'Interbank Perú',
                'short_name' => 'Interbank',
                'account_number' => '200-3004125891',
                'cci' => '00320000300412589134',
                'account_holder' => $companyName,
                'currency_code' => CurrencyCode::Pen,
            ],
            'BBVA-PEN' => [
                'name' => 'BBVA Perú',
                'short_name' => 'BBVA',
                'account_number' => '0011-0192-0100045218',
                'cci' => '01119200010004521821',
                'account_holder' => $companyName,
                'currency_code' => CurrencyCode::Pen,
            ],
        ];

        foreach ($banks as $code => $data) {
            Bank::query()->firstOrCreate(
                ['code' => $code],
                [
                    ...$data,
                    'is_active' => true,
                ],
            );
        }

        $wallets = [
            [
                'provider' => YapeAccountProvider::Yape,
                'phone_number' => '987654321',
                'alias' => 'Yape Caja Principal',
                'holder_name' => $companyName,
            ],
            [
                'provider' => YapeAccountProvider::Plin,
                'phone_number' => '987654322',
                'alias' => 'Plin Caja Principal',
                'holder_name' => $companyName,
            ],
        ];

        foreach ($wallets as $wallet) {
            YapeAccount::query()->firstOrCreate(
                [
                    'provider' => $wallet['provider'],
                    'phone_number' => $wallet['phone_number'],
                ],
                [
                    'alias' => $wallet['alias'],
                    'holder_name' => $wallet['holder_name'],
                    'is_active' => true,
                ],
            );
        }

        $terms = [
            'CONTADO' => ['name' => 'Contado', 'days' => 0, 'is_default' => true],
            'CREDITO-7' => ['name' => 'Crédito 7 días', 'days' => 7, 'is_default' => false],
            'CREDITO-15' => ['name' => 'Crédito 15 días', 'days' => 15, 'is_default' => false],
            'CREDITO-30' => ['name' => 'Crédito 30 días', 'days' => 30, 'is_default' => false],
        ];

        foreach ($terms as $code => $term) {
            PaymentTerm::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $term['name'],
                    'days' => $term['days'],
                    'is_default' => $term['is_default'],
                    'is_active' => true,
                ],
            );
        }
    }
}
