<?php

declare(strict_types=1);

namespace App\Services\DocumentSeries;

use App\Enums\DocumentSeriesType;

final readonly class GeneratedDocumentNumber
{
    public function __construct(
        public int $documentSeriesId,
        public int $branchId,
        public DocumentSeriesType $documentType,
        public string $series,
        public int $correlative,
        public string $formattedNumber,
    ) {}

    /**
     * @return array{
     *     document_series_id: int,
     *     branch_id: int,
     *     document_type: string,
     *     series: string,
     *     correlative: int,
     *     formatted_number: string
     * }
     */
    public function toArray(): array
    {
        return [
            'document_series_id' => $this->documentSeriesId,
            'branch_id' => $this->branchId,
            'document_type' => $this->documentType->value,
            'series' => $this->series,
            'correlative' => $this->correlative,
            'formatted_number' => $this->formattedNumber,
        ];
    }
}
