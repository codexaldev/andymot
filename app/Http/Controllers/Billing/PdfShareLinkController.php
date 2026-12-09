<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StorePdfShareLinkRequest;
use App\Models\PdfShareLink;
use App\Models\User;
use App\Services\Billing\PdfShareLinkService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;

final class PdfShareLinkController extends Controller
{
    public function __construct(
        private readonly PdfShareLinkService $linkService,
        private readonly BranchContext $branchContext,
    ) {}

    public function store(StorePdfShareLinkRequest $request): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->requireBranchId();
        $validated = $request->validated();

        $link = $this->linkService->createLink(
            actor: $actor,
            branchId: $branchId,
            targetType: (string) $validated['target_type'],
            targetId: (int) $validated['target_id'],
            format: (string) ($validated['format'] ?? 'a4'),
            ttlMinutes: isset($validated['ttl_minutes']) ? (int) $validated['ttl_minutes'] : null,
        );

        $signedUrl = $this->linkService->buildSignedUrl($link);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'id' => $link->id,
                'uuid' => $link->uuid,
                'signed_url' => $signedUrl,
                'expires_at' => $link->expires_at->toIso8601String(),
                'format' => $link->format,
            ], 201);
        }

        return back()->with('success', 'Enlace temporal firmado generado correctamente.');
    }

    public function revoke(Request $request, PdfShareLink $pdfShareLink): JsonResponse|RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $branchId = $this->branchContext->requireBranchId();

        $this->linkService->revoke($actor, $pdfShareLink, $branchId);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['revoked' => true]);
        }

        return back()->with('success', 'Enlace temporal revocado correctamente.');
    }

    /**
     * Public signed download endpoint (middleware `signed` verifies HMAC signature and expiration -> 403).
     */
    public function download(Request $request, string $uuid): HttpResponse
    {
        $resolved = $this->linkService->resolveAndAuditDownload($uuid, $request);

        return response($resolved['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$resolved['filename'].'"',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
