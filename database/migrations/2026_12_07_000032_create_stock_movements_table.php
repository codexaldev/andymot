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
        Schema::create('stock_movements', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('stock_reservation_id')->nullable()->unique()->constrained('stock_reservations')->restrictOnDelete();
            $table->string('movement_type', 30);
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('total_cost', 12, 4);
            $table->decimal('stock_before', 12, 4);
            $table->decimal('stock_after', 12, 4);
            $table->decimal('avg_cost_before', 12, 4);
            $table->decimal('avg_cost_after', 12, 4);
            $table->timestamp('movement_date');
            $table->date('document_date');
            $table->string('reference_type', 100)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['branch_id', 'product_id', 'movement_date', 'id'], 'stock_movements_kardex_idx');
            $table->index(['branch_id', 'document_date'], 'stock_movements_branch_doc_date_idx');
            $table->index(['branch_id', 'reference_type', 'reference_id'], 'stock_movements_branch_ref_idx');
        });

        DB::statement(
            "ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_type CHECK (movement_type IN ('purchase_in', 'direct_in', 'direct_out', 'reservation_commit_out', 'customer_return_in', 'supplier_return_out', 'adjustment_in', 'adjustment_out'))",
        );

        DB::statement(
            'ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_values CHECK (quantity > 0 AND unit_cost >= 0 AND total_cost >= 0 AND stock_before >= 0 AND stock_after >= 0 AND avg_cost_before >= 0 AND avg_cost_after >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
