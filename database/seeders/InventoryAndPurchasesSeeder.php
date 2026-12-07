<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CurrencyCode;
use App\Enums\PaymentCondition;
use App\Enums\PurchaseDocumentType;
use App\Enums\TaxAffectation;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Database\Seeder;

/**
 * Idempotent initial purchases and branch stock seeder routed through PurchaseService & InventoryService
 * so every seeded branch starts 100% reconciled against immutable Kardex (CA-05-04).
 */
final class InventoryAndPurchasesSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->role(UserRole::GeneralAdmin->value)->first();
        $branchMain = Branch::query()->where('code', 'SUC-01')->first();
        $branchNorth = Branch::query()->where('code', 'SUC-02')->first();
        $supplierMain = Supplier::query()->where('ruc', '20604512892')->first();
        $supplierAlt = Supplier::query()->where('ruc', '20518934229')->first();

        if (
            ! $admin instanceof User
            || ! $branchMain instanceof Branch
            || ! $supplierMain instanceof Supplier
        ) {
            return;
        }

        $purchaseService = app(PurchaseService::class);
        $products = Product::query()->get()->keyBy('sku');

        // 1. Seed initial purchase in SUC-01 (includes 1 item below min_stock to surface low-stock alert)
        $mainExists = Purchase::query()
            ->withoutBranchScope()
            ->where('branch_id', $branchMain->id)
            ->where('supplier_id', $supplierMain->id)
            ->where('document_series', 'F001')
            ->where('document_number', '00001001')
            ->exists();

        if (
            ! $mainExists
            && $products->has('BAJ-ACE-20W50')
            && $products->has('BAJ-EMB-TOR4T')
            && $products->has('ALT-ZAP-FRN01')
            && $products->has('BAJ-BUJ-DTSI1')
        ) {
            $purchaseService->create($admin, [
                'supplier_id' => $supplierMain->id,
                'document_type' => PurchaseDocumentType::Factura->value,
                'document_series' => 'F001',
                'document_number' => '00001001',
                'currency_code' => CurrencyCode::Pen->value,
                'exchange_rate' => '1.0000',
                'issued_at' => now()->subDays(5)->toDateString(),
                'received_at' => now()->subDays(5)->toDateTimeString(),
                'payment_condition' => PaymentCondition::Cash->value,
                'is_tax_credit_eligible' => true,
                'notes' => 'Abastecimiento inicial de repuestos originales Bajaj Sede Principal.',
                'items' => [
                    [
                        'product_id' => $products->get('BAJ-ACE-20W50')?->id,
                        'quantity' => '24.0000',
                        'unit_cost' => '18.5000',
                        'tax_affectation' => TaxAffectation::Taxed->value,
                    ],
                    [
                        'product_id' => $products->get('BAJ-EMB-TOR4T')?->id,
                        'quantity' => '3.0000',
                        'unit_cost' => '56.0000',
                        'tax_affectation' => TaxAffectation::Taxed->value,
                    ],
                    [
                        'product_id' => $products->get('ALT-ZAP-FRN01')?->id,
                        'quantity' => '12.0000',
                        'unit_cost' => '17.5000',
                        'tax_affectation' => TaxAffectation::Taxed->value,
                    ],
                    [
                        'product_id' => $products->get('BAJ-BUJ-DTSI1')?->id,
                        'quantity' => '20.0000',
                        'unit_cost' => '9.2000',
                        'tax_affectation' => TaxAffectation::Taxed->value,
                    ],
                ],
            ], $branchMain->id);

            $bins = [
                'BAJ-ACE-20W50' => 'A1-LUB',
                'BAJ-EMB-TOR4T' => 'B1-MOT',
                'ALT-ZAP-FRN01' => 'C2-FRN',
                'BAJ-BUJ-DTSI1' => 'D1-ELE',
            ];

            foreach ($bins as $sku => $bin) {
                $productId = $products->get($sku)?->id;
                if ($productId !== null) {
                    BranchStock::query()
                        ->withoutBranchScope()
                        ->where('branch_id', $branchMain->id)
                        ->where('product_id', $productId)
                        ->update(['bin_location' => $bin]);
                }
            }
        }

        // 2. Seed initial purchase in SUC-02 (independent stock & CPP)
        if ($branchNorth instanceof Branch && $supplierAlt instanceof Supplier) {
            $northExists = Purchase::query()
                ->withoutBranchScope()
                ->where('branch_id', $branchNorth->id)
                ->where('supplier_id', $supplierAlt->id)
                ->where('document_series', 'F002')
                ->where('document_number', '00002001')
                ->exists();

            if (! $northExists && $products->has('BAJ-ACE-20W50') && $products->has('BAJ-CAB-ACE01')) {
                $purchaseService->create($admin, [
                    'supplier_id' => $supplierAlt->id,
                    'document_type' => PurchaseDocumentType::Factura->value,
                    'document_series' => 'F002',
                    'document_number' => '00002001',
                    'currency_code' => CurrencyCode::Pen->value,
                    'exchange_rate' => '1.0000',
                    'issued_at' => now()->subDays(3)->toDateString(),
                    'received_at' => now()->subDays(3)->toDateTimeString(),
                    'payment_condition' => PaymentCondition::Credit->value,
                    'due_date' => now()->addDays(27)->toDateString(),
                    'is_tax_credit_eligible' => true,
                    'notes' => 'Abastecimiento inicial Sede Norte.',
                    'items' => [
                        [
                            'product_id' => $products->get('BAJ-ACE-20W50')?->id,
                            'quantity' => '15.0000',
                            'unit_cost' => '19.0000',
                            'tax_affectation' => TaxAffectation::Taxed->value,
                        ],
                        [
                            'product_id' => $products->get('BAJ-CAB-ACE01')?->id,
                            'quantity' => '8.0000',
                            'unit_cost' => '14.2000',
                            'tax_affectation' => TaxAffectation::Taxed->value,
                        ],
                    ],
                ], $branchNorth->id);
            }
        }
    }
}
