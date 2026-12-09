<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DocumentSeriesType;
use App\Models\DocumentSeries;
use App\Support\Branch\BranchContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class DocumentSeriesService
{
    public function __construct(
        private BranchContext $branchContext,
    ) {}

    /**
     * @return Collection<int, DocumentSeries>
     */
    public function list(): Collection
    {
        return DocumentSeries::query()
            ->with('branch')
            ->orderBy('branch_id')
            ->orderBy('document_type')
            ->orderByDesc('is_default')
            ->orderBy('series')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): DocumentSeries
    {
        $branchId = $this->branchContext->requireBranchId();
        $documentType = DocumentSeriesType::from((string) $data['document_type']);
        $seriesCode = strtoupper(trim((string) $data['series']));

        $this->assertValidSeriesPrefix($documentType, $seriesCode);

        $isDefault = (bool) ($data['is_default'] ?? false);
        $isActive = (bool) ($data['is_active'] ?? true);

        return DB::transaction(function () use ($branchId, $documentType, $seriesCode, $data, $isDefault, $isActive): DocumentSeries {
            $hasExistingDefault = DocumentSeries::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('document_type', $documentType->value)
                ->where('is_default', true)
                ->exists();

            $effectiveDefault = $isDefault || ! $hasExistingDefault;

            if ($effectiveDefault) {
                DocumentSeries::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('document_type', $documentType->value)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return DocumentSeries::query()->create([
                'branch_id' => $branchId,
                'document_type' => $documentType,
                'series' => $seriesCode,
                'current_number' => max(0, (int) ($data['current_number'] ?? 0)),
                'padding_length' => max(4, min(10, (int) ($data['padding_length'] ?? 8))),
                'is_default' => $effectiveDefault,
                'is_active' => $isActive,
            ])->load('branch');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DocumentSeries $documentSeries, array $data): DocumentSeries
    {
        $branchId = $this->branchContext->isGlobal()
            ? $documentSeries->branch_id
            : $this->branchContext->requireBranchId();

        if ($documentSeries->branch_id !== $branchId) {
            abort(403, 'No puedes modificar series documentales de otra sucursal.');
        }

        $documentType = DocumentSeriesType::from((string) $data['document_type']);
        $seriesCode = strtoupper(trim((string) $data['series']));
        $this->assertValidSeriesPrefix($documentType, $seriesCode);

        return DB::transaction(function () use ($documentSeries, $branchId, $documentType, $seriesCode, $data): DocumentSeries {
            $locked = DocumentSeries::query()
                ->withoutBranchScope()
                ->whereKey($documentSeries->id)
                ->lockForUpdate()
                ->firstOrFail();

            $requestedNumber = array_key_exists('current_number', $data) && $data['current_number'] !== null
                ? (int) $data['current_number']
                : $locked->current_number;

            if ($requestedNumber < $locked->current_number) {
                throw ValidationException::withMessages([
                    'current_number' => 'No se permite reducir el correlativo actual para evitar reutilización o duplicidad de documentos.',
                ]);
            }

            if ($locked->current_number > 0) {
                if ($locked->series !== $seriesCode) {
                    throw ValidationException::withMessages([
                        'series' => 'No se puede cambiar el código de una serie que ya tiene correlativos emitidos.',
                    ]);
                }

                if ($locked->document_type !== $documentType) {
                    throw ValidationException::withMessages([
                        'document_type' => 'No se puede cambiar el tipo documental de una serie que ya tiene correlativos emitidos.',
                    ]);
                }
            }

            $isDefault = (bool) ($data['is_default'] ?? $locked->is_default);
            $isActive = (bool) ($data['is_active'] ?? $locked->is_active);

            if ($isDefault) {
                DocumentSeries::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('document_type', $documentType->value)
                    ->whereKeyNot($locked->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $locked->fill([
                'document_type' => $documentType,
                'series' => $seriesCode,
                'current_number' => $requestedNumber,
                'padding_length' => max(4, min(10, (int) ($data['padding_length'] ?? $locked->padding_length))),
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ]);
            $locked->save();

            return $locked->refresh()->load('branch');
        });
    }

    private function assertValidSeriesPrefix(DocumentSeriesType $documentType, string $seriesCode): void
    {
        if (preg_match($documentType->seriesPattern(), $seriesCode) !== 1) {
            throw ValidationException::withMessages([
                'series' => "El formato de serie no corresponde al tipo seleccionado. Ejemplo válido: {$documentType->formatHint()}.",
            ]);
        }
    }
}
