<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property int|null $branch_id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property bool $is_active
 * @property bool $must_change_password
 * @property Carbon|null $password_changed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch|null $branch
 */
#[Fillable([
    'branch_id',
    'name',
    'email',
    'password',
    'is_active',
    'must_change_password',
    'password_changed_at',
])]
#[Hidden([
    'password',
    'remember_token',
    'two_factor_secret',
    'two_factor_recovery_codes',
])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable, TwoFactorAuthenticatable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never log password, remember_token, two_factor_secret, or recovery codes (R-TECH-03 / CA-02-04).
        return LogOptions::defaults()
            ->useLogName('users')
            ->logOnly([
                'branch_id',
                'name',
                'email',
                'is_active',
                'must_change_password',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function primaryRole(): ?UserRole
    {
        foreach (UserRole::cases() as $role) {
            if ($this->hasRole($role->value)) {
                return $role;
            }
        }

        return null;
    }

    public function isGeneralAdmin(): bool
    {
        return $this->hasRole(UserRole::GeneralAdmin->value);
    }

    public function isBranchManager(): bool
    {
        return $this->hasRole(UserRole::BranchManager->value);
    }

    public function isSeller(): bool
    {
        return $this->hasRole(UserRole::Seller->value);
    }

    public function isMechanic(): bool
    {
        return $this->hasRole(UserRole::Mechanic->value);
    }

    public function isCashier(): bool
    {
        return $this->hasRole(UserRole::Cashier->value);
    }

    public function isAccountant(): bool
    {
        return $this->hasRole(UserRole::Accountant->value);
    }

    public function isGlobalAccountant(): bool
    {
        return $this->isAccountant() && $this->branch_id === null;
    }

    public function maxDiscountPercent(): string
    {
        $role = $this->primaryRole();

        return $role instanceof UserRole ? $role->maxDiscountPercent() : '0.0000';
    }

    public function canManageCompanySettings(): bool
    {
        return $this->is_active && $this->can('company.manage');
    }
}
