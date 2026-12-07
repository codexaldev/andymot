<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ServiceCategory;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\BranchServicePrice;
use App\Models\Service;
use App\Models\User;
use App\Support\Branch\BranchContext;
use App\Support\Math\DecimalCalculator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ServiceCatalogService
{
    public function __construct(
        private BranchContext $branchContext,
        private DecimalCalculator $calculator,
        private CatalogPriceResolver $priceResolver,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Service>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $branchId = $this->branchContext->branchId();

        $query = Service::query()
            ->with([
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

        $category = $filters['category'] ?? null;
        if (is_string($category) && in_array($category, ServiceCategory::values(), true)) {
            $query->where('category', $category);
        }

        $taxAffectation = $filters['tax_affectation'] ?? null;
        if (is_string($taxAffectation) && in_array($taxAffectation, TaxAffectation::values(), true)) {
            $query->where('tax_affectation', $taxAffectation);
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('code', 'like', $term)
                    ->orWhere('name', 'like', $term);
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @return array{
     *     id: int,
     *     code: string,
     *     name: string,
     *     category: string,
     *     description: string,
     *     sunat_unit_code: string,
     *     tax_affectation: string,
     *     base_price: string,
     *     branch_override_price: ?string,
     *     effective_price: string,
     *     is_branch_price_overridden: bool,
     *     estimated_minutes: int,
     *     applies_detraction: bool,
     *     is_active: bool
     * }
     */
    public function formatForResponse(Service $service, ?int $branchId): array
    {
        $pricing = $this->priceResolver->resolveServicePrice($service, $branchId);

        return [
            'id' => $service->id,
            'code' => $service->code,
            'name' => $service->name,
            'category' => $service->category->value,
            'description' => $service->description ?? '',
            'sunat_unit_code' => $service->sunat_unit_code->value,
            'tax_affectation' => $service->tax_affectation->value,
            'base_price' => $pricing['base_price'],
            'branch_override_price' => $pricing['branch_override_price'],
            'effective_price' => $pricing['effective_price'],
            'is_branch_price_overridden' => $pricing['is_overridden'],
            'estimated_minutes' => $service->estimated_minutes,
            'applies_detraction' => $service->applies_detraction,
            'is_active' => $service->is_active,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Service
    {
        $unitCode = SunatUnitCode::from((string) ($data['sunat_unit_code'] ?? SunatUnitCode::Zz->value));
        if (! $unitCode->isForService()) {
            throw ValidationException::withMessages([
                'sunat_unit_code' => 'Los servicios deben utilizar obligatoriamente el código SUNAT ZZ.',
            ]);
        }

        return DB::transaction(function () use ($data, $unitCode): Service {
            return Service::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'category' => ServiceCategory::from((string) $data['category']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'sunat_unit_code' => $unitCode,
                'tax_affectation' => TaxAffectation::from((string) $data['tax_affectation']),
                'base_price' => $this->normalizeNonNegativeDecimal($data['base_price'] ?? '0', 'base_price'),
                'estimated_minutes' => max(1, (int) ($data['estimated_minutes'] ?? 30)),
                'applies_detraction' => (bool) ($data['applies_detraction'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Service $service, array $data): Service
    {
        $unitCode = SunatUnitCode::from((string) ($data['sunat_unit_code'] ?? $service->sunat_unit_code->value));
        if (! $unitCode->isForService()) {
            throw ValidationException::withMessages([
                'sunat_unit_code' => 'Los servicios deben utilizar obligatoriamente el código SUNAT ZZ.',
            ]);
        }

        return DB::transaction(function () use ($service, $data, $unitCode): Service {
            $service->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'category' => ServiceCategory::from((string) $data['category']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'sunat_unit_code' => $unitCode,
                'tax_affectation' => TaxAffectation::from((string) $data['tax_affectation']),
                'base_price' => $this->normalizeNonNegativeDecimal($data['base_price'] ?? $service->base_price, 'base_price'),
                'estimated_minutes' => max(1, (int) ($data['estimated_minutes'] ?? $service->estimated_minutes)),
                'applies_detraction' => (bool) ($data['applies_detraction'] ?? $service->applies_detraction),
                'is_active' => (bool) ($data['is_active'] ?? $service->is_active),
            ]);
            $service->save();

            return $service->refresh();
        });
    }

    /**
     * Creates or updates an audited branch-level service price override (CA-04-03).
     */
    public function upsertBranchPrice(User $actor, Service $service, string $price): BranchServicePrice
    {
        $branchId = $this->branchContext->requireBranchId();
        $normalizedPrice = $this->normalizeNonNegativeDecimal($price, 'price');

        return DB::transaction(function () use ($actor, $branchId, $service, $normalizedPrice): BranchServicePrice {
            $existing = BranchServicePrice::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('service_id', $service->id)
                ->lockForUpdate()
                ->first();

            $previousPrice = $existing instanceof BranchServicePrice
                ? $this->calculator->roundUnit($existing->price)
                : null;

            if ($existing instanceof BranchServicePrice) {
                $existing->fill([
                    'price' => $normalizedPrice,
                    'updated_by' => $actor->id,
                ]);
                $existing->save();
                $record = $existing->refresh();
            } else {
                $record = BranchServicePrice::query()->create([
                    'branch_id' => $branchId,
                    'service_id' => $service->id,
                    'price' => $normalizedPrice,
                    'updated_by' => $actor->id,
                ]);
            }

            $this->auditLogger->log(
                logName: 'catalog',
                event: 'branch_service_price_updated',
                description: "Precio por sucursal actualizado para el servicio {$service->code}.",
                subject: $service,
                causer: $actor,
                properties: [
                    'service_id' => $service->id,
                    'code' => $service->code,
                    'branch_id' => $branchId,
                    'base_price' => $this->calculator->roundUnit($service->base_price),
                    'previous_override_price' => $previousPrice,
                    'new_override_price' => $normalizedPrice,
                ],
                branchId: $branchId,
            );

            return $record;
        });
    }

    public function removeBranchPrice(User $actor, Service $service): void
    {
        $branchId = $this->branchContext->requireBranchId();

        DB::transaction(function () use ($actor, $branchId, $service): void {
            $existing = BranchServicePrice::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchId)
                ->where('service_id', $service->id)
                ->lockForUpdate()
                ->first();

            if (! $existing instanceof BranchServicePrice) {
                return;
            }

            $previousPrice = $this->calculator->roundUnit($existing->price);
            $existing->delete();

            $this->auditLogger->log(
                logName: 'catalog',
                event: 'branch_service_price_removed',
                description: "Sobrescritura de precio eliminada para el servicio {$service->code}; vuelve al precio base.",
                subject: $service,
                causer: $actor,
                properties: [
                    'service_id' => $service->id,
                    'code' => $service->code,
                    'branch_id' => $branchId,
                    'previous_override_price' => $previousPrice,
                    'base_price' => $this->calculator->roundUnit($service->base_price),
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
                $field => 'El precio no puede ser negativo.',
            ]);
        }

        return $rounded;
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
