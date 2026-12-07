<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CommissionType;
use App\Enums\DocumentType;
use App\Enums\MechanicSpecialty;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Branch-isolated workshop personnel / mechanics separated from auth users (R-BR-01 / R-RBAC-03).
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $user_id
 * @property DocumentType $document_type
 * @property string $document_number
 * @property string $full_name
 * @property string|null $phone
 * @property MechanicSpecialty $specialty
 * @property CommissionType $commission_type
 * @property string $commission_value
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read User|null $user
 */
#[Fillable([
    'branch_id',
    'user_id',
    'document_type',
    'document_number',
    'full_name',
    'phone',
    'specialty',
    'commission_type',
    'commission_value',
    'is_active',
])]
class Employee extends BranchScopedModel
{
    /** @use HasFactory<EmployeeFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'specialty' => MechanicSpecialty::class,
            'commission_type' => CommissionType::class,
            'commission_value' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('employees')
            ->logOnly([
                'branch_id',
                'user_id',
                'document_type',
                'full_name',
                'specialty',
                'commission_type',
                'commission_value',
                'is_active',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
