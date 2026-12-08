<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\YapeAccountProvider;
use Carbon\CarbonInterface;
use Database\Factories\YapeAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Shared Yape / Plin digital wallet accounts catalog (R-BR-01).
 *
 * @property int $id
 * @property YapeAccountProvider $provider
 * @property string $alias
 * @property string $phone_number
 * @property string $holder_name
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'provider',
    'alias',
    'phone_number',
    'holder_name',
    'is_active',
])]
class YapeAccount extends Model
{
    /** @use HasFactory<YapeAccountFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => YapeAccountProvider::class,
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payment_catalogs')
            ->logOnly([
                'provider',
                'alias',
                'phone_number',
                'holder_name',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
