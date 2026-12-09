<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreUserRequest;
use App\Http\Requests\Settings\UpdateUserRequest;
use App\Models\Branch;
use App\Models\User;
use App\Services\BranchService;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class UserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userManagementService,
        private readonly BranchService $branchService,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', User::class)) {
            abort(403, 'No tienes permisos para administrar usuarios.');
        }

        $filters = [
            'branch_id' => $request->query('branch_id'),
            'role' => $request->query('role'),
            'search' => $request->query('search'),
        ];

        $assignableRoles = $actor->isGeneralAdmin()
            ? UserRole::assignableByAdmin()
            : UserRole::assignableByBranchManager();

        $branches = $actor->isGeneralAdmin()
            ? $this->branchService->listActive()
            : Branch::query()->whereKey($actor->branch_id)->get();

        return Inertia::render('settings/users', [
            'users' => $this->userManagementService->listForActor($actor, $filters)->map(static fn (User $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'email' => $item->email,
                'role' => ($item->primaryRole() ?? UserRole::Operator)->value,
                'max_discount_percent' => $item->maxDiscountPercent(),
                'branch_id' => $item->branch_id,
                'branch_name' => $item->branch?->name,
                'is_active' => $item->is_active,
                'must_change_password' => $item->must_change_password,
                'two_factor_enabled' => $item->hasEnabledTwoFactorAuthentication(),
                'can_edit' => $actor->can('update', $item),
                'can_toggle_status' => $actor->can('toggleStatus', $item) && $actor->id !== $item->id,
            ])->values()->all(),
            'branches' => $branches->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
            ])->values()->all(),
            'assignableRoles' => $assignableRoles,
            'discountLimits' => array_combine(
                UserRole::values(),
                array_map(static fn (UserRole $r): string => $r->maxDiscountPercent(), UserRole::cases()),
            ),
            'filters' => [
                'branch_id' => is_scalar($filters['branch_id']) ? (string) $filters['branch_id'] : '',
                'role' => is_string($filters['role']) ? $filters['role'] : '',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
            ],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->userManagementService->create($actor, $request->validated());

        return redirect()
            ->route('settings.users.index')
            ->with('success', 'Usuario creado correctamente.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->userManagementService->update($actor, $user, $request->validated());

        return redirect()
            ->route('settings.users.index')
            ->with('success', 'Usuario actualizado correctamente.');
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('toggleStatus', $user)) {
            abort(403, 'No tienes permisos para cambiar el estado de este usuario.');
        }

        $updated = $this->userManagementService->toggleStatus($actor, $user);

        return redirect()
            ->route('settings.users.index')
            ->with(
                'success',
                $updated->is_active ? 'Usuario activado correctamente.' : 'Usuario desactivado y sesiones revocadas.',
            );
    }
}
