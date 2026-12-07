<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\DocumentType;
use App\Services\DocumentLookup\DocumentLookupResult;

interface DocumentLookupProvider
{
    public function lookup(DocumentType $documentType, string $documentNumber): DocumentLookupResult;
}
