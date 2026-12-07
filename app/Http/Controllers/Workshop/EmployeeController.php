<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workshop\StoreEmployeeRequest;
use App\Http\Requests\Workshop\UpdateEmployeeRequest;
use App\Models\Employee;
use App\Models\User;
use App\Services\EmployeeService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employeeService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Employee::class)) {
            abort(403, 'No tienes permisos para consultar el personal del taller.');
        }

        $canViewCompensation = $actor->can('viewCompensation', Employee::class);
        $filters = [
            'specialty' => $request->query('specialty'),
            'search' => $request->query('search'),
        ];

        $branchId = $this->branchContext->branchId();
        $availableUsers = $branchId !== null && $actor->can('create', Employee::class)
            ? $this->employeeService->availableUsersForBranch($branchId)->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])->values()->all()
            : [];

        return Inertia::render('employees/index', [
            'employees' => $this->employeeService->list($filters)->map(static fn (Employee $item): array => [
                'id' => $item->id,
                'branch_id' => $item->branch_id,
                'branch_name' => $item->branch->name,
                'user_id' => $item->user_id,
                'user_name' => $item->user?->name,
                'user_email' => $item->user?->email,
                'document_type' => $item->document_type->value,
                'document_number' => $item->document_number,
                'full_name' => $item->full_name,
                'phone' => $item->phone ?? '',
                'specialty' => $item->specialty->value,
                'commission_type' => $canViewCompensation ? $item->commission_type->value : null,
                'commission_value' => $canViewCompensation ? $item->commission_value : null,
                'is_active' => $item->is_active,
            ])->values()->all(),
            'availableUsers' => $availableUsers,
            'canManage' => $actor->can('create', Employee::class) && $this->branchContext->isBranchScoped(),
            'canViewCompensation' => $canViewCompensation,
            'filters' => [
                'specialty' => is_string($filters['specialty']) ? $filters['specialty'] : '',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $this->employeeService->create($request->validated());

        return redirect()
            ->route('employees.index')
            ->with('success', 'Empleado/mecánico registrado correctamente.');
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $this->employeeService->update($employee, $request->validated());

        return redirect()
            ->route('employees.index')
            ->with('success', 'Datos del empleado/mecánico actualizados.');
    }
}
