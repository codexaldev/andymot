<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\ElectronicDocument;
use App\Models\Invoice;
use App\Services\CompanySettingsService;
use App\Services\ElectronicInvoicing\ElectronicQrGenerator;
use App\Services\ElectronicInvoicing\TaxDocumentCalculator;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfWrapper;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Generates server-side A4 and 80 mm thermal PDF documents for issued invoices using dynamic company_settings (R-TECH-01 / R-ARCH-02).
 */
final readonly class InvoicePdfService
{
    private const int THERMAL_80MM_WIDTH_PT = 227;

    /** @var array<string, string> */
    private const array DOCUMENT_TYPE_LABELS = [
        'internal_sale_note' => 'NOTA DE VENTA INTERNA',
        'quote' => 'COTIZACIÓN COMERCIAL',
        'boleta' => 'BOLETA DE VENTA ELECTRÓNICA',
        'factura' => 'FACTURA ELECTRÓNICA',
        'credit_note_factura' => 'NOTA DE CRÉDITO ELECTRÓNICA',
        'credit_note_boleta' => 'NOTA DE CRÉDITO ELECTRÓNICA',
        'debit_note_factura' => 'NOTA DE DÉBITO ELECTRÓNICA',
        'debit_note_boleta' => 'NOTA DE DÉBITO ELECTRÓNICA',
    ];

    /** @var array<string, string> */
    private const array PAYMENT_STATUS_LABELS = [
        'unpaid' => 'Pendiente de pago',
        'partial' => 'Pago parcial',
        'paid' => 'Pagado',
    ];

    public function __construct(
        private CompanySettingsService $companySettingsService,
        private InvoiceBalanceService $balanceService,
        private TaxDocumentCalculator $taxCalculator,
        private ElectronicQrGenerator $qrGenerator,
    ) {}

    public function buildA4(Invoice $invoice): DomPdfWrapper
    {
        $viewData = $this->prepareViewData($invoice);

        return Pdf::loadView('pdf.invoice-a4', $viewData)
            ->setPaper('a4', 'portrait')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true);
    }

    public function build80mm(Invoice $invoice): DomPdfWrapper
    {
        $viewData = $this->prepareViewData($invoice);
        $itemsCount = $invoice->items->count();
        $qrExtraPt = $viewData['qrDataUri'] !== null ? 105 : 0;
        $estimatedHeightPt = max(560, 440 + ($itemsCount * 30) + ($viewData['logoDataUri'] !== null ? 55 : 0) + $qrExtraPt);

        return Pdf::loadView('pdf.invoice-80mm', $viewData)
            ->setPaper([0, 0, self::THERMAL_80MM_WIDTH_PT, $estimatedHeightPt])
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isHtml5ParserEnabled', true);
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareViewData(Invoice $invoice): array
    {
        $invoice->load([
            'branch',
            'client',
            'issuer',
            'electronicDocument' => static function ($query): void {
                $query->withoutBranchScope();
            },
            'relatedInvoice' => static function ($query): void {
                $query->withoutBranchScope()->select(['id', 'branch_id', 'document_type', 'full_number', 'issued_at']);
            },
            'serviceOrder' => static function ($query): void {
                $query->withoutBranchScope()->with('vehicle');
            },
            'items' => static function ($query): void {
                $query->withoutBranchScope()->orderBy('sort_order')->orderBy('id');
            },
        ]);

        $fontsDir = storage_path('fonts');
        if (! File::isDirectory($fontsDir)) {
            File::makeDirectory($fontsDir, 0755, true);
        }

        $company = $this->companySettingsService->getSetting();
        $timezone = (string) config('app.timezone', 'America/Lima');

        $documentTitle = self::DOCUMENT_TYPE_LABELS[$invoice->document_type->value] ?? 'COMPROBANTE';
        $isInternalNote = $invoice->document_type->isInternal();
        $isElectronic = $invoice->document_type->isElectronicSunat();
        $balance = $this->balanceService->summarizeInvoice($invoice);

        $electronicDoc = $invoice->electronicDocument instanceof ElectronicDocument ? $invoice->electronicDocument : null;
        $digestHash = $electronicDoc?->digest_hash;
        $qrPayload = $isElectronic
            ? ($electronicDoc?->qr_payload ?: $this->taxCalculator->buildSunatQrPayload($company, $invoice, $digestHash))
            : null;
        $qrDataUri = $qrPayload !== null ? $this->qrGenerator->toPngDataUri($qrPayload, 140) : null;

        return [
            'company' => $company,
            'logoDataUri' => $this->resolveLogoDataUri($company->logo_path),
            'invoice' => $invoice,
            'documentTitle' => $documentTitle,
            'isInternalNote' => $isInternalNote,
            'isElectronic' => $isElectronic,
            'digestHash' => $digestHash,
            'qrDataUri' => $qrDataUri,
            'relatedFullNumber' => $invoice->relatedInvoice?->full_number,
            'discriminatesIgv' => $invoice->tax_regime_snapshot->discriminatesIgv(),
            'paymentStatusLabel' => self::PAYMENT_STATUS_LABELS[$balance['payment_status']->value],
            'derivedPaidAmount' => $balance['paid_amount'],
            'derivedBalanceDue' => $balance['balance_due'],
            'creditDueLabel' => $invoice->due_date !== null ? 'CRÉDITO AL: '.$invoice->due_date->format('d-m-Y') : null,
            'issuedAtFormatted' => $invoice->issued_at->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'currencySymbol' => $invoice->currency_code->symbol(),
        ];
    }

    private function resolveLogoDataUri(?string $logoPath): ?string
    {
        if (! is_string($logoPath) || $logoPath === '') {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($logoPath)) {
            return null;
        }

        $bytes = $disk->get($logoPath);
        if (! is_string($bytes) || $bytes === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($bytes);
    }
}
