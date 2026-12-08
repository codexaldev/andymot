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
        Schema::create('service_order_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained('service_orders')->restrictOnDelete();
            $table->foreignId('maintenance_kit_id')->nullable()->constrained('maintenance_kits')->nullOnDelete();
            $table->string('item_type', 25);
            $table->string('approval_status', 25)->default('approved');
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('stock_reservation_id')->nullable()->constrained('stock_reservations')->restrictOnDelete();
            $table->string('description', 255);
            $table->string('sunat_unit_code', 10)->default('NIU');
            $table->string('tax_affectation', 20)->default('taxed');
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_price', 12, 4)->default('0.0000');
            $table->decimal('discount_percent', 8, 4)->default('0.0000');
            $table->decimal('discount_amount', 12, 2)->default('0.00');
            $table->decimal('line_total', 12, 2)->default('0.00');
            $table->decimal('client_amount', 12, 2)->default('0.00');
            $table->decimal('internal_cost', 12, 4)->default('0.0000');
            $table->decimal('cost_price_snapshot', 12, 4)->nullable();
            $table->boolean('is_warranty_covered')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['branch_id', 'service_order_id', 'sort_order'], 'so_items_branch_order_sort_idx');
            $table->index(['service_order_id', 'approval_status'], 'so_items_order_approval_idx');
            $table->index(['branch_id', 'employee_id'], 'so_items_branch_employee_idx');
            $table->index('stock_reservation_id', 'so_items_reservation_idx');
        });

        DB::statement(
            "ALTER TABLE service_order_items ADD CONSTRAINT chk_so_items_enums CHECK (item_type IN ('part_stock', 'labor', 'part_external', 'client_supplied') AND approval_status IN ('approved', 'pending_approval', 'rejected') AND sunat_unit_code IN ('NIU', 'LTR', 'KGM', 'MTR', 'ZZ') AND tax_affectation IN ('taxed', 'exempt', 'unaffected'))",
        );

        DB::statement(
            'ALTER TABLE service_order_items ADD CONSTRAINT chk_so_items_amounts CHECK (quantity > 0 AND unit_price >= 0 AND discount_percent >= 0 AND discount_percent <= 100 AND discount_amount >= 0 AND line_total >= 0 AND client_amount >= 0 AND internal_cost >= 0 AND (cost_price_snapshot IS NULL OR cost_price_snapshot >= 0))',
        );

        DB::statement(
            "ALTER TABLE service_order_items ADD CONSTRAINT chk_so_items_integrity CHECK ((item_type <> 'part_stock' OR product_id IS NOT NULL) AND (item_type <> 'client_supplied' OR (unit_price = 0 AND line_total = 0 AND client_amount = 0 AND stock_reservation_id IS NULL)))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_items');
    }
};
