<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CurrencyCode;
use Carbon\CarbonInterface;
use Database\Factories\BankFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Shared bank accounts catalog for Peruvian transfers and reconciliation (R-BR-01).
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $short_name
 * @property string|null $account_number
 * @property string|null $cci
 * @property string|null $account_holder
 * @property CurrencyCode $currency_code
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'code',
    'name',
    'short_name',
    'account_number',
    'cci',
    'account_holder',
    'currency_code',
    'is_active',
])]
class Bank extends Model
{
    /** @use HasFactory<BankFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'currency_code' => CurrencyCode::class,
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payment_catalogs')
            ->logOnly([
                'code',
                'name',
                'short_name',
                'account_number',
                'cci',
                'currency_code',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
