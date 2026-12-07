<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Branch\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces fiscal read-only access:
 * - general_admin and accountant with branch_id = null can view Global Fiscal or any active branch
 * - accountant with branch_id != null is restricted strictly to their assigned branch (CA-02-02).
 */
final readonly class EnsureFiscalAccess
{
    public function __construct(
        private BranchContext $branchContext,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->can('fiscal.view')) {
            abort(403, 'No tienes permisos para acceder a la vista fiscal.');
        }

        if (! $request->isMethodSafe()) {
            abort(403, 'La vista fiscal es exclusivamente de solo lectura.');
        }

        if ($user->isAccountant() && $user->branch_id !== null) {
            if ($this->branchContext->isGlobal() || $this->branchContext->branchId() !== $user->branch_id) {
                abort(403, 'Tu cuenta contable está restringida únicamente a tu sucursal asignada.');
            }

            $requestedBranchId = $request->query('branch_id');
            if ($requestedBranchId !== null && (int) $requestedBranchId !== $user->branch_id) {
                abort(403, 'No puedes consultar información fiscal de otra sucursal.');
            }

            if ($request->query('scope') === 'global') {
                abort(403, 'Tu cuenta contable no tiene acceso a la Vista Fiscal Global.');
            }
        }

        return $next($request);
    }
}
