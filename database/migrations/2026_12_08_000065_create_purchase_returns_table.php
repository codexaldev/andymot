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
        Schema::create('purchase_returns', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('purchase_id')->constrained('purchases')->restrictOnDelete();
            $table->foreignId('purchase_item_id')->constrained('purchase_items')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('stock_movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_cost_pen', 12, 4);
            $table->decimal('return_total_pen', 12, 2);
            $table->text('reason');
            $table->foreignId('returned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('returned_at');
            $table->timestamps();

            $table->index(['branch_id', 'purchase_id'], 'pur_returns_branch_purchase_idx');
            $table->index(['branch_id', 'purchase_item_id'], 'pur_returns_branch_item_idx');
        });

        DB::statement(
            'ALTER TABLE purchase_returns ADD CONSTRAINT chk_purchase_returns_amounts CHECK (quantity > 0 AND unit_cost_pen >= 0 AND return_total_pen >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_returns');
    }
};
