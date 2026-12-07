<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BranchContextMode;
use App\Http\Middleware\ResolveBranchContext;
use App\Http\Requests\SwitchBranchContextRequest;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class BranchContextController extends Controller
{
    public function update(SwitchBranchContextRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $mode = BranchContextMode::from($request->string('mode')->toString());

        if ($mode === BranchContextMode::GlobalOperational && ! $user->isGeneralAdmin()) {
            abort(403, 'Solo el Administrador General puede activar la Vista Global Operativa.');
        }

        if ($mode === BranchContextMode::GlobalFiscal && ! ($user->isGeneralAdmin() || $user->isGlobalAccountant())) {
            abort(403, 'No tienes permisos para activar la Vista Fiscal Global.');
        }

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
            ResolveBranchContext::SESSION_MODE_KEY => $mode->value,
            ResolveBranchContext::SESSION_BRANCH_ID_KEY => null,
        ]);

        $label = $mode === BranchContextMode::GlobalOperational
            ? 'Vista Global Operativa (Solo lectura)'
            : 'Vista Fiscal Global (Solo lectura)';

        return back()->with('success', "Contexto cambiado a {$label}.");
    }
}
