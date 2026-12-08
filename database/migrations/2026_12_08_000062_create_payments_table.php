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
        Schema::create('payments', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('payment_code', 30)->unique();
            $table->string('direction', 10);
            $table->string('target_type', 30);
            $table->foreignId('client_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->restrictOnDelete();
            $table->string('payment_method', 25);
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->foreignId('yape_account_id')->nullable()->constrained('yape_accounts')->restrictOnDelete();
            $table->char('currency_code', 3)->default('PEN');
            $table->decimal('exchange_rate', 12, 4)->default('1.0000');
            $table->decimal('amount', 12, 2);
            $table->decimal('amount_pen', 12, 2);
            $table->string('reference_number', 80)->nullable();
            $table->timestamp('paid_at');
            $table->string('status', 15)->default('active');
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'paid_at'], 'payments_branch_paid_at_idx');
            $table->index(['branch_id', 'status', 'direction'], 'payments_branch_status_dir_idx');
            $table->index(['branch_id', 'service_order_id'], 'payments_branch_order_idx');
            $table->index(['branch_id', 'client_id'], 'payments_branch_client_idx');
            $table->index(['branch_id', 'supplier_id'], 'payments_branch_supplier_idx');
        });

        DB::statement(
            "ALTER TABLE payments ADD CONSTRAINT chk_payments_enums CHECK (direction IN ('in', 'out') AND target_type IN ('customer_receipt', 'supplier_payment', 'customer_refund') AND payment_method IN ('cash', 'yape', 'plin', 'bank_transfer', 'card') AND currency_code IN ('PEN', 'USD') AND status IN ('active', 'voided'))",
        );

        DB::statement(
            'ALTER TABLE payments ADD CONSTRAINT chk_payments_amounts CHECK (exchange_rate > 0 AND amount > 0 AND amount_pen > 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
