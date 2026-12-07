<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CurrencyCode;
use App\Enums\TaxRegime;
use App\Models\CompanySetting;
use Illuminate\Database\Seeder;

final class CompanySettingSeeder extends Seeder
{
    public function run(): void
    {
        if (CompanySetting::query()->exists()) {
            return;
        }

        CompanySetting::query()->create([
            'business_name' => 'ANDY MOTORS E.I.R.L.',
            'trade_name' => 'Andy Motors',
            'ruc' => '20601234565',
            'tax_regime' => TaxRegime::Rmt,
            'currency_code' => CurrencyCode::Pen,
            'currency_symbol' => CurrencyCode::Pen->symbol(),
            'logo_path' => null,
            'primary_color' => '#1D4ED8',
            'address' => 'Av. Principal 123, Lima, Perú',
            'phone' => '+51 999 000 111',
            'email' => 'administracion@andymotors.pe',
            'website' => null,
            'receipt_footer' => 'Gracias por confiar en nuestro taller especializado en mototaxis Bajaj. Conserve este documento para garantía.',
            'whatsapp_templates' => CompanySetting::defaultWhatsappTemplates(),
        ]);
    }
}
