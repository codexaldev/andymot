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
        Schema::create('purchase_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('unit_cost_pen', 12, 4);
            $table->string('tax_affectation', 20)->default('taxed');
            $table->decimal('line_subtotal', 12, 2);
            $table->decimal('line_tax', 12, 2)->default('0.00');
            $table->decimal('line_total', 12, 2);
            $table->timestamps();

            $table->index(['branch_id', 'product_id', 'created_at'], 'purchase_items_price_history_idx');
        });

        DB::statement(
            "ALTER TABLE purchase_items ADD CONSTRAINT chk_purchase_items_tax_affectation CHECK (tax_affectation IN ('taxed', 'exempt', 'unaffected'))",
        );

        DB::statement(
            'ALTER TABLE purchase_items ADD CONSTRAINT chk_purchase_items_values CHECK (quantity > 0 AND unit_cost >= 0 AND unit_cost_pen >= 0 AND line_subtotal >= 0 AND line_tax >= 0 AND line_total >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_items');
    }
};
