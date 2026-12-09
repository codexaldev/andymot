<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\PdfShareLink;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CompanySettingsService;
use App\Services\Workshop\ServiceOrderPdfService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Generates, revokes, validates, and audits temporary signed PDF links (CA-10-04).
 */
final readonly class PdfShareLinkService
{
    public function __construct(
        private CompanySettingsService $companySettingsService,
        private InvoicePdfService $invoicePdfService,
        private ServiceOrderPdfService $serviceOrderPdfService,
        private AuditLogger $auditLogger,
    ) {}

    public function createLink(
        User $actor,
        int $branchId,
        string $targetType,
        int $targetId,
        string $format = 'a4',
        ?int $ttlMinutes = null,
    ): PdfShareLink {
        if (! in_array($targetType, ['invoice', 'service_order'], true)) {
            throw ValidationException::withMessages([
                'target_type' => 'Tipo de documento no soportado para enlace temporal.',
            ]);
        }

        if (! in_array($format, ['a4', '80mm'], true)) {
            throw ValidationException::withMessages([
                'format' => 'Formato PDF inválido (use a4 o 80mm).',
            ]);
        }

        if ($targetType === 'invoice') {
            $invoice = Invoice::query()->withoutBranchScope()->findOrFail($targetId);
            if ($invoice->branch_id !== $branchId) {
                throw new AuthorizationException('No puedes compartir comprobantes de otra sucursal.');
            }
        } else {
            $order = ServiceOrder::query()->withoutBranchScope()->findOrFail($targetId);
            if ($order->branch_id !== $branchId) {
                throw new AuthorizationException('No puedes compartir órdenes de otra sucursal.');
            }
        }

        $company = $this->companySettingsService->getSetting();
        $resolvedTtl = $ttlMinutes ?? $company->default_pdf_link_ttl_minutes;
        $resolvedTtl = max(5, min(43200, $resolvedTtl));
        $expiresAt = now()->addMinutes($resolvedTtl);

        $link = PdfShareLink::query()->create([
            'uuid' => (string) Str::uuid(),
            'branch_id' => $branchId,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'format' => $format,
            'expires_at' => $expiresAt,
            'download_count' => 0,
            'created_by' => $actor->id,
        ]);

        $this->auditLogger->log(
            logName: 'pdf_links',
            event: 'pdf_share_link_created',
            description: "Enlace temporal PDF ({$targetType} #{$targetId}, {$format}) generado.",
            subject: $link,
            causer: $actor,
            properties: [
                'uuid' => $link->uuid,
                'target_type' => $targetType,
                'target_id' => $targetId,
                'format' => $format,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
            branchId: $branchId,
        );

        return $link;
    }

    public function buildSignedUrl(PdfShareLink $link): string
    {
        return URL::temporarySignedRoute(
            'shared-pdf.download',
            $link->expires_at,
            ['uuid' => $link->uuid],
        );
    }

    public function revoke(User $actor, PdfShareLink $link, int $branchId): PdfShareLink
    {
        if ($link->branch_id !== $branchId) {
            throw new AuthorizationException('No puedes revocar enlaces de otra sucursal.');
        }

        if ($link->revoked_at === null) {
            $link->revoked_at = now();
            $link->revoked_by = $actor->id;
            $link->save();

            $this->auditLogger->log(
                logName: 'pdf_links',
                event: 'pdf_share_link_revoked',
                description: "Enlace temporal PDF {$link->uuid} revocado.",
                subject: $link,
                causer: $actor,
                properties: [
                    'uuid' => $link->uuid,
                    'target_type' => $link->target_type,
                    'target_id' => $link->target_id,
                ],
                branchId: $branchId,
            );
        }

        return $link->refresh();
    }

    /**
     * Resolves and audits an active signed PDF download, throwing 403 if expired or revoked.
     *
     * @return array{filename: string, bytes: string}
     */
    public function resolveAndAuditDownload(string $uuid, Request $request): array
    {
        $link = PdfShareLink::query()
            ->withoutBranchScope()
            ->where('uuid', $uuid)
            ->first();

        if (! $link instanceof PdfShareLink || ! $link->isAccessible()) {
            throw new HttpException(403, 'El enlace temporal de descarga expiró o fue revocado.');
        }

        if ($link->target_type === 'invoice') {
            $invoice = Invoice::query()->withoutBranchScope()->findOrFail($link->target_id);
            $pdf = $link->format === '80mm'
                ? $this->invoicePdfService->build80mm($invoice)
                : $this->invoicePdfService->buildA4($invoice);
            $filename = $invoice->full_number.'-'.$link->format.'.pdf';
        } else {
            $order = ServiceOrder::query()->withoutBranchScope()->findOrFail($link->target_id);
            $pdf = $this->serviceOrderPdfService->buildReceptionTicket80mm($order);
            $filename = $order->order_code.'-recepcion-80mm.pdf';
        }

        $link->download_count = $link->download_count + 1;
        $link->last_downloaded_at = now();
        $link->save();

        $this->auditLogger->log(
            logName: 'pdf_links',
            event: 'pdf_share_link_downloaded',
            description: "Descarga pública vía enlace temporal {$link->uuid} ({$filename}).",
            subject: $link,
            causer: null,
            properties: [
                'uuid' => $link->uuid,
                'target_type' => $link->target_type,
                'target_id' => $link->target_id,
                'download_count' => $link->download_count,
                'ip' => $request->ip(),
            ],
            branchId: $link->branch_id,
        );

        return [
            'filename' => $filename,
            'bytes' => $pdf->output(),
        ];
    }
}
