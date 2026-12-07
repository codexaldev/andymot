<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\DocumentSeriesType;
use App\Enums\ProductOrigin;
use App\Enums\ServiceCategory;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\Branch;
use App\Models\BranchProductPrice;
use App\Models\BranchServicePrice;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Service;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

/**
 * Idempotent Peruvian Bajaj 3-wheel catalog, suppliers, branch overrides, and document series seeder.
 */
final class CatalogAndSeriesSeeder extends Seeder
{
    public function run(): void
    {
        $categories = $this->seedCategories();
        $products = $this->seedProducts($categories);
        $services = $this->seedServices();
        $this->seedSuppliers();
        $this->seedBranchPriceOverrides($products, $services);
        $this->seedDocumentSeries();
    }

    /**
     * @return array<string, ProductCategory>
     */
    private function seedCategories(): array
    {
        $definitions = [
            'motor-transmision' => [
                'name' => 'Motor y transmisión',
                'description' => 'Componentes de embrague, pistones, anillos, empaques y transmisión Bajaj.',
            ],
            'frenos-suspension' => [
                'name' => 'Frenos y suspensión',
                'description' => 'Zapatas, bombas de freno, amortiguadores y bocinas de 3 ruedas.',
            ],
            'sistema-electrico' => [
                'name' => 'Sistema eléctrico',
                'description' => 'Bujías, bobinas, reguladores, cables y luces para Torito y Maxima.',
            ],
            'lubricantes-filtros' => [
                'name' => 'Lubricantes y filtros',
                'description' => 'Aceites de motor 4T/2T, grasa, filtros de aire y aceite.',
            ],
            'carroceria-cables' => [
                'name' => 'Carrocería y cables',
                'description' => 'Cables de acelerador, embrague, cambios y accesorios de cabina.',
            ],
        ];

        $seeded = [];
        foreach ($definitions as $slug => $data) {
            $seeded[$slug] = ProductCategory::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'is_active' => true,
                ],
            );
        }

        return $seeded;
    }

    /**
     * @param  array<string, ProductCategory>  $categories
     * @return array<string, Product>
     */
    private function seedProducts(array $categories): array
    {
        $definitions = [
            'BAJ-ACE-20W50' => [
                'category' => 'lubricantes-filtros',
                'barcode' => '7750100200501',
                'bajaj_oem_code' => '36001058',
                'name' => 'Aceite Bajaj DTS-i 20W50 4T (Litro)',
                'description' => 'Lubricante mineral especificado para motores Bajaj 4T de 3 ruedas.',
                'origin' => ProductOrigin::Original,
                'compatible_models' => ['Torito RE 4T', 'Torito Crom', 'Maxima Z', 'Maxima C'],
                'sunat_unit_code' => SunatUnitCode::Ltr,
                'is_fractional' => true,
                'tax_affectation' => TaxAffectation::Taxed,
                'base_sale_price' => '28.0000',
                'cost_price' => '18.5000',
                'minimum_stock' => '12.0000',
            ],
            'BAJ-EMB-TOR4T' => [
                'category' => 'motor-transmision',
                'barcode' => '7750100200502',
                'bajaj_oem_code' => 'AA101437',
                'name' => 'Kit de discos de embrague Bajaj Torito 4T',
                'description' => 'Juego completo de discos de fricción originales para caja 4T.',
                'origin' => ProductOrigin::Original,
                'compatible_models' => ['Torito RE 4T', 'Torito Crom'],
                'sunat_unit_code' => SunatUnitCode::Niu,
                'is_fractional' => false,
                'tax_affectation' => TaxAffectation::Taxed,
                'base_sale_price' => '85.0000',
                'cost_price' => '56.0000',
                'minimum_stock' => '4.0000',
            ],
            'ALT-ZAP-FRN01' => [
                'category' => 'frenos-suspension',
                'barcode' => '7750100200503',
                'bajaj_oem_code' => '24151068',
                'name' => 'Juego de zapatas de freno trasero Torito RE',
                'description' => 'Zapatas alternativas reforzadas de alta durabilidad.',
                'origin' => ProductOrigin::Alternative,
                'compatible_models' => ['Torito RE 4T', 'Torito RE 2T', 'Torito Crom'],
                'sunat_unit_code' => SunatUnitCode::Niu,
                'is_fractional' => false,
                'tax_affectation' => TaxAffectation::Taxed,
                'base_sale_price' => '32.0000',
                'cost_price' => '17.5000',
                'minimum_stock' => '8.0000',
            ],
            'BAJ-CAB-ACE01' => [
                'category' => 'carroceria-cables',
                'barcode' => '7750100200504',
                'bajaj_oem_code' => 'AZ161215',
                'name' => 'Cable de acelerador completo Torito RE 4T',
                'description' => 'Funda y cable acerado original listo para instalar.',
                'origin' => ProductOrigin::Original,
                'compatible_models' => ['Torito RE 4T', 'Maxima Z'],
                'sunat_unit_code' => SunatUnitCode::Niu,
                'is_fractional' => false,
                'tax_affectation' => TaxAffectation::Taxed,
                'base_sale_price' => '24.5000',
                'cost_price' => '14.2000',
                'minimum_stock' => '6.0000',
            ],
            'BAJ-BUJ-DTSI1' => [
                'category' => 'sistema-electrico',
                'barcode' => '7750100200505',
                'bajaj_oem_code' => 'DD111018',
                'name' => 'Bujía original Bajaj DTS-i 3 ruedas',
                'description' => 'Bujía de encendido calibrada para mototaxis Bajaj.',
                'origin' => ProductOrigin::Original,
                'compatible_models' => ['Torito RE 4T', 'Torito Crom', 'Maxima Z', 'Maxima C'],
                'sunat_unit_code' => SunatUnitCode::Niu,
                'is_fractional' => false,
                'tax_affectation' => TaxAffectation::Taxed,
                'base_sale_price' => '16.0000',
                'cost_price' => '9.2000',
                'minimum_stock' => '15.0000',
            ],
            'ALT-CBL-14AWG' => [
                'category' => 'sistema-electrico',
                'barcode' => null,
                'bajaj_oem_code' => null,
                'name' => 'Cable eléctrico automotriz 14 AWG (Metro)',
                'description' => 'Cable de cobre automotriz para reparaciones de ramal eléctrico.',
                'origin' => ProductOrigin::Alternative,
                'compatible_models' => ['Torito RE 4T', 'Torito RE 2T', 'Maxima Z', 'Maxima C'],
                'sunat_unit_code' => SunatUnitCode::Mtr,
                'is_fractional' => true,
                'tax_affectation' => TaxAffectation::Taxed,
                'base_sale_price' => '3.5000',
                'cost_price' => '1.8000',
                'minimum_stock' => '20.0000',
            ],
        ];

        $seeded = [];
        foreach ($definitions as $sku => $data) {
            $seeded[$sku] = Product::query()->firstOrCreate(
                ['sku' => $sku],
                [
                    'product_category_id' => $categories[$data['category']]->id,
                    'barcode' => $data['barcode'],
                    'bajaj_oem_code' => $data['bajaj_oem_code'],
                    'name' => $data['name'],
                    'description' => $data['description'],
                    'origin' => $data['origin'],
                    'compatible_models' => $data['compatible_models'],
                    'sunat_unit_code' => $data['sunat_unit_code'],
                    'is_fractional' => $data['is_fractional'],
                    'tax_affectation' => $data['tax_affectation'],
                    'base_sale_price' => $data['base_sale_price'],
                    'cost_price' => $data['cost_price'],
                    'minimum_stock' => $data['minimum_stock'],
                    'is_active' => true,
                ],
            );
        }

        return $seeded;
    }

    /**
     * @return array<string, Service>
     */
    private function seedServices(): array
    {
        $definitions = [
            'SRV-MANT-5K' => [
                'name' => 'Mantenimiento preventivo 5,000 km Bajaj 3R',
                'category' => ServiceCategory::Maintenance,
                'description' => 'Cambio de aceite, limpieza de filtros, regulación de frenos, bujía y revisión de luces.',
                'tax_affectation' => TaxAffectation::Taxed,
                'base_price' => '45.0000',
                'estimated_minutes' => 60,
                'applies_detraction' => false,
            ],
            'SRV-ACEI-01' => [
                'name' => 'Cambio de aceite y calibración de válvulas',
                'category' => ServiceCategory::Maintenance,
                'description' => 'Drenaje de aceite, reposición y calibración de luz de válvulas.',
                'tax_affectation' => TaxAffectation::Taxed,
                'base_price' => '25.0000',
                'estimated_minutes' => 30,
                'applies_detraction' => false,
            ],
            'SRV-FREN-01' => [
                'name' => 'Mantenimiento integral de frenos 3 ruedas',
                'category' => ServiceCategory::BrakesSuspension,
                'description' => 'Limpieza de tambores, purga de líquido y regulación de zapatas.',
                'tax_affectation' => TaxAffectation::Taxed,
                'base_price' => '40.0000',
                'estimated_minutes' => 45,
                'applies_detraction' => false,
            ],
            'SRV-GAS-01' => [
                'name' => 'Diagnóstico y afinamiento de sistema GLP / GNV',
                'category' => ServiceCategory::ConversionGas,
                'description' => 'Revisión de reductor, fugas, mezclador y calibración de ralentí.',
                'tax_affectation' => TaxAffectation::Taxed,
                'base_price' => '60.0000',
                'estimated_minutes' => 60,
                'applies_detraction' => false,
            ],
            'SRV-MOT-OVH' => [
                'name' => 'Reparación general de motor (Overhaul Torito 4T)',
                'category' => ServiceCategory::Engine,
                'description' => 'Desarmado completo de motor, cambio de anillos/pistón, rectificado y asentamiento.',
                'tax_affectation' => TaxAffectation::Taxed,
                'base_price' => '350.0000',
                'estimated_minutes' => 360,
                'applies_detraction' => true,
            ],
        ];

        $seeded = [];
        foreach ($definitions as $code => $data) {
            $seeded[$code] = Service::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $data['name'],
                    'category' => $data['category'],
                    'description' => $data['description'],
                    'sunat_unit_code' => SunatUnitCode::Zz,
                    'tax_affectation' => $data['tax_affectation'],
                    'base_price' => $data['base_price'],
                    'estimated_minutes' => $data['estimated_minutes'],
                    'applies_detraction' => $data['applies_detraction'],
                    'is_active' => true,
                ],
            );
        }

        return $seeded;
    }

    private function seedSuppliers(): void
    {
        Supplier::query()->firstOrCreate(
            ['ruc' => '20604512892'],
            [
                'business_name' => 'Importadora Nacional de Repuestos Bajaj S.A.C.',
                'trade_name' => 'Repuestos Bajaj Perú',
                'contact_name' => 'Martín Salas Herrera',
                'phone' => '+51981223344',
                'email' => 'ventas@repuestosbajaj.ejemplo.pe',
                'address' => 'Av. México 1420, La Victoria, Lima',
                'notes' => 'Distribuidor mayorista de repuestos OEM originales Bajaj.',
                'is_active' => true,
            ],
        );

        Supplier::query()->firstOrCreate(
            ['ruc' => '20518934229'],
            [
                'business_name' => 'Distribuidora Andina de Lubricantes y Frenos E.I.R.L.',
                'trade_name' => 'LubriAndina',
                'contact_name' => 'Patricia Córdova Vega',
                'phone' => '+51977445566',
                'email' => 'pedidos@lubriandina.ejemplo.pe',
                'address' => 'Av. Tomás Valle 890, San Martín de Porres, Lima',
                'notes' => 'Aceites 4T/2T, filtros y repuestos alternativos certificados.',
                'is_active' => true,
            ],
        );
    }

    /**
     * @param  array<string, Product>  $products
     * @param  array<string, Service>  $services
     */
    private function seedBranchPriceOverrides(array $products, array $services): void
    {
        $secondBranch = Branch::query()->where('code', 'SUC-02')->first();
        if (! $secondBranch instanceof Branch) {
            return;
        }

        if (isset($products['BAJ-ACE-20W50'])) {
            BranchProductPrice::query()->withoutBranchScope()->firstOrCreate(
                [
                    'branch_id' => $secondBranch->id,
                    'product_id' => $products['BAJ-ACE-20W50']->id,
                ],
                [
                    'sale_price' => '30.0000',
                    'updated_by' => null,
                ],
            );
        }

        if (isset($services['SRV-MANT-5K'])) {
            BranchServicePrice::query()->withoutBranchScope()->firstOrCreate(
                [
                    'branch_id' => $secondBranch->id,
                    'service_id' => $services['SRV-MANT-5K']->id,
                ],
                [
                    'price' => '50.0000',
                    'updated_by' => null,
                ],
            );
        }
    }

    private function seedDocumentSeries(): void
    {
        $branches = Branch::query()
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->get();

        foreach ($branches as $index => $branch) {
            $branchNumber = $index + 1;

            foreach (DocumentSeriesType::cases() as $documentType) {
                $seriesCode = $documentType->defaultSeriesForBranchIndex($branchNumber);

                $alreadyExistsForBranchType = DocumentSeries::query()
                    ->withoutBranchScope()
                    ->where('branch_id', $branch->id)
                    ->where('document_type', $documentType->value)
                    ->exists();

                if ($alreadyExistsForBranchType) {
                    continue;
                }

                DocumentSeries::query()->withoutBranchScope()->firstOrCreate(
                    ['series' => $seriesCode],
                    [
                        'branch_id' => $branch->id,
                        'document_type' => $documentType,
                        'current_number' => 0,
                        'padding_length' => 8,
                        'is_default' => true,
                        'is_active' => true,
                    ],
                );
            }
        }
    }
}
