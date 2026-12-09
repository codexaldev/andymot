<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BranchContextMode;
use App\Http\Middleware\ResolveBranchContext;
use App\Http\Requests\SwitchBranchContextRequest;
use App\Models\Branch;
use Illuminate\Http\RedirectResponse;

final class BranchContextController extends Controller
{
    public function update(SwitchBranchContextRequest $request): RedirectResponse
    {
        $mode = BranchContextMode::from($request->string('mode')->toString());

        if ($mode === BranchContextMode::Branch) {
            $branchId = $request->integer('branch_id');
            $branch = Branch::query()
                ->whereKey($branchId)
                ->where('is_active', true)
                ->firstOrFail();

            $request->session()->put([
                ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::Branch->value,
                ResolveBranchContext::SESSION_BRANCH_ID_KEY => $branch->id,
            ]);

            return back()->with('success', "Contexto cambiado a la sucursal {$branch->name}.");
        }

        $request->session()->put([
            ResolveBranchContext::SESSION_MODE_KEY => BranchContextMode::All->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ]);

        return back()->with('success', 'Contexto cambiado a Todo (todas las sucursales).');
    }
}
