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
        Schema::table('products', static function (Blueprint $table): void {
            $table->decimal('preferential_sale_price', 12, 4)
                ->default(0)
                ->after('base_sale_price');
            $table->decimal('vip_sale_price', 12, 4)
                ->default(0)
                ->after('preferential_sale_price');
        });

        DB::statement('UPDATE products SET preferential_sale_price = base_sale_price, vip_sale_price = base_sale_price');

        DB::statement(
            'ALTER TABLE products ADD CONSTRAINT chk_products_tier_prices_non_negative CHECK (preferential_sale_price >= 0 AND vip_sale_price >= 0)',
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE products DROP CONSTRAINT chk_products_tier_prices_non_negative');

        Schema::table('products', static function (Blueprint $table): void {
            $table->dropColumn(['preferential_sale_price', 'vip_sale_price']);
        });
    }
};
