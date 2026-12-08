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
        Schema::create('payment_allocations', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained('purchases')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->foreignId('allocated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('allocated_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'payment_id'], 'pay_alloc_branch_payment_idx');
            $table->index(['branch_id', 'invoice_id'], 'pay_alloc_branch_invoice_idx');
            $table->index(['branch_id', 'purchase_id'], 'pay_alloc_branch_purchase_idx');
        });

        DB::statement(
            'ALTER TABLE payment_allocations ADD CONSTRAINT chk_payment_allocations_target CHECK (amount > 0 AND ((invoice_id IS NOT NULL AND purchase_id IS NULL) OR (invoice_id IS NULL AND purchase_id IS NOT NULL)))',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
    }
};
