<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Branch\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects operational write methods (POST/PUT/PATCH/DELETE) when in Global View (R-BR-04 / CA-02-02).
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

        if ($isWriteMethod && ($this->branchContext->isGlobal() || ! $this->branchContext->isBranchScoped())) {
            abort(403, 'No se permiten operaciones de escritura en Vista Global. Selecciona una sucursal activa.');
        }

        return $next($request);
    }
}
