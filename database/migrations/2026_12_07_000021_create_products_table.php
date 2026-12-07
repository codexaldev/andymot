<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_category_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $table->string('sku', 50)->unique();
            $table->string('barcode', 64)->nullable()->unique();
            $table->string('bajaj_oem_code', 64)->nullable();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->string('origin', 20)->default('original');
            $table->json('compatible_models')->nullable();
            $table->string('sunat_unit_code', 10);
            $table->boolean('is_fractional')->default(false);
            $table->string('tax_affectation', 20)->default('taxed');
            $table->decimal('base_sale_price', 12, 4)->default('0.0000');
            $table->decimal('cost_price', 12, 4)->default('0.0000');
            $table->decimal('minimum_stock', 12, 4)->default('0.0000');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('bajaj_oem_code');
            $table->index('origin');
            $table->index(['product_category_id', 'is_active']);
            $table->index('is_active');
        });

        DB::statement(
            "ALTER TABLE products ADD CONSTRAINT chk_products_origin CHECK (origin IN ('original', 'alternative'))",
        );

        DB::statement(
            "ALTER TABLE products ADD CONSTRAINT chk_products_sunat_unit_code CHECK (sunat_unit_code IN ('NIU', 'LTR', 'KGM', 'MTR'))",
        );

        DB::statement(
            "ALTER TABLE products ADD CONSTRAINT chk_products_tax_affectation CHECK (tax_affectation IN ('taxed', 'exempt', 'unaffected'))",
        );

        DB::statement(
            'ALTER TABLE products ADD CONSTRAINT chk_products_non_negative_prices CHECK (base_sale_price >= 0 AND cost_price >= 0 AND minimum_stock >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
