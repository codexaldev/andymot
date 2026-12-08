<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ServiceOrderItemType;
use App\Enums\ServiceOrderServiceType;
use App\Models\MaintenanceKit;
use App\Models\MaintenanceKitItem;
use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Idempotent seeder for shared Bajaj 3-wheel maintenance kits (Phase 07).
 */
final class MaintenanceKitSeeder extends Seeder
{
    public function run(): void
    {
        $products = Product::query()
            ->whereIn('sku', ['BAJ-ACE-20W50', 'BAJ-BUJ-DTSI1', 'ALT-ZAP-FRN01', 'BAJ-EMB-TOR4T', 'BAJ-CAB-ACE01'])
            ->get()
            ->keyBy('sku');

        $services = Service::query()
            ->whereIn('code', ['SRV-MANT-5K', 'SRV-FREN-01', 'SRV-ACEI-01'])
            ->get()
            ->keyBy('code');

        $kits = [
            'KIT-MANT-5K' => [
                'name' => 'Kit Mantenimiento Preventivo 5,000 km Bajaj 4T',
                'description' => 'Combo completo de cambio de aceite 4T, bujía DTS-i y mano de obra de mantenimiento preventivo.',
                'service_type' => ServiceOrderServiceType::Preventive,
                'compatible_models' => ['Torito RE 4T', 'Torito Crom', 'Maxima Z', 'Maxima C'],
                'recommended_interval_km' => 5000,
                'estimated_minutes' => 60,
                'items' => [
                    ['type' => ServiceOrderItemType::PartStock, 'sku' => 'BAJ-ACE-20W50', 'quantity' => '1.5000'],
                    ['type' => ServiceOrderItemType::PartStock, 'sku' => 'BAJ-BUJ-DTSI1', 'quantity' => '1.0000'],
                    ['type' => ServiceOrderItemType::Labor, 'service_code' => 'SRV-MANT-5K', 'quantity' => '1.0000'],
                ],
            ],
            'KIT-FRENOS-3R' => [
                'name' => 'Kit Servicio Integral de Frenos 3 Ruedas',
                'description' => 'Juego de zapatas traseras reforzadas más limpieza, purga y regulación de frenos.',
                'service_type' => ServiceOrderServiceType::Corrective,
                'compatible_models' => ['Torito RE 4T', 'Torito RE 2T', 'Torito Crom'],
                'recommended_interval_km' => 10000,
                'estimated_minutes' => 50,
                'items' => [
                    ['type' => ServiceOrderItemType::PartStock, 'sku' => 'ALT-ZAP-FRN01', 'quantity' => '1.0000'],
                    ['type' => ServiceOrderItemType::Labor, 'service_code' => 'SRV-FREN-01', 'quantity' => '1.0000'],
                ],
            ],
            'KIT-EMBRAGUE-4T' => [
                'name' => 'Kit Cambio de Embrague + Aceite Torito 4T',
                'description' => 'Discos de embrague originales Bajaj, renovación de aceite 20W50 y calibración.',
                'service_type' => ServiceOrderServiceType::Corrective,
                'compatible_models' => ['Torito RE 4T', 'Torito Crom'],
                'recommended_interval_km' => 20000,
                'estimated_minutes' => 90,
                'items' => [
                    ['type' => ServiceOrderItemType::PartStock, 'sku' => 'BAJ-EMB-TOR4T', 'quantity' => '1.0000'],
                    ['type' => ServiceOrderItemType::PartStock, 'sku' => 'BAJ-ACE-20W50', 'quantity' => '1.0000'],
                    ['type' => ServiceOrderItemType::Labor, 'service_code' => 'SRV-ACEI-01', 'quantity' => '1.0000'],
                ],
            ],
        ];

        foreach ($kits as $code => $definition) {
            $kit = MaintenanceKit::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'service_type' => $definition['service_type'],
                    'compatible_models' => $definition['compatible_models'],
                    'recommended_interval_km' => $definition['recommended_interval_km'],
                    'estimated_minutes' => $definition['estimated_minutes'],
                    'is_active' => true,
                ],
            );

            if ($kit->items()->exists()) {
                continue;
            }

            foreach ($definition['items'] as $index => $line) {
                if ($line['type'] === ServiceOrderItemType::PartStock) {
                    $product = $products->get($line['sku']);
                    if (! $product instanceof Product) {
                        continue;
                    }

                    MaintenanceKitItem::query()->create([
                        'maintenance_kit_id' => $kit->id,
                        'item_type' => ServiceOrderItemType::PartStock,
                        'product_id' => $product->id,
                        'service_id' => null,
                        'description' => null,
                        'quantity' => $line['quantity'],
                        'sort_order' => $index + 1,
                    ]);
                } else {
                    $service = $services->get($line['service_code']);
                    if (! $service instanceof Service) {
                        continue;
                    }

                    MaintenanceKitItem::query()->create([
                        'maintenance_kit_id' => $kit->id,
                        'item_type' => ServiceOrderItemType::Labor,
                        'product_id' => null,
                        'service_id' => $service->id,
                        'description' => null,
                        'quantity' => $line['quantity'],
                        'sort_order' => $index + 1,
                    ]);
                }
            }
        }
    }
}
