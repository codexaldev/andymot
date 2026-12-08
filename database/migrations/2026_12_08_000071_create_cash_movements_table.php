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
        Schema::create('cash_movements', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('cash_register_id')->constrained('cash_registers')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->string('direction', 10);
            $table->string('movement_type', 30);
            $table->decimal('amount', 12, 2);
            $table->string('concept', 180);
            $table->string('reference_document', 80)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['payment_id', 'movement_type'], 'cash_movements_payment_type_unique');
            $table->index(['branch_id', 'cash_register_id', 'occurred_at', 'id'], 'cash_movements_register_ledger_idx');
            $table->index(['cash_register_id', 'direction'], 'cash_movements_register_dir_idx');
            $table->index(['branch_id', 'occurred_at'], 'cash_movements_branch_occurred_idx');
        });

        DB::statement(
            "ALTER TABLE cash_movements ADD CONSTRAINT chk_cash_movements_enums CHECK (direction IN ('in', 'out') AND movement_type IN ('customer_cash_in', 'supplier_cash_out', 'customer_refund_out', 'payment_void_reversal', 'manual_in', 'manual_out'))",
        );

        DB::statement(
            'ALTER TABLE cash_movements ADD CONSTRAINT chk_cash_movements_amount CHECK (amount > 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
    }
};
