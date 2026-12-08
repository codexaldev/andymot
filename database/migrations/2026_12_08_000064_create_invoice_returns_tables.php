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
        Schema::create('invoice_returns', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('return_code', 30)->unique();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->decimal('total_amount', 12, 2);
            $table->decimal('credit_applied_amount', 12, 2)->default('0.00');
            $table->decimal('refund_amount', 12, 2)->default('0.00');
            $table->foreignId('refund_payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->text('reason');
            $table->foreignId('returned_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('returned_at');
            $table->timestamps();

            $table->index(['branch_id', 'invoice_id'], 'inv_returns_branch_invoice_idx');
            $table->index(['branch_id', 'returned_at'], 'inv_returns_branch_date_idx');
        });

        DB::statement(
            'ALTER TABLE invoice_returns ADD CONSTRAINT chk_invoice_returns_amounts CHECK (total_amount > 0 AND credit_applied_amount >= 0 AND refund_amount >= 0)',
        );

        Schema::create('invoice_return_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('invoice_return_id')->constrained('invoice_returns')->restrictOnDelete();
            $table->foreignId('invoice_item_id')->constrained('invoice_items')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_price', 12, 4);
            $table->decimal('line_total', 12, 2);
            $table->decimal('cost_price_snapshot', 12, 4)->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'invoice_return_id'], 'inv_ret_items_branch_return_idx');
            $table->index(['branch_id', 'invoice_item_id'], 'inv_ret_items_branch_item_idx');
        });

        DB::statement(
            'ALTER TABLE invoice_return_items ADD CONSTRAINT chk_invoice_return_items_amounts CHECK (quantity > 0 AND unit_price >= 0 AND line_total >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_return_items');
        Schema::dropIfExists('invoice_returns');
    }
};
