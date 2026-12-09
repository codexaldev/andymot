<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductOrigin;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\BranchProductPrice;
use App\Models\Product;
use App\Models\User;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ProductService
{
    public function __construct(
        private BranchContext $branchContext,
        private DecimalCalculator $calculator,
        private CatalogPriceResolver $priceResolver,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $branchId = $this->branchContext->branchId();

        $query = Product::query()
            ->with([
                'category',
                'branchPrices' => static function ($relation) use ($branchId): void {
                    if ($branchId !== null) {
                        $relation->withoutBranchScope()->where('branch_id', $branchId);
                    } else {
                        $relation->withoutBranchScope()->whereRaw('1 = 0');
                    }
                },
            ])
            ->orderByDesc('is_active')
            ->orderBy('name');

        $categoryId = $filters['category_id'] ?? null;
        if (is_numeric($categoryId) && (int) $categoryId > 0) {
            $query->where('product_category_id', (int) $categoryId);
        }

        $origin = $filters['origin'] ?? null;
        if (is_string($origin) && in_array($origin, ProductOrigin::values(), true)) {
            $query->where('origin', $origin);
        }

        $taxAffectation = $filters['tax_affectation'] ?? null;
        if (is_string($taxAffectation) && in_array($taxAffectation, TaxAffectation::values(), true)) {
            $query->where('tax_affectation', $taxAffectation);
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('sku', 'like', $term)
                    ->orWhere('barcode', 'like', $term)
                    ->orWhere('bajaj_oem_code', 'like', $term)
                    ->orWhere('name', 'like', $term);
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Lightweight active-product lookup for workshop/POS search screens.
     *
     * @return Collection<int, Product>
     */
    public function lookup(string $search = '', int $limit = 20): Collection
    {
        $branchId = $this->branchContext->branchId();

        $query = Product::query()
            ->where('is_active', true)
            ->with([
                'category',
                'branchPrices' => static function ($relation) use ($branchId): void {
                    if ($branchId !== null) {
                        $relation->withoutBranchScope()->where('branch_id', $branchId);
                    } else {
                        $relation->withoutBranchScope()->whereRaw('1 = 0');
                    }
                },
            ])
            ->orderBy('name')
            ->limit(max(1, min(50, $limit)));

        $trimmed = trim($search);
        if ($trimmed !== '') {
            $term = '%'.$trimmed.'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('sku', 'like', $term)
                    ->orWhere('barcode', 'like', $term)
                    ->orWhere('bajaj_oem_code', 'like', $term)
                    ->orWhere('name', 'like', $term);
            });
        }

        return $query->get();
    }

    /**
     * Formats a product strictly omitting cost_price and margin keys when $canViewCosts is false (CA-04-01).
     *
     * @return array<string, mixed>
     */
    public function formatForResponse(Product $product, ?int $branchId, bool $canViewCosts): array
    {
        $pricing = $this->priceResolver->resolveProductPrice($product, $branchId);

        $payload = [
            'id' => $product->id,
            'product_category_id' => $product->product_category_id,
            'category_name' => $product->category?->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode ?? '',
            'bajaj_oem_code' => $product->bajaj_oem_code ?? '',
            'name' => $product->name,
            'description' => $product->description ?? '',
            'origin' => $product->origin->value,
            'compatible_models' => $product->compatible_models ?? [],
            'sunat_unit_code' => $product->sunat_unit_code->value,
            'is_fractional' => $product->is_fractional,
            'tax_affectation' => $product->tax_affectation->value,
            'base_sale_price' => $pricing['base_price'],
            'preferential_sale_price' => $this->calculator->roundUnit($product->preferential_sale_price),
            'vip_sale_price' => $this->calculator->roundUnit($product->vip_sale_price),
            'branch_override_price' => $pricing['branch_override_price'],
            'effective_sale_price' => $pricing['effective_price'],
            'is_branch_price_overridden' => $pricing['is_overridden'],
            'minimum_stock' => $this->calculator->roundUnit($product->minimum_stock),
            'is_active' => $product->is_active,
        ];

        if ($canViewCosts) {
            $costPrice = $this->calculator->roundUnit($product->cost_price);
            $margin = $this->priceResolver->calculateMargin($pricing['effective_price'], $costPrice);
            $payload['cost_price'] = $costPrice;
            $payload['margin_amount'] = $margin['margin_amount'];
            $payload['margin_percent'] = $margin['margin_percent'];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        $unitCode = SunatUnitCode::from((string) $data['sunat_unit_code']);
        if (! $unitCode->isForProduct()) {
            throw ValidationException::withMessages([
                'sunat_unit_code' => 'El código SUNAT seleccionado no corresponde a bienes físicos.',
            ]);
        }

        return DB::transaction(function () use ($data, $unitCode): Product {
            $basePrice = $this->normalizeNonNegativeDecimal($data['base_sale_price'] ?? '0', 'base_sale_price');
            $preferentialPrice = array_key_exists('preferential_sale_price', $data) && $data['preferential_sale_price'] !== null && $data['preferential_sale_price'] !== ''
                ? $this->normalizeNonNegativeDecimal($data['preferential_sale_price'], 'preferential_sale_price')
                : $basePrice;
            $vipPrice = array_key_exists('vip_sale_price', $data) && $data['vip_sale_price'] !== null && $data['vip_sale_price'] !== ''
                ? $this->normalizeNonNegativeDecimal($data['vip_sale_price'], 'vip_sale_price')
                : $preferentialPrice;

            return Product::query()->create([
                'product_category_id' => isset($data['product_category_id']) && is_numeric($data['product_category_id'])
                    ? (int) $data['product_category_id']
                    : null,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'barcode' => $this->nullableUpperTrim($data['barcode'] ?? null),
                'bajaj_oem_code' => $this->nullableUpperTrim($data['bajaj_oem_code'] ?? null),
                'name' => trim((string) $data['name']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'origin' => ProductOrigin::from((string) $data['origin']),
                'compatible_models' => $this->normalizeCompatibleModels($data['compatible_models'] ?? null),
                'sunat_unit_code' => $unitCode,
                'is_fractional' => (bool) ($data['is_fractional'] ?? false),
                'tax_affectation' => TaxAffectation::from((string) $data['tax_affectation']),
                'base_sale_price' => $basePrice,
                'preferential_sale_price' => $preferentialPrice,
                'vip_sale_price' => $vipPrice,
                'cost_price' => $this->normalizeNonNegativeDecimal($data['cost_price'] ?? '0', 'cost_price'),
                'minimum_stock' => $this->normalizeNonNegativeDecimal($data['minimum_stock'] ?? '0', 'minimum_stock'),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->load('category');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        $unitCode = SunatUnitCode::from((string) $data['sunat_unit_code']);
        if (! $unitCode->isForProduct()) {
            throw ValidationException::withMessages([
                'sunat_unit_code' => 'El código SUNAT seleccionado no corresponde a bienes físicos.',
            ]);
        }

        return DB::transaction(function () use ($product, $data, $unitCode): Product {
            $basePrice = $this->normalizeNonNegativeDecimal($data['base_sale_price'] ?? $product->base_sale_price, 'base_sale_price');
            $preferentialPrice = array_key_exists('preferential_sale_price', $data) && $data['preferential_sale_price'] !== null && $data['preferential_sale_price'] !== ''
                ? $this->normalizeNonNegativeDecimal($data['preferential_sale_price'], 'preferential_sale_price')
                : $this->calculator->roundUnit($product->preferential_sale_price);
            $vipPrice = array_key_exists('vip_sale_price', $data) && $data['vip_sale_price'] !== null && $data['vip_sale_price'] !== ''
                ? $this->normalizeNonNegativeDecimal($data['vip_sale_price'], 'vip_sale_price')
                : $this->calculator->roundUnit($product->vip_sale_price);

            $product->fill([
                'product_category_id' => isset($data['product_category_id']) && is_numeric($data['product_category_id'])
                    ? (int) $data['product_category_id']
                    : null,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'barcode' => $this->nullableUpperTrim($data['barcode'] ?? null),
                'bajaj_oem_code' => $this->nullableUpperTrim($data['bajaj_oem_code'] ?? null),
                'name' => trim((string) $data['name']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'origin' => ProductOrigin::from((string) $data['origin']),
                'compatible_models' => $this->normalizeCompatibleModels($data['compatible_models'] ?? null),
                'sunat_unit_code' => $unitCode,
                'is_fractional' => (bool) ($data['is_fractional'] ?? $product->is_fractional),
                'tax_affectation' => TaxAffectation::from((string) $data['tax_affectation']),
                'base_sale_price' => $basePrice,
                'preferential_sale_price' => $preferentialPrice,
                'vip_sale_price' => $vipPrice,
                'cost_price' => $this->normalizeNonNegativeDecimal($data['cost_price'] ?? $product->cost_price, 'cost_price'),
                'minimum_stock' => $this->normalizeNonNegativeDecimal($data['minimum_stock'] ?? $product->minimum_stock, 'minimum_stock'),
                'is_active' => (bool) ($data['is_active'] ?? $product->is_active),
            ]);
            $product->save();

            return $product->refresh()->load('category');
        });
    }

    /**
     * Updates the three fixed price tiers (Normal, Preferential, VIP) — restricted strictly to general_admin.
     *
     * @param  array<string, mixed>  $data
     */
    public function updatePrices(User $actor, Product $product, array $data): Product
    {
        if (! $actor->isGeneralAdmin()) {
            abort(403, 'Únicamente el Administrador puede modificar los precios de los productos.');
        }

        $normalPrice = $this->normalizeNonNegativeDecimal($data['base_sale_price'] ?? $product->base_sale_price, 'base_sale_price');
        $preferentialPrice = $this->normalizeNonNegativeDecimal($data['preferential_sale_price'] ?? $product->preferential_sale_price, 'preferential_sale_price');
        $vipPrice = $this->normalizeNonNegativeDecimal($data['vip_sale_price'] ?? $product->vip_sale_price, 'vip_sale_price');

        return DB::transaction(function () use ($actor, $product, $normalPrice, $preferentialPrice, $vipPrice): Product {
            $oldPrices = [
                'base_sale_price' => $this->calculator->roundUnit($product->base_sale_price),
                'preferential_sale_price' => $this->calculator->roundUnit($product->preferential_sale_price),
                'vip_sale_price' => $this->calculator->roundUnit($product->vip_sale_price),
            ];

            $product->update([
                'base_sale_price' => $normalPrice,
                'preferential_sale_price' => $preferentialPrice,
                'vip_sale_price' => $vipPrice,
            ]);

            $this->auditLogger->log(
                logName: 'catalog',
                event: 'product_tier_prices_updated',
                description: "Precios actualizados para {$product->sku} ({$product->name}): Normal S/ {$normalPrice}, Preferencial S/ {$preferentialPrice}, VIP S/ {$vipPrice}.",
                subject: $product,
                causer: $actor,
                properties: [
                    'old' => $oldPrices,
                    'new' => [
                        'base_sale_price' => $normalPrice,
                        'preferential_sale_price' => $preferentialPrice,
                        'vip_sale_price' => $vipPrice,
                    ],
                ],
                branchId: $this->branchContext->branchId(),
            );

            return $product->refresh()->load('category');
        });
    }

    /**
     * Creates or updates an audited branch-level sale price override for the active branch (CA-04-03).
     */
    public function upsertBranchPrice(User $actor, Product $product, string $salePrice): BranchProductPrice
    {
        $branchId = $this->branchContext->requireBranchId();
        $normalizedPrice = $this->normalizeNonNegativeDecimal($salePrice, 'sale_price');

        return DB::transaction(function () use ($actor, $branchId, $product, $normalizedPrice): BranchProductPrice {
            $existing = BranchProductPrice::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            $previousPrice = $existing instanceof BranchProductPrice
                ? $this->calculator->roundUnit($existing->sale_price)
                : null;

            if ($existing instanceof BranchProductPrice) {
                $existing->fill([
                    'sale_price' => $normalizedPrice,
                    'updated_by' => $actor->id,
                ]);
                $existing->save();
                $record = $existing->refresh();
            } else {
                $record = BranchProductPrice::query()->create([
                    'branch_id' => $branchId,
                    'product_id' => $product->id,
                    'sale_price' => $normalizedPrice,
                    'updated_by' => $actor->id,
                ]);
            }

            $this->auditLogger->log(
                logName: 'catalog',
                event: 'branch_product_price_updated',
                description: "Precio por sucursal actualizado para el producto {$product->sku}.",
                subject: $product,
                causer: $actor,
                properties: [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'branch_id' => $branchId,
                    'base_sale_price' => $this->calculator->roundUnit($product->base_sale_price),
                    'previous_override_price' => $previousPrice,
                    'new_override_price' => $normalizedPrice,
                ],
                branchId: $branchId,
            );

            return $record;
        });
    }

    /**
     * Removes a branch price override so the product falls back to catalog base_sale_price (CA-04-03).
     */
    public function removeBranchPrice(User $actor, Product $product): void
    {
        $branchId = $this->branchContext->requireBranchId();

        DB::transaction(function () use ($actor, $branchId, $product): void {
            $existing = BranchProductPrice::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if (! $existing instanceof BranchProductPrice) {
                return;
            }

            $previousPrice = $this->calculator->roundUnit($existing->sale_price);
            $existing->delete();

            $this->auditLogger->log(
                logName: 'catalog',
                event: 'branch_product_price_removed',
                description: "Sobrescritura de precio eliminada para el producto {$product->sku}; vuelve al precio base.",
                subject: $product,
                causer: $actor,
                properties: [
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'branch_id' => $branchId,
                    'previous_override_price' => $previousPrice,
                    'base_sale_price' => $this->calculator->roundUnit($product->base_sale_price),
                ],
                branchId: $branchId,
            );
        });
    }

    private function normalizeNonNegativeDecimal(mixed $rawValue, string $field): string
    {
        $stringValue = is_scalar($rawValue) && trim((string) $rawValue) !== ''
            ? trim((string) $rawValue)
            : '0';

        $rounded = $this->calculator->roundUnit($stringValue);

        if ($this->calculator->isNegative($rounded)) {
            throw ValidationException::withMessages([
                $field => 'El monto o cantidad no puede ser negativo.',
            ]);
        }

        return $rounded;
    }

    /**
     * @return list<string>
     */
    private function normalizeCompatibleModels(mixed $rawModels): array
    {
        if (! is_array($rawModels)) {
            return [];
        }

        $normalized = [];
        foreach ($rawModels as $model) {
            if (! is_string($model)) {
                continue;
            }

            $trimmed = trim($model);
            if ($trimmed !== '' && ! in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        return $normalized;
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
