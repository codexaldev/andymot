<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentSeriesType;
use Database\Factories\DocumentSeriesFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Branch-isolated document series strictly separating internal vs SUNAT series (R-BR-01 / R-TAX-03).
 *
 * @property int $id
 * @property int $branch_id
 * @property DocumentSeriesType $document_type
 * @property string $series
 * @property int $current_number
 * @property int $padding_length
 * @property bool $is_default
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 */
#[Fillable([
    'branch_id',
    'document_type',
    'series',
    'current_number',
    'padding_length',
    'is_default',
    'is_active',
])]
class DocumentSeries extends BranchScopedModel
{
    /** @use HasFactory<DocumentSeriesFactory> */
    use HasFactory, LogsActivity;

    protected $table = 'document_series';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentSeriesType::class,
            'current_number' => 'integer',
            'padding_length' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('document_series')
            ->logOnly([
                'branch_id',
                'document_type',
                'series',
                'padding_length',
                'is_default',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function formatCorrelative(int $correlative): string
    {
        $padded = str_pad((string) $correlative, max(4, $this->padding_length), '0', STR_PAD_LEFT);

        return "{$this->series}-{$padded}";
    }

    public function nextNumberPreview(): string
    {
        return $this->formatCorrelative($this->current_number + 1);
    }
}
