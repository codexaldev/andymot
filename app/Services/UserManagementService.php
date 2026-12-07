<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class UserManagementService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private UserSessionService $userSessionService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, User>
     */
    public function listForActor(User $actor, array $filters = []): Collection
    {
        $query = User::query()
            ->with(['branch', 'roles'])
            ->orderBy('name');

        if ($actor->isBranchManager()) {
            $query->where('branch_id', $actor->branch_id)
                ->whereDoesntHave('roles', static function ($roleQuery): void {
                    $roleQuery->where('name', UserRole::GeneralAdmin->value);
                });
        } else {
            $branchId = $filters['branch_id'] ?? null;
            if ($branchId === 'global') {
                $query->whereNull('branch_id');
            } elseif (is_numeric($branchId)) {
                $query->where('branch_id', (int) $branchId);
            }
        }

        $roleFilter = $filters['role'] ?? null;
        if (is_string($roleFilter) && in_array($roleFilter, UserRole::values(), true)) {
            $query->whereHas('roles', static function ($roleQuery) use ($roleFilter): void {
                $roleQuery->where('name', $roleFilter);
            });
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): User
    {
        $role = UserRole::from((string) $data['role']);
        $branchId = isset($data['branch_id']) && is_numeric($data['branch_id']) ? (int) $data['branch_id'] : null;

        $this->assertAntiEscalationForRoleAndBranch($actor, $role, $branchId);
        $resolvedBranchId = $this->validateBranchForRole($role, $branchId);

        return DB::transaction(function () use ($actor, $data, $role, $resolvedBranchId): User {
            $user = User::query()->create([
                'branch_id' => $resolvedBranchId,
                'name' => trim((string) $data['name']),
                'email' => Str::lower(trim((string) $data['email'])),
                'password' => Hash::make((string) $data['password']),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'must_change_password' => (bool) ($data['must_change_password'] ?? true),
                'password_changed_at' => null,
            ]);

            $user->syncRoles([$role->value]);

            $this->auditLogger->log(
                logName: 'rbac',
                event: 'role_assigned',
                description: "Rol {$role->value} asignado al usuario {$user->email}.",
                subject: $user,
                causer: $actor,
                properties: [
                    'new_role' => $role->value,
                    'branch_id' => $resolvedBranchId,
                    'target_email' => $user->email,
                ],
                branchId: $resolvedBranchId,
            );

            return $user->load(['branch', 'roles']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $target, array $data): User
    {
        $newRole = UserRole::from((string) $data['role']);
        $branchId = isset($data['branch_id']) && is_numeric($data['branch_id']) ? (int) $data['branch_id'] : null;
        $newIsActive = (bool) ($data['is_active'] ?? $target->is_active);

        $this->assertAntiEscalationOnTarget($actor, $target, $newRole, $branchId);
        $resolvedBranchId = $this->validateBranchForRole($newRole, $branchId);

        if ($actor->id === $target->id && ! $newIsActive) {
            throw ValidationException::withMessages([
                'is_active' => 'No puedes desactivar tu propia cuenta.',
            ]);
        }

        return DB::transaction(function () use ($actor, $target, $data, $newRole, $resolvedBranchId, $newIsActive): User {
            $previousRole = $target->primaryRole();
            $wasGeneralAdmin = $previousRole === UserRole::GeneralAdmin;
            $wasActive = $target->is_active;

            if ($wasGeneralAdmin && ($newRole !== UserRole::GeneralAdmin || ! $newIsActive)) {
                $this->assertNotLastActiveGeneralAdmin($target);
            }

            $attributes = [
                'branch_id' => $resolvedBranchId,
                'name' => trim((string) $data['name']),
                'email' => Str::lower(trim((string) $data['email'])),
                'is_active' => $newIsActive,
            ];

            if (isset($data['password']) && is_string($data['password']) && $data['password'] !== '') {
                $attributes['password'] = Hash::make($data['password']);
                $attributes['must_change_password'] = (bool) ($data['must_change_password'] ?? true);
                $attributes['password_changed_at'] = null;
            } elseif (array_key_exists('must_change_password', $data)) {
                $attributes['must_change_password'] = (bool) $data['must_change_password'];
            }

            $target->fill($attributes);
            $target->save();

            if ($previousRole !== $newRole) {
                $target->syncRoles([$newRole->value]);

                $this->auditLogger->log(
                    logName: 'rbac',
                    event: 'role_changed',
                    description: "Rol actualizado para {$target->email}.",
                    subject: $target,
                    causer: $actor,
                    properties: [
                        'old_role' => $previousRole?->value,
                        'new_role' => $newRole->value,
                        'target_email' => $target->email,
                    ],
                    branchId: $resolvedBranchId,
                );
            }

            if ($wasActive && ! $newIsActive) {
                $this->userSessionService->revokeAllForUser($target);
            }

            return $target->refresh()->load(['branch', 'roles']);
        });
    }

    public function toggleStatus(User $actor, User $target): User
    {
        if ($actor->id === $target->id) {
            throw ValidationException::withMessages([
                'is_active' => 'No puedes desactivar tu propia cuenta.',
            ]);
        }

        return DB::transaction(function () use ($actor, $target): User {
            $newStatus = ! $target->is_active;

            if (! $newStatus && $target->isGeneralAdmin()) {
                $this->assertNotLastActiveGeneralAdmin($target);
            }

            $target->is_active = $newStatus;
            $target->save();

            if (! $newStatus) {
                $this->userSessionService->revokeAllForUser($target);
            }

            $this->auditLogger->log(
                logName: 'users',
                event: $newStatus ? 'user_activated' : 'user_deactivated',
                description: $newStatus
                    ? "Usuario {$target->email} reactivado."
                    : "Usuario {$target->email} desactivado y sesiones revocadas.",
                subject: $target,
                causer: $actor,
                properties: [
                    'target_email' => $target->email,
                    'is_active' => $newStatus,
                ],
                branchId: $target->branch_id,
            );

            return $target->refresh()->load(['branch', 'roles']);
        });
    }

    private function assertAntiEscalationForRoleAndBranch(User $actor, UserRole $role, ?int $branchId): void
    {
        if ($actor->isGeneralAdmin()) {
            return;
        }

        if (! $actor->isBranchManager()) {
            abort(403, 'No tienes permisos para administrar usuarios.');
        }

        if (! in_array($role->value, UserRole::assignableByBranchManager(), true)) {
            abort(403, 'Un jefe de sucursal solo puede asignar los roles de Operador o Contador.');
        }

        if ($actor->branch_id === null || $branchId !== $actor->branch_id) {
            abort(403, 'Un jefe de sucursal solo puede gestionar usuarios dentro de su propia sucursal.');
        }
    }

    private function assertAntiEscalationOnTarget(User $actor, User $target, UserRole $newRole, ?int $branchId): void
    {
        if ($actor->isGeneralAdmin()) {
            return;
        }

        if (! $actor->isBranchManager()) {
            abort(403, 'No tienes permisos para administrar usuarios.');
        }

        if ($actor->id === $target->id) {
            abort(403, 'No puedes modificar tu propio rol o cuenta desde la gestión de usuarios.');
        }

        if ($target->isGeneralAdmin() || $target->isBranchManager()) {
            abort(403, 'No puedes modificar cuentas de Administrador General o Jefe de Sucursal.');
        }

        if ($actor->branch_id === null || $target->branch_id !== $actor->branch_id) {
            abort(403, 'Solo puedes modificar usuarios pertenecientes a tu propia sucursal.');
        }

        $this->assertAntiEscalationForRoleAndBranch($actor, $newRole, $branchId);
    }

    private function validateBranchForRole(UserRole $role, ?int $branchId): ?int
    {
        if ($role->forbidsBranch()) {
            if ($branchId !== null) {
                throw ValidationException::withMessages([
                    'branch_id' => 'El Administrador General opera de forma global y no debe asignarse a una sucursal fija.',
                ]);
            }

            return null;
        }

        if ($role->requiresBranch() && $branchId === null) {
            throw ValidationException::withMessages([
                'branch_id' => 'Este rol requiere estar asignado a una sucursal activa.',
            ]);
        }

        if ($branchId !== null) {
            $branchActive = Branch::query()
                ->whereKey($branchId)
                ->where('is_active', true)
                ->exists();

            if (! $branchActive) {
                throw ValidationException::withMessages([
                    'branch_id' => 'La sucursal seleccionada no existe o se encuentra inactiva.',
                ]);
            }
        }

        return $branchId;
    }

    /**
     * Protects the last active general_admin against deactivation or role downgrade using lockForUpdate() (R-RBAC-02).
     */
    private function assertNotLastActiveGeneralAdmin(User $target): void
    {
        $activeAdminIds = User::query()
            ->where('is_active', true)
            ->whereHas('roles', static function ($query): void {
                $query->where('name', UserRole::GeneralAdmin->value);
            })
            ->lockForUpdate()
            ->pluck('id');

        if ($activeAdminIds->count() <= 1 && $activeAdminIds->contains($target->id)) {
            throw ValidationException::withMessages([
                'role' => 'No se puede desactivar ni cambiar el rol del último Administrador General activo.',
            ]);
        }
    }
}
