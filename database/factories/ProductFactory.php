<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProductOrigin;
use App\Enums\SunatUnitCode;
use App\Enums\TaxAffectation;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_category_id' => ProductCategory::factory(),
            'sku' => 'SKU-'.strtoupper(fake()->unique()->bothify('??####')),
            'barcode' => fake()->unique()->numerify('775########'),
            'bajaj_oem_code' => strtoupper(fake()->bothify('??######')),
            'name' => 'Repuesto Bajaj '.fake()->sentence(3),
            'description' => fake()->sentence(),
            'origin' => ProductOrigin::Original,
            'compatible_models' => ['Torito RE 4T', 'Maxima Z'],
            'sunat_unit_code' => SunatUnitCode::Niu,
            'is_fractional' => false,
            'tax_affectation' => TaxAffectation::Taxed,
            'base_sale_price' => '45.0000',
            'cost_price' => '28.5000',
            'minimum_stock' => '5.0000',
            'is_active' => true,
        ];
    }
}
