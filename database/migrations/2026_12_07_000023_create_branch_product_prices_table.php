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
        Schema::create('branch_product_prices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('sale_price', 12, 4);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id'], 'branch_product_prices_unique');
        });

        DB::statement(
            'ALTER TABLE branch_product_prices ADD CONSTRAINT chk_branch_product_prices_sale_price CHECK (sale_price >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_product_prices');
    }
};
