<?php

declare(strict_types=1);

namespace App\Services\Workshop;

use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderServiceType;
use App\Models\MaintenanceKit;
use App\Models\MaintenanceKitItem;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CatalogPriceResolver;
use App\Support\Math\DecimalCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Manages shared Bajaj 3-wheel maintenance kits (combos of spare parts and workshop labor).
 */
final readonly class MaintenanceKitService
{
    public function __construct(
        private CatalogPriceResolver $priceResolver,
        private DecimalCalculator $calculator,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, MaintenanceKit>
     */
    public function list(array $filters = []): Collection
    {
        $query = MaintenanceKit::query()
            ->with(['items.product.branchPrices', 'items.service.branchPrices'])
            ->orderByDesc('is_active')
            ->orderBy('name');

        if (($filters['active_only'] ?? false) === true) {
            $query->where('is_active', true);
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($q) use ($term): void {
                $q->where('code', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        return $query->get();
    }

    /**
     * @return array{
     *     id: int,
     *     code: string,
     *     name: string,
     *     description: string,
     *     service_type: string,
     *     compatible_models: list<string>,
     *     recommended_interval_km: ?int,
     *     estimated_minutes: int,
     *     is_active: bool,
     *     estimated_total: string,
     *     items: list<array{
     *         id: int,
     *         item_type: string,
     *         product_id: ?int,
     *         service_id: ?int,
     *         code: string,
     *         description: string,
     *         quantity: string,
     *         unit_price: string,
     *         line_total: string
     *     }>
     * }
     */
    public function formatKit(MaintenanceKit $kit, ?int $branchId): array
    {
        $formattedItems = [];
        $lineTotals = [];

        foreach ($kit->items as $item) {
            if ($item->item_type === ServiceOrderItemType::PartStock && $item->product instanceof Product) {
                $unitPrice = $this->priceResolver->resolveProductPrice($item->product, $branchId)['effective_price'];
                $code = $item->product->sku;
                $description = $item->description ?? $item->product->name;
            } elseif ($item->item_type === ServiceOrderItemType::Labor && $item->service instanceof Service) {
                $unitPrice = $this->priceResolver->resolveServicePrice($item->service, $branchId)['effective_price'];
                $code = $item->service->code;
                $description = $item->description ?? $item->service->name;
            } else {
                continue;
            }

            $lineTotal = $this->calculator->multiply($item->quantity, $unitPrice, DecimalCalculator::SCALE_TOTAL);
            $lineTotals[] = $lineTotal;

            $formattedItems[] = [
                'id' => $item->id,
                'item_type' => $item->item_type->value,
                'product_id' => $item->product_id,
                'service_id' => $item->service_id,
                'code' => $code,
                'description' => $description,
                'quantity' => $item->quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
            ];
        }

        return [
            'id' => $kit->id,
            'code' => $kit->code,
            'name' => $kit->name,
            'description' => $kit->description ?? '',
            'service_type' => $kit->service_type->value,
            'compatible_models' => $kit->compatible_models ?? [],
            'recommended_interval_km' => $kit->recommended_interval_km,
            'estimated_minutes' => $kit->estimated_minutes,
            'is_active' => $kit->is_active,
            'estimated_total' => $this->calculator->sum($lineTotals, DecimalCalculator::SCALE_TOTAL),
            'items' => $formattedItems,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): MaintenanceKit
    {
        $validatedItems = $this->normalizeKitItems($data['items'] ?? []);

        return DB::transaction(function () use ($actor, $data, $validatedItems): MaintenanceKit {
            $kit = MaintenanceKit::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'service_type' => ServiceOrderServiceType::from((string) ($data['service_type'] ?? ServiceOrderServiceType::Preventive->value)),
                'compatible_models' => $this->normalizeModels($data['compatible_models'] ?? []),
                'recommended_interval_km' => isset($data['recommended_interval_km']) && is_numeric($data['recommended_interval_km'])
                    ? max(0, (int) $data['recommended_interval_km'])
                    : null,
                'estimated_minutes' => isset($data['estimated_minutes']) && is_numeric($data['estimated_minutes'])
                    ? max(0, (int) $data['estimated_minutes'])
                    : 60,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            foreach ($validatedItems as $index => $itemData) {
                MaintenanceKitItem::query()->create([
                    'maintenance_kit_id' => $kit->id,
                    'item_type' => $itemData['item_type'],
                    'product_id' => $itemData['product_id'],
                    'service_id' => $itemData['service_id'],
                    'description' => $itemData['description'],
                    'quantity' => $itemData['quantity'],
                    'sort_order' => $index + 1,
                ]);
            }

            $this->auditLogger->log(
                logName: 'catalog',
                event: 'maintenance_kit_created',
                description: "Kit de mantenimiento {$kit->code} ({$kit->name}) creado.",
                subject: $kit,
                causer: $actor,
                properties: [
                    'code' => $kit->code,
                    'items_count' => count($validatedItems),
                ],
            );

            return $kit->load(['items.product', 'items.service']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, MaintenanceKit $kit, array $data): MaintenanceKit
    {
        $validatedItems = $this->normalizeKitItems($data['items'] ?? []);

        return DB::transaction(function () use ($actor, $kit, $data, $validatedItems): MaintenanceKit {
            $kit->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'service_type' => ServiceOrderServiceType::from((string) ($data['service_type'] ?? $kit->service_type->value)),
                'compatible_models' => $this->normalizeModels($data['compatible_models'] ?? []),
                'recommended_interval_km' => isset($data['recommended_interval_km']) && is_numeric($data['recommended_interval_km'])
                    ? max(0, (int) $data['recommended_interval_km'])
                    : null,
                'estimated_minutes' => isset($data['estimated_minutes']) && is_numeric($data['estimated_minutes'])
                    ? max(0, (int) $data['estimated_minutes'])
                    : $kit->estimated_minutes,
                'is_active' => (bool) ($data['is_active'] ?? $kit->is_active),
            ]);
            $kit->save();

            $kit->items()->delete();

            foreach ($validatedItems as $index => $itemData) {
                MaintenanceKitItem::query()->create([
                    'maintenance_kit_id' => $kit->id,
                    'item_type' => $itemData['item_type'],
                    'product_id' => $itemData['product_id'],
                    'service_id' => $itemData['service_id'],
                    'description' => $itemData['description'],
                    'quantity' => $itemData['quantity'],
                    'sort_order' => $index + 1,
                ]);
            }

            $this->auditLogger->log(
                logName: 'catalog',
                event: 'maintenance_kit_updated',
                description: "Kit de mantenimiento {$kit->code} actualizado.",
                subject: $kit,
                causer: $actor,
                properties: [
                    'code' => $kit->code,
                    'items_count' => count($validatedItems),
                ],
            );

            return $kit->refresh()->load(['items.product', 'items.service']);
        });
    }

    /**
     * @return list<array{
     *     item_type: ServiceOrderItemType,
     *     product_id: ?int,
     *     service_id: ?int,
     *     description: ?string,
     *     quantity: string
     * }>
     */
    private function normalizeKitItems(mixed $rawItems): array
    {
        if (! is_array($rawItems) || $rawItems === []) {
            throw ValidationException::withMessages([
                'items' => 'El kit de mantenimiento debe incluir al menos un repuesto o servicio.',
            ]);
        }

        $normalized = [];

        foreach (array_values($rawItems) as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $rawType = (string) ($row['item_type'] ?? '');
            if (! in_array($rawType, [ServiceOrderItemType::PartStock->value, ServiceOrderItemType::Labor->value], true)) {
                throw ValidationException::withMessages([
                    "items.{$index}.item_type" => 'Cada ítem del kit debe ser repuesto de almacén (part_stock) o mano de obra (labor).',
                ]);
            }

            $itemType = ServiceOrderItemType::from($rawType);
            $qty = $this->calculator->roundUnit((string) ($row['quantity'] ?? '0'));

            if (! $this->calculator->isPositive($qty)) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => 'La cantidad del ítem debe ser mayor a cero.',
                ]);
            }

            if ($itemType === ServiceOrderItemType::PartStock) {
                $productId = isset($row['product_id']) && is_numeric($row['product_id']) ? (int) $row['product_id'] : 0;
                $product = Product::query()->where('is_active', true)->find($productId);

                if (! $product instanceof Product) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => 'Debes seleccionar un repuesto activo del catálogo.',
                    ]);
                }

                if (! $product->is_fractional && $this->calculator->compare($qty, $this->calculator->round($qty, 0)) !== 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "El repuesto {$product->sku} no admite cantidades fraccionables.",
                    ]);
                }

                $normalized[] = [
                    'item_type' => $itemType,
                    'product_id' => $product->id,
                    'service_id' => null,
                    'description' => $this->nullableTrim($row['description'] ?? null),
                    'quantity' => $qty,
                ];
            } else {
                $serviceId = isset($row['service_id']) && is_numeric($row['service_id']) ? (int) $row['service_id'] : 0;
                $service = Service::query()->where('is_active', true)->find($serviceId);

                if (! $service instanceof Service) {
                    throw ValidationException::withMessages([
                        "items.{$index}.service_id" => 'Debes seleccionar un servicio activo del catálogo.',
                    ]);
                }

                $normalized[] = [
                    'item_type' => $itemType,
                    'product_id' => null,
                    'service_id' => $service->id,
                    'description' => $this->nullableTrim($row['description'] ?? null),
                    'quantity' => $qty,
                ];
            }
        }

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'items' => 'El kit de mantenimiento debe incluir al menos un ítem válido.',
            ]);
        }

        return $normalized;
    }

    /**
     * @return list<string>
     */
    private function normalizeModels(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $models = [];
        foreach ($raw as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $models[] = trim($entry);
            }
        }

        return array_values(array_unique($models));
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
