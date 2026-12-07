<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CurrencyCode;
use App\Enums\TaxRegime;
use Database\Factories\CompanySettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $business_name
 * @property string $trade_name
 * @property string $ruc
 * @property TaxRegime $tax_regime
 * @property CurrencyCode $currency_code
 * @property string $currency_symbol
 * @property string|null $logo_path
 * @property string $primary_color
 * @property string $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property string|null $receipt_footer
 * @property array<string, string>|null $whatsapp_templates
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'business_name',
    'trade_name',
    'ruc',
    'tax_regime',
    'currency_code',
    'currency_symbol',
    'logo_path',
    'primary_color',
    'address',
    'phone',
    'email',
    'website',
    'receipt_footer',
    'whatsapp_templates',
])]
class CompanySetting extends Model
{
    /** @use HasFactory<CompanySettingFactory> */
    use HasFactory, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('company')
            ->logOnly([
                'business_name',
                'trade_name',
                'ruc',
                'tax_regime',
                'currency_code',
                'currency_symbol',
                'primary_color',
                'address',
                'phone',
                'email',
                'website',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tax_regime' => TaxRegime::class,
            'currency_code' => CurrencyCode::class,
            'whatsapp_templates' => 'array',
        ];
    }

    /**
     * Default Spanish (Peru) WhatsApp message templates using English keys.
     *
     * @return array<string, string>
     */
    public static function defaultWhatsappTemplates(): array
    {
        return [
            'order_received' => 'Hola {cliente}, recibimos tu unidad {placa} en {empresa}. Orden N° {orden}. Te avisaremos apenas culminemos el diagnóstico.',
            'quote_ready' => 'Hola {cliente}, tu presupuesto para la orden N° {orden} ({placa}) está listo por un total referencial de {total}. Por favor confírmanos tu aprobación.',
            'order_ready' => 'Hola {cliente}, tu mototaxi {placa} (Orden N° {orden}) está lista para entrega en {empresa}. Total a cancelar: {total}.',
            'payment_receipt' => 'Hola {cliente}, registramos tu pago de {total} correspondiente a la orden N° {orden} en {empresa}. ¡Gracias por tu preferencia!',
        ];
    }
}
