<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BranchProductPrice;
use App\Models\BranchServicePrice;
use App\Models\Product;
use App\Models\Service;
use App\Support\Math\DecimalCalculator;

/**
 * Resolves effective branch-level prices with catalog base fallback (CA-04-03)
 * and computes gross margins using exact decimal arithmetic (R-FIN-01).
 */
final readonly class CatalogPriceResolver
{
    public function __construct(
        private DecimalCalculator $calculator,
    ) {}

    /**
     * @return array{
     *     effective_price: string,
     *     base_price: string,
     *     branch_override_price: ?string,
     *     is_overridden: bool
     * }
     */
    public function resolveProductPrice(Product $product, ?int $branchId = null): array
    {
        $basePrice = $this->calculator->roundUnit($product->base_sale_price);
        $overridePrice = null;

        if ($branchId !== null) {
            if ($product->relationLoaded('branchPrices')) {
                $match = $product->branchPrices->firstWhere('branch_id', $branchId);
                if ($match instanceof BranchProductPrice) {
                    $overridePrice = $this->calculator->roundUnit($match->sale_price);
                }
            } else {
                $match = BranchProductPrice::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('product_id', $product->id)
                    ->first();

                if ($match instanceof BranchProductPrice) {
                    $overridePrice = $this->calculator->roundUnit($match->sale_price);
                }
            }
        }

        return [
            'effective_price' => $overridePrice ?? $basePrice,
            'base_price' => $basePrice,
            'branch_override_price' => $overridePrice,
            'is_overridden' => $overridePrice !== null,
        ];
    }

    /**
     * @return array{
     *     effective_price: string,
     *     base_price: string,
     *     branch_override_price: ?string,
     *     is_overridden: bool
     * }
     */
    public function resolveServicePrice(Service $service, ?int $branchId = null): array
    {
        $basePrice = $this->calculator->roundUnit($service->base_price);
        $overridePrice = null;

        if ($branchId !== null) {
            if ($service->relationLoaded('branchPrices')) {
                $match = $service->branchPrices->firstWhere('branch_id', $branchId);
                if ($match instanceof BranchServicePrice) {
                    $overridePrice = $this->calculator->roundUnit($match->price);
                }
            } else {
                $match = BranchServicePrice::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branchId)
                    ->where('service_id', $service->id)
                    ->first();

                if ($match instanceof BranchServicePrice) {
                    $overridePrice = $this->calculator->roundUnit($match->price);
                }
            }
        }

        return [
            'effective_price' => $overridePrice ?? $basePrice,
            'base_price' => $basePrice,
            'branch_override_price' => $overridePrice,
            'is_overridden' => $overridePrice !== null,
        ];
    }

    /**
     * Calculates gross margin amount (4 decimals) and gross margin percentage (2 decimals)
     * strictly for roles permitted to view costs (R-RBAC-03 / CA-04-01).
     *
     * @return array{margin_amount: string, margin_percent: ?string}
     */
    public function calculateMargin(string $effectiveSalePrice, string $costPrice): array
    {
        $sale = $this->calculator->roundUnit($effectiveSalePrice);
        $cost = $this->calculator->roundUnit($costPrice);
        $marginAmount = $this->calculator->subtract($sale, $cost, DecimalCalculator::SCALE_UNIT);

        if ($this->calculator->isZero($sale) || $this->calculator->isNegative($sale)) {
            return [
                'margin_amount' => $marginAmount,
                'margin_percent' => null,
            ];
        }

        $ratio = $this->calculator->divide($marginAmount, $sale, 6);
        $percent = $this->calculator->multiply($ratio, '100', DecimalCalculator::SCALE_TOTAL);

        return [
            'margin_amount' => $marginAmount,
            'margin_percent' => $percent,
        ];
    }
}
