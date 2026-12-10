<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Enums\CurrencyCode;
use App\Enums\DocumentSeriesType;
use App\Enums\InvoiceElectronicStatus;
use App\Enums\InvoiceOrigin;
use App\Enums\InvoicePaymentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentCondition;
use App\Enums\PriceTier;
use App\Enums\ServiceOrderItemType;
use App\Enums\TaxAffectation;
use App\Exceptions\InventoryException;
use App\Exceptions\InvoiceException;
use App\Models\BranchStock;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Audit\OperationalAuditService;
use App\Services\AuditLogger;
use App\Services\CompanySettingsService;
use App\Services\DocumentNumberGenerator;
use App\Services\ElectronicInvoicing\ElectronicDispatchService;
use App\Services\ElectronicInvoicing\TaxDocumentCalculator;
use App\Services\InventoryService;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Counter Point of Sale (POS) engine with barcode lookup, strict server-side pricing,
 * role discount caps, available_stock enforcement, atomic Kardex outbound, and immediate payment allocation (CA-08A-04).
 */
final readonly class PosService
{
    public function __construct(
        private BranchContext $branchContext,
        private InventoryService $inventoryService,
        private DocumentNumberGenerator $documentNumberGenerator,
        private CompanySettingsService $companySettingsService,
        private TaxDocumentCalculator $taxCalculator,
        private ElectronicDispatchService $electronicDispatchService,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
        private OperationalAuditService $operationalAuditService,
    ) {}

    /**
     * Fast barcode/SKU/name lookup returning branch effective price and live available_stock (never exposing cost_price).
     *
     * @return list<array{
     *     id: int,
     *     sku: string,
     *     barcode: ?string,
     *     name: string,
     *     sunat_unit_code: string,
     *     tax_affectation: string,
     *     is_fractional: bool,
     *     effective_price: string,
     *     base_sale_price: string,
     *     preferential_sale_price: string,
     *     vip_sale_price: string,
     *     available_stock: string,
     *     physical_stock: string,
     *     exact_barcode_match: bool
     * }>
     */
    public function lookupProductsForBranch(int $branchId, string $search, int $limit = 15): array
    {
        $clean = trim($search);

        $query = Product::query()
            ->where('is_active', true)
            ->with([
                'branchPrices' => static function ($q) use ($branchId): void {
                    $q->withoutBranchScope()->where('branch_id', $branchId);
                },
            ]);

        if ($clean !== '') {
            $term = '%'.$clean.'%';
            $query->where(static function ($q) use ($clean, $term): void {
                $q->where('barcode', $clean)
                    ->orWhere('sku', $clean)
                    ->orWhere('barcode', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('bajaj_oem_code', 'like', $term)
                    ->orWhere('name', 'like', $term);
            });
            $query->orderByRaw('CASE WHEN barcode = ? OR sku = ? THEN 0 ELSE 1 END', [$clean, $clean]);
        }

        $products = $query->orderBy('name')->limit(max(1, min(30, $limit)))->get();
        $productIds = $products->pluck('id')->all();

        $stocks = BranchStock::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchId)
            ->whereIn('product_id', $productIds)
            ->get(['product_id', 'physical_stock', 'available_stock'])
            ->keyBy('product_id');

        return array_values(
            $products->map(function (Product $product) use ($stocks, $clean): array {
                $stock = $stocks->get($product->id);
                $isExact = $clean !== '' && ($product->barcode === $clean || strcasecmp($product->sku, $clean) === 0);

                return [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'name' => $product->name,
                    'sunat_unit_code' => $product->sunat_unit_code->value,
                    'tax_affectation' => $product->tax_affectation->value,
                    'is_fractional' => $product->is_fractional,
                    'effective_price' => $this->calculator->roundUnit($product->base_sale_price),
                    'base_sale_price' => $this->calculator->roundUnit($product->base_sale_price),
                    'preferential_sale_price' => $this->calculator->roundUnit($product->preferential_sale_price),
                    'vip_sale_price' => $this->calculator->roundUnit($product->vip_sale_price),
                    'available_stock' => $stock instanceof BranchStock ? $stock->available_stock : '0.0000',
                    'physical_stock' => $stock instanceof BranchStock ? $stock->physical_stock : '0.0000',
                    'exact_barcode_match' => $isExact,
                ];
            })->all(),
        );
    }

    /**
     * Executes an atomic POS Internal Sale Note (NV01-...) or POS Quote (COT01-...).
     * Strictly ignores any client-provided prices or totals (CA-08A-04 / R-QUAL-01).
     *
     * @param  array<string, mixed>  $data
     */
    public function createSaleOrQuote(User $actor, array $data, ?int $explicitBranchId = null): Invoice
    {
        $branchId = $explicitBranchId ?? $this->branchContext->requireBranchId();
        $documentType = DocumentSeriesType::from((string) ($data['document_type'] ?? DocumentSeriesType::InternalSaleNote->value));

        if (! in_array($documentType, [
            DocumentSeriesType::InternalSaleNote,
            DocumentSeriesType::Quote,
            DocumentSeriesType::Boleta,
            DocumentSeriesType::Factura,
        ], true)) {
            throw ValidationException::withMessages([
                'document_type' => InvoiceException::unsupportedSettlementDocumentType($documentType->value)->getMessage(),
            ]);
        }

        $isQuote = $documentType === DocumentSeriesType::Quote;
        $isElectronic = $documentType->isElectronicSunat();
        $cleanIdempotencyKey = isset($data['idempotency_key']) && is_string($data['idempotency_key']) && trim($data['idempotency_key']) !== ''
            ? trim($data['idempotency_key'])
            : null;
        $allowGenericBoleta = (bool) ($data['generic_consumer'] ?? false);

        $rawItems = is_array($data['items'] ?? null) ? array_values($data['items']) : [];
        if ($rawItems === []) {
            throw ValidationException::withMessages([
                'items' => 'Debes agregar al menos un repuesto al carrito POS.',
            ]);
        }

        // Validate role discount cap outside transaction so rejected attempts are durably audited (R-RBAC-01).
        $maxDiscount = $actor->maxDiscountPercent();
        $normalizedLines = [];
        foreach ($rawItems as $idx => $rawLine) {
            if (! is_array($rawLine)) {
                continue;
            }

            $productId = isset($rawLine['product_id']) && is_numeric($rawLine['product_id']) ? (int) $rawLine['product_id'] : 0;
            $qty = $this->calculator->roundUnit((string) ($rawLine['quantity'] ?? '0'));
            $discountPct = $this->calculator->roundUnit((string) ($rawLine['discount_percent'] ?? '0'));

            if ($productId <= 0) {
                throw ValidationException::withMessages([
                    "items.{$idx}.product_id" => 'Debes seleccionar un repuesto válido.',
                ]);
            }

            if (! $this->calculator->isPositive($qty)) {
                throw ValidationException::withMessages([
                    "items.{$idx}.quantity" => 'La cantidad debe ser mayor a cero.',
                ]);
            }

            if ($this->calculator->isNegative($discountPct) || $this->calculator->isGreaterThan($discountPct, '100.0000')) {
                throw ValidationException::withMessages([
                    "items.{$idx}.discount_percent" => 'El descuento debe estar entre 0% y 100%.',
                ]);
            }

            if ($this->calculator->isGreaterThan($discountPct, $maxDiscount)) {
                $this->auditLogger->log(
                    logName: 'pos',
                    event: 'pos_discount_rejected',
                    description: "Descuento POS del {$discountPct}% rechazado para {$actor->email} (tope {$maxDiscount}%).",
                    causer: $actor,
                    properties: [
                        'product_id' => $productId,
                        'requested_discount_percent' => $discountPct,
                        'max_allowed_discount_percent' => $maxDiscount,
                        'role' => $actor->primaryRole()?->value,
                    ],
                    branchId: $branchId,
                );

                throw ValidationException::withMessages([
                    "items.{$idx}.discount_percent" => sprintf(
                        'El descuento solicitado (%s%%) supera el tope máximo permitido para tu rol (%s%%).',
                        $this->calculator->roundTotal($discountPct),
                        $this->calculator->roundTotal($maxDiscount),
                    ),
                ]);
            }

            $normalizedLines[] = [
                'product_id' => $productId,
                'quantity' => $qty,
                'discount_percent' => $discountPct,
            ];
        }

        if ($normalizedLines === []) {
            throw ValidationException::withMessages([
                'items' => 'Debes agregar al menos un repuesto válido al carrito POS.',
            ]);
        }

        // Deterministic sort by product_id to prevent row-lock deadlocks across concurrent POS checkouts.
        usort($normalizedLines, static fn (array $a, array $b): int => $a['product_id'] <=> $b['product_id']);

        $clientId = isset($data['client_id']) && is_numeric($data['client_id']) && (int) $data['client_id'] > 0
            ? (int) $data['client_id']
            : null;
        $client = $clientId !== null ? Client::query()->where('is_active', true)->find($clientId) : null;

        if ($clientId !== null && ! $client instanceof Client) {
            throw ValidationException::withMessages([
                'client_id' => 'El cliente seleccionado no existe o está inactivo.',
            ]);
        }

        if ($client === null && $documentType !== DocumentSeriesType::Boleta) {
            throw ValidationException::withMessages([
                'client_id' => 'Debes seleccionar un cliente activo para emitir el comprobante POS.',
            ]);
        }

        $paymentCondition = PaymentCondition::from((string) ($data['payment_condition'] ?? PaymentCondition::Cash->value));
        $paymentTermId = isset($data['payment_term_id']) && is_numeric($data['payment_term_id']) && (int) $data['payment_term_id'] > 0
            ? (int) $data['payment_term_id']
            : null;
        $dueDate = $this->resolveDueDate($paymentCondition, $paymentTermId, $data['due_date'] ?? null);

        $company = $this->companySettingsService->getSetting();
        // Stage 1/2: Zero IGV across all sales — operate exclusively with direct final totals.
        $discriminatesIgv = false;
        $defaultIgvRate = '0.0000';
        $now = now();

        $priceTier = PriceTier::from((string) ($data['price_tier'] ?? PriceTier::Normal->value));
        $serviceOrderId = isset($data['service_order_id']) && is_numeric($data['service_order_id']) && (int) $data['service_order_id'] > 0
            ? (int) $data['service_order_id']
            : null;

        $immediatePayments = (! $isQuote && is_array($data['payments'] ?? null))
            ? array_values($data['payments'])
            : [];

        if ($immediatePayments !== []) {
            throw new AuthorizationException('El módulo Venta solo genera boletas en estado Pendiente de pago; el cobro corresponde exclusivamente a Caja.');
        }

        return DB::transaction(function () use (
            $actor,
            $branchId,
            $documentType,
            $isQuote,
            $isElectronic,
            $cleanIdempotencyKey,
            $allowGenericBoleta,
            $normalizedLines,
            $client,
            $paymentCondition,
            $paymentTermId,
            $dueDate,
            $company,
            $discriminatesIgv,
            $defaultIgvRate,
            $now,
            $priceTier,
            $serviceOrderId,
            $data,
        ): Invoice {
            if ($cleanIdempotencyKey !== null) {
                $existing = Invoice::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('idempotency_key', $cleanIdempotencyKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof Invoice) {
                    return $existing->load(['branch', 'client', 'items', 'allocations.payment', 'electronicDocument']);
                }
            }

            // Pre-resolve products and calculate total BEFORE consuming correlative or stock so SUNAT validation rejections leave 0 side effects.
            $resolvedLines = [];
            $preTotalParts = [];

            foreach ($normalizedLines as $index => $line) {
                $product = Product::query()
                    ->where('is_active', true)
                    ->with([
                        'branchPrices' => static function ($q) use ($branchId): void {
                            $q->withoutBranchScope()->where('branch_id', $branchId);
                        },
                    ])
                    ->find($line['product_id']);

                if (! $product instanceof Product) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'Uno de los repuestos seleccionados no existe o está inactivo.',
                    ]);
                }

                if (! $product->is_fractional && $this->calculator->compare($line['quantity'], $this->calculator->round($line['quantity'], 0)) !== 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "El repuesto {$product->sku} no admite cantidades fraccionables.",
                    ]);
                }

                $unitPrice = match ($priceTier) {
                    PriceTier::Normal => $this->calculator->roundUnit($product->base_sale_price),
                    PriceTier::Preferential => $this->calculator->roundUnit($product->preferential_sale_price),
                    PriceTier::Vip => $this->calculator->roundUnit($product->vip_sale_price),
                };
                $gross = $this->calculator->multiply($line['quantity'], $unitPrice, DecimalCalculator::SCALE_TOTAL);
                $discountAmount = $this->calculator->percentage($gross, $line['discount_percent'], DecimalCalculator::SCALE_TOTAL);
                $lineTotal = $this->calculator->subtract($gross, $discountAmount, DecimalCalculator::SCALE_TOTAL);
                $effectiveUnitPrice = $this->calculator->divide($lineTotal, $line['quantity'], DecimalCalculator::SCALE_UNIT);

                $preTotalParts[] = $lineTotal;
                $resolvedLines[] = [
                    'index' => $index,
                    'product' => $product,
                    'quantity' => $line['quantity'],
                    'discount_percent' => $line['discount_percent'],
                    'discount_amount' => $discountAmount,
                    'line_total' => $lineTotal,
                    'effective_unit_price' => $effectiveUnitPrice,
                ];
            }

            $estimatedTotal = $this->calculator->sum($preTotalParts, DecimalCalculator::SCALE_TOTAL);

            $buyer = $this->taxCalculator->validateAndResolveBuyer(
                company: $company,
                documentType: $documentType,
                client: $client,
                totalPen: $estimatedTotal,
                allowGenericBoleta: $allowGenericBoleta,
            );

            $generated = $this->documentNumberGenerator->next(
                branchId: $branchId,
                documentType: $documentType,
                actor: $actor,
                context: [
                    'origin' => InvoiceOrigin::Pos->value,
                    'client_id' => $buyer['client_id'],
                ],
            );

            $invoiceItemPayloads = [];
            $taxableParts = [];
            $exemptParts = [];
            $unaffectedParts = [];
            $discountParts = [];
            $subtotalParts = [];
            $taxParts = [];
            $totalParts = [];
            $internalCostParts = [];

            foreach ($resolvedLines as $resolved) {
                $index = $resolved['index'];
                $product = $resolved['product'];
                $lineTotal = $resolved['line_total'];
                $effectiveUnitPrice = $resolved['effective_unit_price'];
                $discountAmount = $resolved['discount_amount'];

                $costSnapshot = null;
                $internalCost = '0.0000';

                if (! $isQuote) {
                    try {
                        $movement = $this->inventoryService->directOut(
                            branchId: $branchId,
                            productId: $product->id,
                            quantity: $resolved['quantity'],
                            actor: $actor,
                            referenceType: 'pos_invoice',
                            referenceId: null,
                            movementDate: $now,
                            documentDate: $now,
                            notes: "Venta POS {$generated->formattedNumber} ({$product->sku}).",
                        );
                    } catch (InventoryException $exception) {
                        throw ValidationException::withMessages([
                            "items.{$index}.quantity" => $exception->getMessage(),
                        ]);
                    }

                    $costSnapshot = $movement->unit_cost;
                    $internalCost = $movement->total_cost;
                }

                $breakdown = $this->taxCalculator->calculateLineBreakdown(
                    effectiveUnitPrice: $effectiveUnitPrice,
                    lineTotal: $lineTotal,
                    taxAffectation: $product->tax_affectation,
                    discriminatesIgv: $discriminatesIgv,
                    igvRatePercent: $defaultIgvRate,
                );

                if ($product->tax_affectation === TaxAffectation::Exempt) {
                    $exemptParts[] = $breakdown['line_subtotal'];
                } else {
                    $unaffectedParts[] = $breakdown['line_subtotal'];
                }

                $discountParts[] = $discountAmount;
                $subtotalParts[] = $breakdown['line_subtotal'];
                $taxParts[] = $breakdown['line_tax'];
                $totalParts[] = $breakdown['line_total'];
                $internalCostParts[] = $this->calculator->roundTotal($internalCost);

                $invoiceItemPayloads[] = [
                    'branch_id' => $branchId,
                    'service_order_item_id' => null,
                    'item_type' => ServiceOrderItemType::PartStock,
                    'product_id' => $product->id,
                    'service_id' => null,
                    'employee_id' => null,
                    'code' => $product->sku,
                    'description' => $product->name,
                    'sunat_unit_code' => $product->sunat_unit_code,
                    'tax_affectation' => $product->tax_affectation,
                    'quantity' => $resolved['quantity'],
                    'unit_price' => $effectiveUnitPrice,
                    'unit_base' => $breakdown['unit_base'],
                    'discount_percent' => $resolved['discount_percent'],
                    'discount_amount' => $discountAmount,
                    'line_subtotal' => $breakdown['line_subtotal'],
                    'line_tax' => $breakdown['line_tax'],
                    'line_total' => $breakdown['line_total'],
                    'cost_price_snapshot' => $costSnapshot,
                    'internal_cost' => $internalCost,
                    'is_warranty_covered' => false,
                    'sort_order' => $index + 1,
                ];
            }

            $subtotal = $this->calculator->sum($subtotalParts, DecimalCalculator::SCALE_TOTAL);
            $taxAmount = $this->calculator->sum($taxParts, DecimalCalculator::SCALE_TOTAL);
            $total = $this->calculator->sum($totalParts, DecimalCalculator::SCALE_TOTAL);
            $internalCostTotal = $this->calculator->sum($internalCostParts, DecimalCalculator::SCALE_TOTAL);

            $linkedServiceOrderId = null;
            if ($serviceOrderId !== null) {
                $linkedOrder = ServiceOrder::query()
                    ->withoutBranchScope()
                    ->whereKey($serviceOrderId)
                    ->lockForUpdate()
                    ->first();

                if (! $linkedOrder instanceof ServiceOrder || $linkedOrder->branch_id !== $branchId) {
                    throw ValidationException::withMessages([
                        'service_order_id' => 'La recepción seleccionada no pertenece a la sucursal de emisión.',
                    ]);
                }

                $alreadyInvoiced = Invoice::query()
                    ->withoutBranchScope()
                    ->where('service_order_id', $linkedOrder->id)
                    ->where('status', '!=', InvoiceStatus::Cancelled->value)
                    ->exists();

                if ($alreadyInvoiced) {
                    throw ValidationException::withMessages([
                        'service_order_id' => 'Esta recepción ya cuenta con una boleta generada.',
                    ]);
                }

                $linkedServiceOrderId = $linkedOrder->id;
            }

            $invoice = Invoice::query()->create([
                'branch_id' => $branchId,
                'service_order_id' => $linkedServiceOrderId,
                'origin' => InvoiceOrigin::Pos,
                'document_series_id' => $generated->documentSeriesId,
                'document_type' => $documentType,
                'series' => $generated->series,
                'correlative' => $generated->correlative,
                'full_number' => $generated->formattedNumber,
                'idempotency_key' => $cleanIdempotencyKey,
                'client_id' => $buyer['client_id'],
                'client_document_type' => $buyer['client_document_type'],
                'client_document_number' => $buyer['client_document_number'],
                'client_name' => $buyer['client_name'],
                'client_address' => $buyer['client_address'],
                'status' => $isQuote ? InvoiceStatus::Draft : InvoiceStatus::Issued,
                'payment_status' => $this->calculator->isZero($total) ? InvoicePaymentStatus::Paid : InvoicePaymentStatus::Unpaid,
                'electronic_status' => $isElectronic ? InvoiceElectronicStatus::Pending : InvoiceElectronicStatus::NotApplicable,
                'payment_condition' => $paymentCondition,
                'payment_term_id' => $paymentTermId,
                'due_date' => $dueDate,
                'tax_regime_snapshot' => $company->tax_regime,
                'currency_code' => CurrencyCode::Pen,
                'price_tier' => $priceTier,
                'exchange_rate' => '1.0000',
                'tax_rate_percent' => '0.0000',
                'taxable_amount' => $this->calculator->sum($taxableParts, DecimalCalculator::SCALE_TOTAL),
                'exempt_amount' => $this->calculator->sum($exemptParts, DecimalCalculator::SCALE_TOTAL),
                'unaffected_amount' => $this->calculator->sum($unaffectedParts, DecimalCalculator::SCALE_TOTAL),
                'discount_total' => $this->calculator->sum($discountParts, DecimalCalculator::SCALE_TOTAL),
                'subtotal' => $subtotal,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'internal_cost_total' => $internalCostTotal,
                'paid_amount' => '0.00',
                'balance_due' => $isQuote ? '0.00' : $total,
                'issued_by' => $actor->id,
                'issued_at' => $now,
                'notes' => isset($data['notes']) && is_string($data['notes']) && trim($data['notes']) !== ''
                    ? trim($data['notes'])
                    : ($isQuote ? 'Cotización rápida emitida desde POS.' : 'Venta rápida de mostrador POS.'),
            ]);

            foreach ($invoiceItemPayloads as $payload) {
                InvoiceItem::query()->create([
                    ...$payload,
                    'invoice_id' => $invoice->id,
                ]);
            }

            if ($isElectronic) {
                $this->electronicDispatchService->registerPendingAndQueue($invoice);
            }

            if (! $isQuote) {
                $this->operationalAuditService->record(
                    actor: $actor,
                    action: 'invoice_generated',
                    documentNumber: $invoice->full_number,
                    description: "Generó Boleta #{$invoice->full_number}",
                    branchId: $branchId,
                    occurredAt: $now,
                );
            }

            $this->auditLogger->log(
                logName: 'pos',
                event: $isQuote ? 'pos_quote_created' : 'pos_sale_created',
                description: $isQuote
                    ? "Cotización {$invoice->full_number} registrada por S/ {$invoice->total}."
                    : "Boleta {$invoice->full_number} emitida (Pendiente de pago) por S/ {$invoice->total}.",
                subject: $invoice,
                causer: $actor,
                properties: [
                    'full_number' => $invoice->full_number,
                    'document_type' => $invoice->document_type->value,
                    'payment_condition' => $paymentCondition->value,
                    'total' => $invoice->total,
                    'items_count' => count($invoiceItemPayloads),
                ],
                branchId: $branchId,
            );

            return $invoice->load(['branch', 'client', 'items', 'allocations.payment', 'electronicDocument']);
        });
    }

    private function resolveDueDate(
        PaymentCondition $condition,
        ?int $paymentTermId,
        mixed $explicitDueDate,
    ): ?string {
        if ($condition !== PaymentCondition::Credit) {
            return null;
        }

        if (is_string($explicitDueDate) && trim($explicitDueDate) !== '') {
            return CarbonImmutable::parse($explicitDueDate)->toDateString();
        }

        $days = 15;
        if ($paymentTermId !== null) {
            $term = PaymentTerm::query()->find($paymentTermId);
            if ($term instanceof PaymentTerm && $term->days > 0) {
                $days = $term->days;
            }
        }

        return CarbonImmutable::now((string) config('app.timezone', 'America/Lima'))
            ->addDays($days)
            ->toDateString();
    }
}
