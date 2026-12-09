<?php

declare(strict_types=1);

namespace App\Http\Controllers\Alerts;

use App\Http\Controllers\Controller;
use App\Models\SystemAlert;
use App\Models\User;
use App\Services\Alerts\SystemAlertService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SystemAlertController extends Controller
{
    public function __construct(
        private readonly SystemAlertService $alertService,
        private readonly BranchContext $branchContext,
    ) {}

    public function poll(Request $request): JsonResponse
    {
        $branchId = $this->branchContext->branchId();
        if ($branchId === null) {
            return response()->json([
                'unread_count' => 0,
                'critical_count' => 0,
                'alerts' => [],
            ]);
        }

        $forceSync = $request->boolean('sync', false);

        return response()->json($this->alertService->getBellPayloadForBranch($branchId, $forceSync));
    }

    public function refresh(): JsonResponse
    {
        $branchId = $this->branchContext->requireBranchId();

        return response()->json($this->alertService->getBellPayloadForBranch($branchId, forceSync: true));
    }

    public function acknowledge(Request $request, SystemAlert $systemAlert): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->isGlobal()
            ? $systemAlert->branch_id
            : $this->branchContext->requireBranchId();

        $this->alertService->acknowledge($actor, $systemAlert, $branchId);

        return response()->json($this->alertService->getBellPayloadForBranch($branchId));
    }
}
