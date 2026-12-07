<?php

declare(strict_types=1);

namespace App\Http\Controllers\Clients;

use App\Contracts\DocumentLookupProvider;
use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\DocumentLookupRequest;
use Illuminate\Http\JsonResponse;

final class DocumentLookupController extends Controller
{
    public function __construct(
        private readonly DocumentLookupProvider $lookupProvider,
    ) {}

    public function __invoke(DocumentLookupRequest $request): JsonResponse
    {
        $type = DocumentType::from($request->string('document_type')->toString());
        $number = $request->string('document_number')->toString();

        $result = $this->lookupProvider->lookup($type, $number);

        return response()->json($result->toArray());
    }
}
