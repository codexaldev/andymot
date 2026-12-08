<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Enums\CsvImportEntity;
use App\Enums\DocumentType;
use App\Enums\FuelType;
use App\Enums\ProductOrigin;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Exceptions\InventoryException;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleOwner;
use App\Rules\ValidDocumentNumber;
use App\Rules\ValidPeruvianWhatsapp;
use App\Services\AuditLogger;
use App\Services\InventoryService;
use App\Services\VehicleService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Two-step transactional CSV importer (Preview -> All-or-Nothing Commit) for clients, Bajaj vehicles,
 * and spare parts with branch initial stock/cost creating Kardex `opening_balance` movements (CA-08B-02).
 */
final readonly class CsvImportService
{
    private const int STAGING_TTL_MINUTES = 30;

    private const string STAGING_DIR = 'imports/staging';

    public function __construct(
        private CsvParser $parser,
        private BranchContext $branchContext,
        private InventoryService $inventoryService,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Generates a downloadable UTF-8 CSV template with required/optional columns and an example row.
     */
    public function templateCsv(CsvImportEntity $entity): string
    {
        $rows = match ($entity) {
            CsvImportEntity::Clients => [
                ['document_type', 'document_number', 'full_name', 'phone_whatsapp', 'address', 'email', 'notes', 'whatsapp_operational_consent', 'whatsapp_marketing_consent', 'is_active'],
                ['dni', '45678912', 'Juan Carlos Quispe Mendoza', '987654321', 'Av. Túpac Amaru 1234, Comas', 'juan.quispe@ejemplo.pe', 'Cliente frecuente Torito', '1', '0', '1'],
            ],
            CsvImportEntity::Vehicles => [
                ['plate', 'vin', 'engine_number', 'municipal_code', 'brand', 'model', 'year', 'color', 'engine_displacement_cc', 'fuel_type', 'current_odometer_km', 'owner_document_type', 'owner_document_number', 'notes', 'is_active'],
                ['A1B-234', 'MD2A45AZ9RWM12345', 'AZZWPM12345', 'MUN-0145', 'Bajaj', 'Torito RE 4T', '2024', 'Azul', '205', 'dual_lpg', '12500', 'dni', '45678912', 'Unidad en mantenimiento periódico', '1'],
            ],
            CsvImportEntity::Products => [
                ['sku', 'barcode', 'bajaj_oem_code', 'name', 'category_name', 'description', 'origin', 'compatible_models', 'sunat_unit_code', 'is_fractional', 'tax_affectation', 'base_sale_price', 'cost_price', 'minimum_stock', 'initial_stock', 'initial_unit_cost', 'bin_location', 'is_active'],
                ['BAJ-FIL-001', '7750000000012', 'DD121014', 'Filtro de aceite Bajaj Original', 'Filtros', 'Filtro original para motor 4T', 'original', 'Torito RE 4T|Maxima Z', 'NIU', '0', 'taxed', '18.50', '11.20', '10', '25', '11.20', 'A-01-02', '1'],
            ],
        };

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return '';
        }

        try {
            // Write UTF-8 BOM for seamless Excel opening in Spanish Peru.
            fwrite($stream, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($stream, $row, ',', '"', '\\');
            }
            rewind($stream);

            return (string) stream_get_contents($stream);
        } finally {
            fclose($stream);
        }
    }

    /**
     * Step 1: Parses and validates every CSV row without mutating the database, storing a signed staging payload.
     *
     * @return array{
     *     batch_token: string,
     *     entity: string,
     *     filename: string,
     *     expires_at: string,
     *     summary: array{total_rows: int, valid_rows: int, error_rows: int, can_commit: bool, opening_stock_rows: int},
     *     headers: list<string>,
     *     rows: list<array{row_number: int, status: string, errors: list<string>, normalized: array<string, mixed>, raw: array<string, string>}>
     * }
     */
    public function preview(
        User $actor,
        CsvImportEntity $entity,
        UploadedFile $file,
        ?int $explicitBranchId = null,
    ): array {
        $branchId = $explicitBranchId ?? $this->branchContext->requireBranchId();
        $parsed = $this->parser->parse($file);

        $this->assertRequiredHeaders($entity, $parsed['headers']);

        $evaluation = $this->evaluateRows($entity, $branchId, $parsed['rows']);
        $token = Str::uuid()->toString();
        $expiresAt = now()->addMinutes(self::STAGING_TTL_MINUTES);

        $stagingPayload = [
            'token' => $token,
            'user_id' => $actor->id,
            'branch_id' => $branchId,
            'entity' => $entity->value,
            'filename' => $file->getClientOriginalName(),
            'expires_at' => $expiresAt->toIso8601String(),
            'headers' => $parsed['headers'],
            'raw_rows' => $parsed['rows'],
            'error_rows' => $evaluation['summary']['error_rows'],
        ];

        $this->writeStagingPayload($token, $stagingPayload);

        return [
            'batch_token' => $token,
            'entity' => $entity->value,
            'filename' => $file->getClientOriginalName(),
            'expires_at' => $expiresAt->toDateTimeString(),
            'summary' => $evaluation['summary'],
            'headers' => $parsed['headers'],
            'rows' => $evaluation['rows'],
        ];
    }

    /**
     * Step 2: Re-validates and executes an all-or-nothing transactional import from a staged preview token (CA-08B-02).
     *
     * @return array{
     *     entity: string,
     *     imported_count: int,
     *     opening_balance_movements: int,
     *     branch_id: int
     * }
     */
    public function confirm(
        User $actor,
        string $batchToken,
        ?int $explicitBranchId = null,
    ): array {
        $branchId = $explicitBranchId ?? $this->branchContext->requireBranchId();
        $staging = $this->readStagingPayload($batchToken);

        if ((int) ($staging['user_id'] ?? 0) !== $actor->id || (int) ($staging['branch_id'] ?? 0) !== $branchId) {
            throw ValidationException::withMessages([
                'batch_token' => 'El lote de vista previa no pertenece al usuario o sucursal activa.',
            ]);
        }

        $expiresAtRaw = is_string($staging['expires_at'] ?? null) ? $staging['expires_at'] : '';
        if ($expiresAtRaw === '' || CarbonImmutable::parse($expiresAtRaw)->isPast()) {
            $this->deleteStagingPayload($batchToken);

            throw ValidationException::withMessages([
                'batch_token' => 'La vista previa expiró. Vuelve a cargar el archivo CSV para generar una nueva validación.',
            ]);
        }

        $entity = CsvImportEntity::from((string) ($staging['entity'] ?? ''));

        /** @var list<array{row_number: int, data: array<string, string>}> $rawRows */
        $rawRows = is_array($staging['raw_rows'] ?? null) ? $staging['raw_rows'] : [];

        $result = DB::transaction(function () use ($actor, $branchId, $entity, $rawRows, $staging): array {
            // Re-validate against live DB inside transaction to prevent partial imports or TOCTOU conflicts.
            $evaluation = $this->evaluateRows($entity, $branchId, $rawRows);

            if ($evaluation['summary']['error_rows'] > 0) {
                $errorMessages = [];
                foreach ($evaluation['rows'] as $row) {
                    if ($row['errors'] !== []) {
                        $errorMessages["rows.{$row['row_number']}"] = sprintf(
                            'Fila %d: %s',
                            $row['row_number'],
                            implode(' | ', $row['errors']),
                        );
                    }
                }

                throw ValidationException::withMessages([
                    'batch_token' => sprintf(
                        'El lote contiene %d fila(s) con errores y fue rechazado íntegramente (importación todo-o-nada). Corrige el archivo CSV e intenta nuevamente.',
                        $evaluation['summary']['error_rows'],
                    ),
                    ...$errorMessages,
                ]);
            }

            $importedCount = 0;
            $openingBalanceMovements = 0;
            $now = now();

            if ($entity === CsvImportEntity::Clients) {
                foreach ($evaluation['rows'] as $row) {
                    $norm = $row['normalized'];
                    $opConsent = (bool) $norm['whatsapp_operational_consent'];
                    $mktConsent = (bool) $norm['whatsapp_marketing_consent'];

                    Client::query()->create([
                        'document_type' => DocumentType::from((string) $norm['document_type']),
                        'document_number' => (string) $norm['document_number'],
                        'full_name' => (string) $norm['full_name'],
                        'phone_whatsapp' => $norm['phone_whatsapp'],
                        'address' => $norm['address'],
                        'email' => $norm['email'],
                        'notes' => $norm['notes'],
                        'whatsapp_operational_consent' => $opConsent,
                        'whatsapp_marketing_consent' => $mktConsent,
                        'consent_recorded_at' => ($opConsent || $mktConsent) ? $now : null,
                        'is_active' => (bool) $norm['is_active'],
                        'is_anonymized' => false,
                        'anonymized_at' => null,
                    ]);
                    $importedCount++;
                }
            } elseif ($entity === CsvImportEntity::Vehicles) {
                foreach ($evaluation['rows'] as $row) {
                    $norm = $row['normalized'];
                    $ownerId = is_int($norm['current_owner_id']) ? $norm['current_owner_id'] : null;

                    $vehicle = Vehicle::query()->create([
                        'plate' => $norm['plate'],
                        'vin' => $norm['vin'],
                        'engine_number' => $norm['engine_number'],
                        'municipal_code' => $norm['municipal_code'],
                        'brand' => (string) $norm['brand'],
                        'model' => (string) $norm['model'],
                        'year' => $norm['year'],
                        'color' => $norm['color'],
                        'engine_displacement_cc' => $norm['engine_displacement_cc'],
                        'fuel_type' => FuelType::from((string) $norm['fuel_type']),
                        'current_odometer_km' => (int) $norm['current_odometer_km'],
                        'current_owner_id' => $ownerId,
                        'notes' => $norm['notes'],
                        'is_active' => (bool) $norm['is_active'],
                    ]);

                    if ($ownerId !== null) {
                        VehicleOwner::query()->create([
                            'vehicle_id' => $vehicle->id,
                            'client_id' => $ownerId,
                            'started_at' => $now,
                            'ended_at' => null,
                            'is_current' => true,
                            'notes' => 'Propietario inicial registrado mediante importación CSV.',
                        ]);
                    }

                    $importedCount++;
                }
            } else {
                // Products + branch opening_balance in Kardex
                $categoryCache = ProductCategory::query()
                    ->get(['id', 'name'])
                    ->keyBy(static fn (ProductCategory $cat): string => mb_strtolower(trim($cat->name)));

                foreach ($evaluation['rows'] as $row) {
                    $norm = $row['normalized'];
                    $categoryId = null;

                    if (is_string($norm['category_name']) && $norm['category_name'] !== '') {
                        $catKey = mb_strtolower($norm['category_name']);
                        $category = $categoryCache->get($catKey);

                        if (! $category instanceof ProductCategory) {
                            $category = ProductCategory::query()->create([
                                'name' => $norm['category_name'],
                                'slug' => Str::slug($norm['category_name']).'-'.strtolower(Str::random(4)),
                                'is_active' => true,
                            ]);
                            $categoryCache->put($catKey, $category);
                        }

                        $categoryId = $category->id;
                    }

                    $product = Product::query()->create([
                        'product_category_id' => $categoryId,
                        'sku' => (string) $norm['sku'],
                        'barcode' => $norm['barcode'],
                        'bajaj_oem_code' => $norm['bajaj_oem_code'],
                        'name' => (string) $norm['name'],
                        'description' => $norm['description'],
                        'origin' => ProductOrigin::from((string) $norm['origin']),
                        'compatible_models' => $norm['compatible_models'],
                        'sunat_unit_code' => SunatUnitCode::from((string) $norm['sunat_unit_code']),
                        'is_fractional' => (bool) $norm['is_fractional'],
                        'tax_affectation' => TaxAffectation::from((string) $norm['tax_affectation']),
                        'base_sale_price' => (string) $norm['base_sale_price'],
                        'cost_price' => (string) $norm['cost_price'],
                        'minimum_stock' => (string) $norm['minimum_stock'],
                        'is_active' => (bool) $norm['is_active'],
                    ]);

                    $initialStock = (string) $norm['initial_stock'];
                    $initialUnitCost = (string) $norm['initial_unit_cost'];
                    $binLocation = is_string($norm['bin_location']) ? $norm['bin_location'] : null;

                    if ($this->calculator->isPositive($initialStock)) {
                        $this->inventoryService->openingBalance(
                            branchId: $branchId,
                            productId: $product->id,
                            quantity: $initialStock,
                            unitCost: $initialUnitCost,
                            actor: $actor,
                            referenceType: 'csv_import',
                            referenceId: null,
                            movementDate: $now,
                            documentDate: $now,
                            notes: sprintf('Saldo inicial CSV (%s) — %s.', (string) ($staging['filename'] ?? 'archivo.csv'), $product->sku),
                            minStock: (string) $norm['minimum_stock'],
                            binLocation: $binLocation,
                        );
                        $openingBalanceMovements++;
                    } elseif ($binLocation !== null || $this->calculator->isPositive((string) $norm['minimum_stock'])) {
                        BranchStock::query()->create([
                            'branch_id' => $branchId,
                            'product_id' => $product->id,
                            'physical_stock' => '0.0000',
                            'reserved_stock' => '0.0000',
                            'average_cost' => '0.0000',
                            'min_stock' => (string) $norm['minimum_stock'],
                            'bin_location' => $binLocation,
                        ]);
                    }

                    $importedCount++;
                }
            }

            $this->auditLogger->log(
                logName: 'imports',
                event: 'csv_import_committed',
                description: sprintf(
                    'Importación CSV de %s confirmada: %d registro(s) importado(s)%s.',
                    $entity->value,
                    $importedCount,
                    $openingBalanceMovements > 0 ? " y {$openingBalanceMovements} saldo(s) inicial(es) en Kardex" : '',
                ),
                causer: $actor,
                properties: [
                    'entity' => $entity->value,
                    'filename' => (string) ($staging['filename'] ?? ''),
                    'imported_count' => $importedCount,
                    'opening_balance_movements' => $openingBalanceMovements,
                    'branch_id' => $branchId,
                ],
                branchId: $branchId,
            );

            return [
                'entity' => $entity->value,
                'imported_count' => $importedCount,
                'opening_balance_movements' => $openingBalanceMovements,
                'branch_id' => $branchId,
            ];
        });

        $this->deleteStagingPayload($batchToken);

        return $result;
    }

    /**
     * @param  list<string>  $headers
     */
    private function assertRequiredHeaders(CsvImportEntity $entity, array $headers): void
    {
        $required = match ($entity) {
            CsvImportEntity::Clients => ['document_type', 'document_number', 'full_name'],
            CsvImportEntity::Vehicles => ['model', 'fuel_type'],
            CsvImportEntity::Products => ['sku', 'name', 'base_sale_price', 'cost_price'],
        };

        $missing = array_values(array_diff($required, $headers));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => 'Faltan columnas obligatorias en el encabezado CSV: '.implode(', ', $missing).'. Descarga la plantilla oficial para evitar errores.',
            ]);
        }

        if ($entity === CsvImportEntity::Vehicles) {
            $hasIdentifierCol = in_array('plate', $headers, true)
                || in_array('vin', $headers, true)
                || in_array('engine_number', $headers, true);

            if (! $hasIdentifierCol) {
                throw ValidationException::withMessages([
                    'file' => 'El CSV de mototaxis debe incluir al menos una columna identificadora (plate, vin o engine_number).',
                ]);
            }
        }
    }

    /**
     * @param  list<array{row_number: int, data: array<string, string>}>  $rawRows
     * @return array{
     *     summary: array{total_rows: int, valid_rows: int, error_rows: int, can_commit: bool, opening_stock_rows: int},
     *     rows: list<array{row_number: int, status: string, errors: list<string>, normalized: array<string, mixed>, raw: array<string, string>}>
     * }
     */
    private function evaluateRows(CsvImportEntity $entity, int $branchId, array $rawRows): array
    {
        return match ($entity) {
            CsvImportEntity::Clients => $this->evaluateClients($rawRows),
            CsvImportEntity::Vehicles => $this->evaluateVehicles($rawRows),
            CsvImportEntity::Products => $this->evaluateProducts($branchId, $rawRows),
        };
    }

    /**
     * @param  list<array{row_number: int, data: array<string, string>}>  $rawRows
     * @return array{
     *     summary: array{total_rows: int, valid_rows: int, error_rows: int, can_commit: bool, opening_stock_rows: int},
     *     rows: list<array{row_number: int, status: string, errors: list<string>, normalized: array<string, mixed>, raw: array<string, string>}>
     * }
     */
    private function evaluateClients(array $rawRows): array
    {
        $existingDocs = [];
        foreach (Client::query()->get(['document_type', 'document_number']) as $existing) {
            $existingDocs[$existing->document_type->value.'|'.strtoupper($existing->document_number)] = true;
        }

        $seenDocs = [];
        $evaluated = [];
        $errorRows = 0;

        foreach ($rawRows as $entry) {
            $data = $entry['data'];
            $docType = strtolower(trim($data['document_type'] ?? ''));
            $docNumber = strtoupper(trim($data['document_number'] ?? ''));
            $fullName = trim($data['full_name'] ?? '');
            $phoneRaw = $this->nullableTrim($data['phone_whatsapp'] ?? null);
            $email = $this->nullableTrim($data['email'] ?? null);

            $errors = [];

            $validator = Validator::make([
                'document_type' => $docType,
                'document_number' => $docNumber,
                'full_name' => $fullName,
                'phone_whatsapp' => $phoneRaw,
                'address' => $this->nullableTrim($data['address'] ?? null),
                'email' => $email,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ], [
                'document_type' => ['required', 'string', Rule::enum(DocumentType::class)],
                'document_number' => ['required', 'string', 'max:25', new ValidDocumentNumber($docType)],
                'full_name' => ['required', 'string', 'max:200'],
                'phone_whatsapp' => ['nullable', 'string', 'max:25', new ValidPeruvianWhatsapp],
                'address' => ['nullable', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:150'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $msg) {
                    $errors[] = $msg;
                }
            }

            $opConsent = $this->parseBoolean($data['whatsapp_operational_consent'] ?? '0', false, 'whatsapp_operational_consent', $errors);
            $mktConsent = $this->parseBoolean($data['whatsapp_marketing_consent'] ?? '0', false, 'whatsapp_marketing_consent', $errors);
            $isActive = $this->parseBoolean($data['is_active'] ?? '1', true, 'is_active', $errors);

            if ($docType !== '' && $docNumber !== '') {
                $key = $docType.'|'.$docNumber;
                if (isset($existingDocs[$key])) {
                    $errors[] = "Ya existe un cliente registrado con {$docType} {$docNumber}.";
                } elseif (isset($seenDocs[$key])) {
                    $errors[] = "Documento duplicado dentro del mismo archivo CSV ({$docType} {$docNumber}, fila {$seenDocs[$key]}).";
                } else {
                    $seenDocs[$key] = $entry['row_number'];
                }
            }

            if ($errors !== []) {
                $errorRows++;
            }

            $evaluated[] = [
                'row_number' => $entry['row_number'],
                'status' => $errors === [] ? 'valid' : 'error',
                'errors' => $errors,
                'normalized' => [
                    'document_type' => $docType,
                    'document_number' => $docNumber,
                    'full_name' => $fullName,
                    'phone_whatsapp' => ValidPeruvianWhatsapp::normalize($phoneRaw),
                    'address' => $this->nullableTrim($data['address'] ?? null),
                    'email' => $email,
                    'notes' => $this->nullableTrim($data['notes'] ?? null),
                    'whatsapp_operational_consent' => $opConsent,
                    'whatsapp_marketing_consent' => $mktConsent,
                    'is_active' => $isActive,
                ],
                'raw' => $data,
            ];
        }

        $total = count($evaluated);

        return [
            'summary' => [
                'total_rows' => $total,
                'valid_rows' => $total - $errorRows,
                'error_rows' => $errorRows,
                'can_commit' => $total > 0 && $errorRows === 0,
                'opening_stock_rows' => 0,
            ],
            'rows' => $evaluated,
        ];
    }

    /**
     * @param  list<array{row_number: int, data: array<string, string>}>  $rawRows
     * @return array{
     *     summary: array{total_rows: int, valid_rows: int, error_rows: int, can_commit: bool, opening_stock_rows: int},
     *     rows: list<array{row_number: int, status: string, errors: list<string>, normalized: array<string, mixed>, raw: array<string, string>}>
     * }
     */
    private function evaluateVehicles(array $rawRows): array
    {
        $existingPlates = Vehicle::query()->whereNotNull('plate')->pluck('plate')->flip()->all();
        $existingVins = Vehicle::query()->whereNotNull('vin')->pluck('vin')->flip()->all();
        $existingEngines = Vehicle::query()->whereNotNull('engine_number')->pluck('engine_number')->flip()->all();

        $clientsByDoc = [];
        foreach (Client::query()->where('is_active', true)->where('is_anonymized', false)->get(['id', 'document_type', 'document_number']) as $client) {
            $clientsByDoc[$client->document_type->value.'|'.strtoupper($client->document_number)] = $client->id;
        }

        $seenPlates = [];
        $seenVins = [];
        $seenEngines = [];
        $evaluated = [];
        $errorRows = 0;
        $maxYear = (int) date('Y') + 1;

        foreach ($rawRows as $entry) {
            $data = $entry['data'];
            $plate = VehicleService::normalizeIdentifier($data['plate'] ?? null);
            $vin = VehicleService::normalizeIdentifier($data['vin'] ?? null);
            $engine = VehicleService::normalizeIdentifier($data['engine_number'] ?? null);
            $municipalCode = $this->nullableUpperTrim($data['municipal_code'] ?? null);
            $brand = trim($data['brand'] ?? '') !== '' ? trim($data['brand']) : 'Bajaj';
            $model = trim($data['model'] ?? '');
            $fuelType = strtolower(trim($data['fuel_type'] ?? ''));

            $yearRaw = trim($data['year'] ?? '');
            $ccRaw = trim($data['engine_displacement_cc'] ?? '');
            $odoRaw = trim($data['current_odometer_km'] ?? '');

            $errors = [];

            if ($plate === null && $vin === null && $engine === null) {
                $errors[] = 'Debes indicar al menos un identificador: placa (plate), VIN (vin) o número de motor (engine_number).';
            }

            $validator = Validator::make([
                'plate' => $plate,
                'vin' => $vin,
                'engine_number' => $engine,
                'municipal_code' => $municipalCode,
                'brand' => $brand,
                'model' => $model,
                'year' => $yearRaw === '' ? null : $yearRaw,
                'color' => $this->nullableTrim($data['color'] ?? null),
                'engine_displacement_cc' => $ccRaw === '' ? null : $ccRaw,
                'fuel_type' => $fuelType,
                'current_odometer_km' => $odoRaw === '' ? 0 : $odoRaw,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ], [
                'plate' => ['nullable', 'string', 'max:15', 'regex:/^[A-Z0-9-]+$/'],
                'vin' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/'],
                'engine_number' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/'],
                'municipal_code' => ['nullable', 'string', 'max:30'],
                'brand' => ['required', 'string', 'max:60'],
                'model' => ['required', 'string', 'max:100'],
                'year' => ['nullable', 'integer', 'min:1990', 'max:'.$maxYear],
                'color' => ['nullable', 'string', 'max:50'],
                'engine_displacement_cc' => ['nullable', 'integer', 'min:50', 'max:1000'],
                'fuel_type' => ['required', 'string', Rule::enum(FuelType::class)],
                'current_odometer_km' => ['required', 'integer', 'min:0', 'max:2000000'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $msg) {
                    $errors[] = $msg;
                }
            }

            $isActive = $this->parseBoolean($data['is_active'] ?? '1', true, 'is_active', $errors);

            if ($plate !== null) {
                if (isset($existingPlates[$plate])) {
                    $errors[] = "La placa {$plate} ya existe en el sistema.";
                } elseif (isset($seenPlates[$plate])) {
                    $errors[] = "Placa {$plate} duplicada en el archivo CSV (fila {$seenPlates[$plate]}).";
                } else {
                    $seenPlates[$plate] = $entry['row_number'];
                }
            }

            if ($vin !== null) {
                if (isset($existingVins[$vin])) {
                    $errors[] = "El VIN {$vin} ya existe en el sistema.";
                } elseif (isset($seenVins[$vin])) {
                    $errors[] = "VIN {$vin} duplicado en el archivo CSV (fila {$seenVins[$vin]}).";
                } else {
                    $seenVins[$vin] = $entry['row_number'];
                }
            }

            if ($engine !== null) {
                if (isset($existingEngines[$engine])) {
                    $errors[] = "El número de motor {$engine} ya existe en el sistema.";
                } elseif (isset($seenEngines[$engine])) {
                    $errors[] = "Número de motor {$engine} duplicado en el archivo CSV (fila {$seenEngines[$engine]}).";
                } else {
                    $seenEngines[$engine] = $entry['row_number'];
                }
            }

            $ownerDocType = strtolower(trim($data['owner_document_type'] ?? ''));
            $ownerDocNumber = strtoupper(trim($data['owner_document_number'] ?? ''));
            $ownerId = null;

            if ($ownerDocType !== '' || $ownerDocNumber !== '') {
                if ($ownerDocType === '' || $ownerDocNumber === '') {
                    $errors[] = 'Si indicas propietario, debes completar tanto owner_document_type como owner_document_number.';
                } else {
                    $ownerKey = $ownerDocType.'|'.$ownerDocNumber;
                    if (! isset($clientsByDoc[$ownerKey])) {
                        $errors[] = "No se encontró un cliente activo con {$ownerDocType} {$ownerDocNumber} para asignar como propietario.";
                    } else {
                        $ownerId = $clientsByDoc[$ownerKey];
                    }
                }
            }

            if ($errors !== []) {
                $errorRows++;
            }

            $evaluated[] = [
                'row_number' => $entry['row_number'],
                'status' => $errors === [] ? 'valid' : 'error',
                'errors' => $errors,
                'normalized' => [
                    'plate' => $plate,
                    'vin' => $vin,
                    'engine_number' => $engine,
                    'municipal_code' => $municipalCode,
                    'brand' => $brand,
                    'model' => $model,
                    'year' => $yearRaw !== '' && is_numeric($yearRaw) ? (int) $yearRaw : null,
                    'color' => $this->nullableTrim($data['color'] ?? null),
                    'engine_displacement_cc' => $ccRaw !== '' && is_numeric($ccRaw) ? (int) $ccRaw : null,
                    'fuel_type' => $fuelType,
                    'current_odometer_km' => $odoRaw !== '' && is_numeric($odoRaw) ? (int) $odoRaw : 0,
                    'current_owner_id' => $ownerId,
                    'notes' => $this->nullableTrim($data['notes'] ?? null),
                    'is_active' => $isActive,
                ],
                'raw' => $data,
            ];
        }

        $total = count($evaluated);

        return [
            'summary' => [
                'total_rows' => $total,
                'valid_rows' => $total - $errorRows,
                'error_rows' => $errorRows,
                'can_commit' => $total > 0 && $errorRows === 0,
                'opening_stock_rows' => 0,
            ],
            'rows' => $evaluated,
        ];
    }

    /**
     * @param  list<array{row_number: int, data: array<string, string>}>  $rawRows
     * @return array{
     *     summary: array{total_rows: int, valid_rows: int, error_rows: int, can_commit: bool, opening_stock_rows: int},
     *     rows: list<array{row_number: int, status: string, errors: list<string>, normalized: array<string, mixed>, raw: array<string, string>}>
     * }
     */
    private function evaluateProducts(int $branchId, array $rawRows): array
    {
        $existingSkus = Product::query()->pluck('sku')->map(static fn (mixed $v): string => strtoupper((string) $v))->flip()->all();
        $existingBarcodes = Product::query()->whereNotNull('barcode')->pluck('barcode')->map(static fn (mixed $v): string => strtoupper((string) $v))->flip()->all();

        $periodClosedMessage = null;
        try {
            $this->inventoryService->assertPeriodOpen($branchId, now());
        } catch (InventoryException $exception) {
            $periodClosedMessage = $exception->getMessage();
        }

        $seenSkus = [];
        $seenBarcodes = [];
        $evaluated = [];
        $errorRows = 0;
        $openingStockRows = 0;

        foreach ($rawRows as $entry) {
            $data = $entry['data'];
            $sku = strtoupper(trim($data['sku'] ?? ''));
            $barcode = $this->nullableUpperTrim($data['barcode'] ?? null);
            $oem = $this->nullableUpperTrim($data['bajaj_oem_code'] ?? null);
            $name = trim($data['name'] ?? '');
            $categoryName = $this->nullableTrim($data['category_name'] ?? null);
            $origin = strtolower(trim($data['origin'] ?? 'original'));
            if ($origin === '') {
                $origin = ProductOrigin::Original->value;
            }
            $sunatUnit = strtoupper(trim($data['sunat_unit_code'] ?? SunatUnitCode::Niu->value));
            if ($sunatUnit === '') {
                $sunatUnit = SunatUnitCode::Niu->value;
            }
            $taxAffectation = strtolower(trim($data['tax_affectation'] ?? TaxAffectation::Taxed->value));
            if ($taxAffectation === '') {
                $taxAffectation = TaxAffectation::Taxed->value;
            }

            $errors = [];

            $isFractional = $this->parseBoolean($data['is_fractional'] ?? '0', false, 'is_fractional', $errors);
            $isActive = $this->parseBoolean($data['is_active'] ?? '1', true, 'is_active', $errors);

            $baseSalePrice = $this->parseNonNegativeDecimal($data['base_sale_price'] ?? '', true, 'base_sale_price', $errors);
            $costPrice = $this->parseNonNegativeDecimal($data['cost_price'] ?? '', true, 'cost_price', $errors);
            $minimumStock = $this->parseNonNegativeDecimal($data['minimum_stock'] ?? '0', false, 'minimum_stock', $errors);
            $initialStock = $this->parseNonNegativeDecimal($data['initial_stock'] ?? '0', false, 'initial_stock', $errors);

            $rawInitialCost = trim($data['initial_unit_cost'] ?? '');
            $initialUnitCost = $rawInitialCost !== ''
                ? $this->parseNonNegativeDecimal($rawInitialCost, false, 'initial_unit_cost', $errors)
                : $costPrice;

            $validator = Validator::make([
                'sku' => $sku,
                'barcode' => $barcode,
                'bajaj_oem_code' => $oem,
                'name' => $name,
                'category_name' => $categoryName,
                'description' => $this->nullableTrim($data['description'] ?? null),
                'origin' => $origin,
                'sunat_unit_code' => $sunatUnit,
                'tax_affectation' => $taxAffectation,
                'bin_location' => $this->nullableTrim($data['bin_location'] ?? null),
            ], [
                'sku' => ['required', 'string', 'max:50'],
                'barcode' => ['nullable', 'string', 'max:64'],
                'bajaj_oem_code' => ['nullable', 'string', 'max:64'],
                'name' => ['required', 'string', 'max:180'],
                'category_name' => ['nullable', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:1000'],
                'origin' => ['required', 'string', Rule::enum(ProductOrigin::class)],
                'sunat_unit_code' => ['required', 'string', Rule::in(SunatUnitCode::productValues())],
                'tax_affectation' => ['required', 'string', Rule::enum(TaxAffectation::class)],
                'bin_location' => ['nullable', 'string', 'max:60'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $msg) {
                    $errors[] = $msg;
                }
            }

            if ($sku !== '') {
                if (isset($existingSkus[$sku])) {
                    $errors[] = "El SKU {$sku} ya existe en el catálogo.";
                } elseif (isset($seenSkus[$sku])) {
                    $errors[] = "SKU {$sku} duplicado dentro del CSV (fila {$seenSkus[$sku]}).";
                } else {
                    $seenSkus[$sku] = $entry['row_number'];
                }
            }

            if ($barcode !== null) {
                if (isset($existingBarcodes[$barcode])) {
                    $errors[] = "El código de barras {$barcode} ya existe en el catálogo.";
                } elseif (isset($seenBarcodes[$barcode])) {
                    $errors[] = "Código de barras {$barcode} duplicado dentro del CSV (fila {$seenBarcodes[$barcode]}).";
                } else {
                    $seenBarcodes[$barcode] = $entry['row_number'];
                }
            }

            if ($this->calculator->isPositive($initialStock)) {
                $openingStockRows++;

                if (! $isFractional && $this->calculator->compare($initialStock, $this->calculator->round($initialStock, 0)) !== 0) {
                    $errors[] = "El repuesto {$sku} no es fraccionable (is_fractional=0), por lo que initial_stock ({$initialStock}) debe ser un número entero.";
                }

                if ($periodClosedMessage !== null) {
                    $errors[] = $periodClosedMessage;
                }
            }

            $compatibleModels = [];
            $rawModels = trim($data['compatible_models'] ?? '');
            if ($rawModels !== '') {
                foreach (explode('|', $rawModels) as $modelPiece) {
                    $trimmedPiece = trim($modelPiece);
                    if ($trimmedPiece !== '' && ! in_array($trimmedPiece, $compatibleModels, true)) {
                        $compatibleModels[] = $trimmedPiece;
                    }
                }
            }

            if ($errors !== []) {
                $errorRows++;
            }

            $evaluated[] = [
                'row_number' => $entry['row_number'],
                'status' => $errors === [] ? 'valid' : 'error',
                'errors' => $errors,
                'normalized' => [
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'bajaj_oem_code' => $oem,
                    'name' => $name,
                    'category_name' => $categoryName,
                    'description' => $this->nullableTrim($data['description'] ?? null),
                    'origin' => $origin,
                    'compatible_models' => $compatibleModels,
                    'sunat_unit_code' => $sunatUnit,
                    'is_fractional' => $isFractional,
                    'tax_affectation' => $taxAffectation,
                    'base_sale_price' => $baseSalePrice,
                    'cost_price' => $costPrice,
                    'minimum_stock' => $minimumStock,
                    'initial_stock' => $initialStock,
                    'initial_unit_cost' => $initialUnitCost,
                    'bin_location' => $this->nullableTrim($data['bin_location'] ?? null),
                    'is_active' => $isActive,
                ],
                'raw' => $data,
            ];
        }

        $total = count($evaluated);

        return [
            'summary' => [
                'total_rows' => $total,
                'valid_rows' => $total - $errorRows,
                'error_rows' => $errorRows,
                'can_commit' => $total > 0 && $errorRows === 0,
                'opening_stock_rows' => $openingStockRows,
            ],
            'rows' => $evaluated,
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    private function parseBoolean(string $raw, bool $default, string $field, array &$errors): bool
    {
        $clean = strtolower(trim($raw));
        if ($clean === '') {
            return $default;
        }

        if (in_array($clean, ['1', 'true', 'si', 'sí', 'yes', 's', 'y'], true)) {
            return true;
        }

        if (in_array($clean, ['0', 'false', 'no', 'n'], true)) {
            return false;
        }

        $errors[] = "Valor booleano inválido en {$field}: '{$raw}' (usa 1/0 o si/no).";

        return $default;
    }

    /**
     * @param  list<string>  $errors
     */
    private function parseNonNegativeDecimal(string $raw, bool $required, string $field, array &$errors): string
    {
        $clean = trim($raw);
        if ($clean === '') {
            if ($required) {
                $errors[] = "El campo {$field} es obligatorio.";
            }

            return '0.0000';
        }

        if (preg_match('/^\d{1,8}(\.\d{1,4})?$/', $clean) !== 1) {
            $errors[] = "El campo {$field} debe ser un número decimal no negativo válido (máx. 4 decimales): '{$raw}'.";

            return '0.0000';
        }

        return $this->calculator->roundUnit($clean);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function writeStagingPayload(string $token, array $payload): void
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        Storage::disk('local')->put($this->stagingPath($token), $json);
    }

    /**
     * @return array<string, mixed>
     */
    private function readStagingPayload(string $token): array
    {
        $cleanToken = trim($token);
        if (preg_match('/^[a-f0-9-]{36}$/i', $cleanToken) !== 1) {
            throw ValidationException::withMessages([
                'batch_token' => 'Token de lote de importación inválido.',
            ]);
        }

        $path = $this->stagingPath($cleanToken);
        if (! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages([
                'batch_token' => 'No se encontró la vista previa solicitada o ya fue confirmada.',
            ]);
        }

        $raw = Storage::disk('local')->get($path);
        if (! is_string($raw) || $raw === '') {
            throw ValidationException::withMessages([
                'batch_token' => 'El archivo temporal de vista previa está dañado o vacío.',
            ]);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'batch_token' => 'No se pudo decodificar el lote de importación.',
            ]);
        }

        return $decoded;
    }

    private function deleteStagingPayload(string $token): void
    {
        if (preg_match('/^[a-f0-9-]{36}$/i', trim($token)) === 1) {
            Storage::disk('local')->delete($this->stagingPath(trim($token)));
        }
    }

    private function stagingPath(string $token): string
    {
        return self::STAGING_DIR.'/'.$token.'.json';
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableUpperTrim(mixed $value): ?string
    {
        $trimmed = $this->nullableTrim($value);

        return $trimmed === null ? null : strtoupper($trimmed);
    }
}
