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
        Schema::create('invoice_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('service_order_item_id')->nullable()->constrained('service_order_items')->restrictOnDelete();
            $table->string('item_type', 25);
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('code', 50)->nullable();
            $table->string('description', 255);
            $table->string('sunat_unit_code', 10)->default('NIU');
            $table->string('tax_affectation', 20)->default('taxed');
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_price', 12, 4);
            $table->decimal('unit_base', 14, 6);
            $table->decimal('discount_percent', 8, 4)->default('0.0000');
            $table->decimal('discount_amount', 12, 2)->default('0.00');
            $table->decimal('line_subtotal', 12, 2);
            $table->decimal('line_tax', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->decimal('cost_price_snapshot', 12, 4)->nullable();
            $table->decimal('internal_cost', 12, 4)->default('0.0000');
            $table->boolean('is_warranty_covered')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['branch_id', 'invoice_id', 'sort_order'], 'invoice_items_branch_invoice_sort_idx');
            $table->index('service_order_item_id', 'invoice_items_so_item_idx');
        });

        DB::statement(
            "ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_enums CHECK (item_type IN ('part_stock', 'labor', 'part_external', 'client_supplied') AND sunat_unit_code IN ('NIU', 'LTR', 'KGM', 'MTR', 'ZZ') AND tax_affectation IN ('taxed', 'exempt', 'unaffected'))",
        );

        DB::statement(
            'ALTER TABLE invoice_items ADD CONSTRAINT chk_invoice_items_amounts CHECK (quantity > 0 AND unit_price >= 0 AND unit_base >= 0 AND discount_percent >= 0 AND discount_percent <= 100 AND discount_amount >= 0 AND line_subtotal >= 0 AND line_tax >= 0 AND line_total >= 0 AND internal_cost >= 0 AND (cost_price_snapshot IS NULL OR cost_price_snapshot >= 0))',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_items');
    }
};
