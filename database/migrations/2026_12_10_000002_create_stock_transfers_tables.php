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
        Schema::create('stock_transfers', static function (Blueprint $table): void {
            $table->id();
            $table->string('transfer_number', 32)->unique();
            $table->foreignId('source_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('destination_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('transferred_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['source_branch_id', 'transferred_at']);
            $table->index(['destination_branch_id', 'transferred_at']);
        });

        DB::statement(
            'ALTER TABLE stock_transfers ADD CONSTRAINT chk_stock_transfers_distinct_branches CHECK (source_branch_id <> destination_branch_id)',
        );

        Schema::create('stock_transfer_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained('stock_transfers')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_cost_snapshot', 12, 4)->default(0);
            $table->timestamps();

            $table->index(['stock_transfer_id', 'product_id']);
        });

        DB::statement(
            'ALTER TABLE stock_transfer_items ADD CONSTRAINT chk_stock_transfer_items_qty_positive CHECK (quantity > 0)',
        );

        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT chk_stock_movements_type');

        DB::statement(
            "ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_type CHECK (movement_type IN ('opening_balance', 'purchase_in', 'direct_in', 'direct_out', 'reservation_commit_out', 'warranty_out', 'customer_return_in', 'supplier_return_out', 'adjustment_in', 'adjustment_out', 'transfer_in', 'transfer_out'))",
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT chk_stock_movements_type');

        DB::statement(
            "ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_type CHECK (movement_type IN ('opening_balance', 'purchase_in', 'direct_in', 'direct_out', 'reservation_commit_out', 'warranty_out', 'customer_return_in', 'supplier_return_out', 'adjustment_in', 'adjustment_out'))",
        );

        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
    }
};
