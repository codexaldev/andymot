<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Branch-isolated revocable temporary signed PDF link (CA-10-04).
 *
 * @property int $id
 * @property string $uuid
 * @property int $branch_id
 * @property string $target_type
 * @property int $target_id
 * @property string $format
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $revoked_at
 * @property int|null $revoked_by
 * @property int $download_count
 * @property CarbonInterface|null $last_downloaded_at
 * @property int $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Branch $branch
 * @property-read User $creator
 * @property-read User|null $revoker
 */
#[Fillable([
    'uuid',
    'branch_id',
    'target_type',
    'target_id',
    'format',
    'expires_at',
    'revoked_at',
    'revoked_by',
    'download_count',
    'last_downloaded_at',
    'created_by',
])]
class PdfShareLink extends BranchScopedModel
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'target_id' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'download_count' => 'integer',
            'last_downloaded_at' => 'datetime',
        ];
    }

    public function isAccessible(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }
}
