<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CommissionType;
use App\Enums\DocumentType;
use App\Enums\MechanicSpecialty;
use App\Models\Employee;
use App\Models\User;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class EmployeeService
{
    public function __construct(
        private BranchContext $branchContext,
        private DecimalCalculator $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Employee>
     */
    public function list(array $filters = []): Collection
    {
        $query = Employee::query()
            ->with(['branch', 'user'])
            ->orderByDesc('is_active')
            ->orderBy('full_name');

        $specialty = $filters['specialty'] ?? null;
        if (is_string($specialty) && in_array($specialty, MechanicSpecialty::values(), true)) {
            $query->where('specialty', $specialty);
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('full_name', 'like', $term)
                    ->orWhere('document_number', 'like', $term)
                    ->orWhere('phone', 'like', $term);
            });
        }

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Employee
    {
        $branchId = $this->branchContext->requireBranchId();
        $userId = $this->validateLinkedUser($data['user_id'] ?? null, $branchId);
        $commissionType = CommissionType::from((string) $data['commission_type']);
        $commissionValue = $this->resolveCommissionValue($commissionType, $data['commission_value'] ?? '0');

        return DB::transaction(function () use ($branchId, $userId, $data, $commissionType, $commissionValue): Employee {
            return Employee::query()->create([
                'branch_id' => $branchId,
                'user_id' => $userId,
                'document_type' => DocumentType::from((string) $data['document_type']),
                'document_number' => strtoupper(trim((string) $data['document_number'])),
                'full_name' => trim((string) $data['full_name']),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'specialty' => MechanicSpecialty::from((string) $data['specialty']),
                'commission_type' => $commissionType,
                'commission_value' => $commissionValue,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->load(['branch', 'user']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Employee $employee, array $data): Employee
    {
        $branchId = $this->branchContext->isGlobal()
            ? $employee->branch_id
            : $this->branchContext->requireBranchId();

        if ($employee->branch_id !== $branchId) {
            abort(403, 'No puedes modificar personal perteneciente a otra sucursal.');
        }

        $userId = $this->validateLinkedUser($data['user_id'] ?? null, $branchId, $employee->id);
        $commissionType = CommissionType::from((string) $data['commission_type']);
        $commissionValue = $this->resolveCommissionValue($commissionType, $data['commission_value'] ?? '0');

        return DB::transaction(function () use ($employee, $userId, $data, $commissionType, $commissionValue): Employee {
            $employee->fill([
                'user_id' => $userId,
                'document_type' => DocumentType::from((string) $data['document_type']),
                'document_number' => strtoupper(trim((string) $data['document_number'])),
                'full_name' => trim((string) $data['full_name']),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'specialty' => MechanicSpecialty::from((string) $data['specialty']),
                'commission_type' => $commissionType,
                'commission_value' => $commissionValue,
                'is_active' => (bool) ($data['is_active'] ?? $employee->is_active),
            ]);

            $employee->save();

            return $employee->refresh()->load(['branch', 'user']);
        });
    }

    /**
     * Users eligible to be optionally linked to an employee in the active branch.
     *
     * @return Collection<int, User>
     */
    public function availableUsersForBranch(int $branchId, ?int $currentEmployeeId = null): Collection
    {
        $takenUserIds = Employee::query()
            ->withoutBranchScope()
            ->whereNotNull('user_id')
            ->when($currentEmployeeId !== null, static fn ($q) => $q->whereKeyNot($currentEmployeeId))
            ->pluck('user_id');

        return User::query()
            ->where('is_active', true)
            ->where(static function ($query) use ($branchId): void {
                $query->where('branch_id', $branchId)
                    ->orWhereNull('branch_id');
            })
            ->whereNotIn('id', $takenUserIds)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'branch_id']);
    }

    private function validateLinkedUser(mixed $rawUserId, int $branchId, ?int $ignoreEmployeeId = null): ?int
    {
        if ($rawUserId === null || $rawUserId === '') {
            return null;
        }

        $userId = (int) $rawUserId;
        $user = User::query()->find($userId);

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'user_id' => 'El usuario seleccionado no existe.',
            ]);
        }

        if ($user->branch_id !== null && $user->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'user_id' => 'Solo puedes vincular un usuario perteneciente a la misma sucursal o de alcance global.',
            ]);
        }

        $alreadyLinked = Employee::query()
            ->withoutBranchScope()
            ->where('user_id', $userId)
            ->when($ignoreEmployeeId !== null, static fn ($q) => $q->whereKeyNot($ignoreEmployeeId))
            ->exists();

        if ($alreadyLinked) {
            throw ValidationException::withMessages([
                'user_id' => 'El usuario seleccionado ya se encuentra vinculado a otro empleado.',
            ]);
        }

        return $userId;
    }

    private function resolveCommissionValue(CommissionType $type, mixed $rawValue): string
    {
        if ($type === CommissionType::None) {
            return '0.0000';
        }

        $stringValue = is_scalar($rawValue) && trim((string) $rawValue) !== ''
            ? trim((string) $rawValue)
            : '0';

        $rounded = $this->calculator->roundUnit($stringValue);

        if ($this->calculator->isNegative($rounded)) {
            throw ValidationException::withMessages([
                'commission_value' => 'El valor de comisión no puede ser negativo.',
            ]);
        }

        if ($type === CommissionType::PercentageLabor && $this->calculator->isGreaterThan($rounded, '100')) {
            throw ValidationException::withMessages([
                'commission_value' => 'El porcentaje de comisión sobre mano de obra no puede exceder el 100%.',
            ]);
        }

        return $rounded;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
