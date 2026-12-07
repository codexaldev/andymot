<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreBranchRequest;
use App\Http\Requests\Settings\UpdateBranchRequest;
use App\Models\Branch;
use App\Services\BranchService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BranchController extends Controller
{
    public function __construct(
        private readonly BranchService $branchService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('settings/branches', [
            'branches' => $this->branchService->listAll()->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'address' => $branch->address,
                'fiscal_address' => $branch->fiscal_address ?? '',
                'ubigeo' => $branch->ubigeo ?? '',
                'sunat_establishment_code' => $branch->sunat_establishment_code,
                'phone' => $branch->phone ?? '',
                'is_main' => $branch->is_main,
                'is_active' => $branch->is_active,
                'users_count' => (int) ($branch->users_count ?? 0),
            ])->values()->all(),
        ]);
    }

    public function store(StoreBranchRequest $request): RedirectResponse
    {
        $this->branchService->create($request->validated());

        return redirect()
            ->route('settings.branches.index')
            ->with('success', 'Sucursal registrada correctamente.');
    }

    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse
    {
        $this->branchService->update($branch, $request->validated());

        return redirect()
            ->route('settings.branches.index')
            ->with('success', 'Sucursal actualizada correctamente.');
    }
}
