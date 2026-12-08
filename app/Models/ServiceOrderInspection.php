<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InspectionItemStatus;
use Database\Factories\ServiceOrderInspectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Bajaj 3-wheel reception inspection checklist inheriting parent service order branch_id (R-BR-01).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $service_order_id
 * @property InspectionItemStatus $spare_tire
 * @property InspectionItemStatus $jack_and_wrench
 * @property InspectionItemStatus $canopy_roof
 * @property InspectionItemStatus $windshield
 * @property InspectionItemStatus $wiper
 * @property InspectionItemStatus $doors_curtains
 * @property InspectionItemStatus $mirrors
 * @property InspectionItemStatus $radio_speakers
 * @property InspectionItemStatus $battery
 * @property InspectionItemStatus $gas_tank_valve
 * @property InspectionItemStatus $ownership_card_soat
 * @property list<string>|null $exterior_condition_tags
 * @property string|null $exterior_notes
 * @property string|null $valuables_notes
 * @property int $inspected_by
 * @property Carbon $inspected_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read ServiceOrder $serviceOrder
 * @property-read User $inspector
 * @property-read Collection<int, ServiceOrderInspectionPhoto> $photos
 */
#[Fillable([
    'branch_id',
    'service_order_id',
    'spare_tire',
    'jack_and_wrench',
    'canopy_roof',
    'windshield',
    'wiper',
    'doors_curtains',
    'mirrors',
    'radio_speakers',
    'battery',
    'gas_tank_valve',
    'ownership_card_soat',
    'exterior_condition_tags',
    'exterior_notes',
    'valuables_notes',
    'inspected_by',
    'inspected_at',
])]
class ServiceOrderInspection extends BranchScopedModel
{
    /** @use HasFactory<ServiceOrderInspectionFactory> */
    use HasFactory;

    /** @var list<string> */
    public const array CHECKLIST_FIELDS = [
        'spare_tire',
        'jack_and_wrench',
        'canopy_roof',
        'windshield',
        'wiper',
        'doors_curtains',
        'mirrors',
        'radio_speakers',
        'battery',
        'gas_tank_valve',
        'ownership_card_soat',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $inspection): void {
            $parent = ServiceOrder::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($inspection->service_order_id);

            if ($parent instanceof ServiceOrder) {
                if (! is_numeric($inspection->getAttribute('branch_id'))) {
                    $inspection->branch_id = $parent->branch_id;
                }

                $inspection->assertSameBranch($parent->branch_id);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'spare_tire' => InspectionItemStatus::class,
            'jack_and_wrench' => InspectionItemStatus::class,
            'canopy_roof' => InspectionItemStatus::class,
            'windshield' => InspectionItemStatus::class,
            'wiper' => InspectionItemStatus::class,
            'doors_curtains' => InspectionItemStatus::class,
            'mirrors' => InspectionItemStatus::class,
            'radio_speakers' => InspectionItemStatus::class,
            'battery' => InspectionItemStatus::class,
            'gas_tank_valve' => InspectionItemStatus::class,
            'ownership_card_soat' => InspectionItemStatus::class,
            'exterior_condition_tags' => 'array',
            'inspected_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function checklistValues(): array
    {
        return [
            'spare_tire' => $this->spare_tire->value,
            'jack_and_wrench' => $this->jack_and_wrench->value,
            'canopy_roof' => $this->canopy_roof->value,
            'windshield' => $this->windshield->value,
            'wiper' => $this->wiper->value,
            'doors_curtains' => $this->doors_curtains->value,
            'mirrors' => $this->mirrors->value,
            'radio_speakers' => $this->radio_speakers->value,
            'battery' => $this->battery->value,
            'gas_tank_valve' => $this->gas_tank_valve->value,
            'ownership_card_soat' => $this->ownership_card_soat->value,
        ];
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    /**
     * @return HasMany<ServiceOrderInspectionPhoto, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(ServiceOrderInspectionPhoto::class, 'inspection_id')->orderBy('sort_order')->orderBy('id');
    }
}
