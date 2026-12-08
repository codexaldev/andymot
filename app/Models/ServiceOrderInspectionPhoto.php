<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ServiceOrderInspectionPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Private-disk re-encoded inspection photo inheriting parent service order branch_id (R-TECH-02 / CA-06-02).
 *
 * @property int $id
 * @property int $branch_id
 * @property int $service_order_id
 * @property int $inspection_id
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property int $size_bytes
 * @property int $width
 * @property int $height
 * @property string|null $caption
 * @property int $sort_order
 * @property int $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read ServiceOrder $serviceOrder
 * @property-read ServiceOrderInspection $inspection
 * @property-read User $uploader
 */
#[Fillable([
    'branch_id',
    'service_order_id',
    'inspection_id',
    'disk',
    'path',
    'mime_type',
    'size_bytes',
    'width',
    'height',
    'caption',
    'sort_order',
    'uploaded_by',
])]
class ServiceOrderInspectionPhoto extends BranchScopedModel
{
    /** @use HasFactory<ServiceOrderInspectionPhotoFactory> */
    use HasFactory;

    /**
     * Resolve route bindings without BranchScope so controller policy returns 403 Forbidden on cross-branch access (CA-06-02).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return static::query()
            ->withoutBranchScope()
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    protected static function booted(): void
    {
        static::creating(static function (self $photo): void {
            $parent = ServiceOrder::query()
                ->withoutBranchScope()
                ->select(['id', 'branch_id'])
                ->find($photo->service_order_id);

            if ($parent instanceof ServiceOrder) {
                if (! is_numeric($photo->getAttribute('branch_id'))) {
                    $photo->branch_id = $parent->branch_id;
                }

                $photo->assertSameBranch($parent->branch_id);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'sort_order' => 'integer',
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
     * @return BelongsTo<ServiceOrderInspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(ServiceOrderInspection::class, 'inspection_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
