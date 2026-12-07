<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CurrencyCode;
use App\Enums\TaxRegime;
use App\Models\CompanySetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanySetting>
 */
class CompanySettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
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
            'email' => 'contacto@andymotors.pe',
            'website' => null,
            'receipt_footer' => 'Gracias por confiar en nuestro taller autorizado Bajaj.',
            'whatsapp_templates' => CompanySetting::defaultWhatsappTemplates(),
        ];
    }
}
