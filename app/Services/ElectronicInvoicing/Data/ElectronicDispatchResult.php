<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing\Data;

use App\Enums\InvoiceElectronicStatus;

final readonly class ElectronicDispatchResult
{
    /**
     * @param  list<string>  $notes
     */
    public function __construct(
        public InvoiceElectronicStatus $status,
        public ?string $responseCode = null,
        public ?string $responseDescription = null,
        public ?string $ticket = null,
        public ?string $digestHash = null,
        public ?string $xmlContent = null,
        public ?string $cdrContent = null,
        public array $notes = [],
        public bool $isTransientFailure = false,
        public ?int $httpStatus = null,
    ) {}
}
