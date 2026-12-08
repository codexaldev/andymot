<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use App\Models\ElectronicDocument;
use App\Models\ElectronicVoidRequest;
use App\Models\Invoice;
use Illuminate\Support\Facades\Storage;

/**
 * Immutable legal archive on private local disk (automatically included in Phase 08B backups — R-CONT-01 / R-TAX-04).
 */
final readonly class ElectronicArchiveService
{
    private const string DISK = 'local';

    public function storeXml(Invoice $invoice, string $xmlContent): string
    {
        $path = $this->baseDirectory($invoice)."/{$invoice->full_number}.xml";
        Storage::disk(self::DISK)->put($path, $xmlContent);

        return $path;
    }

    public function storeCdr(Invoice $invoice, string $cdrContent): string
    {
        $path = $this->baseDirectory($invoice)."/R-{$invoice->full_number}.xml";
        Storage::disk(self::DISK)->put($path, $cdrContent);

        return $path;
    }

    public function storeLegalPdf(Invoice $invoice, string $format, string $pdfBytes): string
    {
        $safeFormat = $format === '80mm' ? '80mm' : 'a4';
        $path = $this->baseDirectory($invoice)."/{$invoice->full_number}-{$safeFormat}.pdf";
        Storage::disk(self::DISK)->put($path, $pdfBytes);

        return $path;
    }

    public function storeVoidArtifact(ElectronicVoidRequest $voidRequest, string $kind, string $content): string
    {
        $date = $voidRequest->requested_at->format('Y/m');
        $prefix = $kind === 'cdr' ? 'R-' : '';
        $path = sprintf(
            'branch-%d/electronic-documents/voids/%s/%s%s.xml',
            $voidRequest->branch_id,
            $date,
            $prefix,
            $voidRequest->batch_code,
        );
        Storage::disk(self::DISK)->put($path, $content);

        return $path;
    }

    public function read(string $path): ?string
    {
        if (! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        $content = Storage::disk(self::DISK)->get($path);

        return is_string($content) ? $content : null;
    }

    public function exists(?string $path): bool
    {
        return is_string($path) && $path !== '' && Storage::disk(self::DISK)->exists($path);
    }

    public function hasArchivedXml(ElectronicDocument $doc): bool
    {
        return $this->exists($doc->xml_path);
    }

    public function hasArchivedCdr(ElectronicDocument $doc): bool
    {
        return $this->exists($doc->cdr_path);
    }

    private function baseDirectory(Invoice $invoice): string
    {
        return sprintf(
            'branch-%d/electronic-documents/%s/%s',
            $invoice->branch_id,
            $invoice->issued_at->format('Y'),
            $invoice->issued_at->format('m'),
        );
    }
}
