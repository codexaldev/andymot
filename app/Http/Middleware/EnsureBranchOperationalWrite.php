<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Branch\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ensures the request has a resolved branch context (either a specific branch or "Todo" mode).
 * Both "Todo" and specific branch modes permit authorized operational writes.
 */
final readonly class EnsureBranchOperationalWrite
{
    public function __construct(
        private BranchContext $branchContext,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isWriteMethod = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);

        if ($isWriteMethod && ! $this->branchContext->isResolved()) {
            abort(403, 'Debes contar con una sucursal o contexto activo para realizar esta operación.');
        }

        return $next($request);
    }
}
