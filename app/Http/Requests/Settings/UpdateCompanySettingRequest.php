<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Enums\CommissionAccrualMode;
use App\Enums\CurrencyCode;
use App\Enums\TaxRegime;
use App\Rules\ValidPeruvianRuc;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateCompanySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-company-settings') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'business_name' => ['required', 'string', 'max:200'],
            'trade_name' => ['required', 'string', 'max:150'],
            'ruc' => ['required', 'string', 'digits:11', new ValidPeruvianRuc],
            'tax_regime' => ['required', 'string', Rule::enum(TaxRegime::class)],
            'currency_code' => ['required', 'string', Rule::enum(CurrencyCode::class)],
            'currency_symbol' => ['nullable', 'string', 'max:10'],
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'url', 'max:255'],
            'receipt_footer' => ['nullable', 'string', 'max:1000'],
            'whatsapp_templates' => ['nullable', 'array'],
            'whatsapp_templates.order_received' => ['required_with:whatsapp_templates', 'string', 'max:500'],
            'whatsapp_templates.quote_ready' => ['required_with:whatsapp_templates', 'string', 'max:500'],
            'whatsapp_templates.order_ready' => ['required_with:whatsapp_templates', 'string', 'max:500'],
            'whatsapp_templates.payment_receipt' => ['required_with:whatsapp_templates', 'string', 'max:500'],
            'whatsapp_templates.maintenance_reminder' => ['nullable', 'string', 'max:500'],
            'commission_accrual_mode' => ['sometimes', 'string', Rule::enum(CommissionAccrualMode::class)],
            'stale_stock_alert_hours' => ['sometimes', 'integer', 'min:1', 'max:8760'],
            'default_pdf_link_ttl_minutes' => ['sometimes', 'integer', 'min:5', 'max:43200'],
        ];
    }
}
