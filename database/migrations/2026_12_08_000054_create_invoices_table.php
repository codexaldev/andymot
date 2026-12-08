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
        Schema::create('invoices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->restrictOnDelete();
            $table->unsignedBigInteger('active_service_order_id')
                ->nullable()
                ->storedAs("CASE WHEN status <> 'cancelled' THEN service_order_id ELSE NULL END");
            $table->foreignId('document_series_id')->constrained('document_series')->restrictOnDelete();
            $table->string('document_type', 30);
            $table->string('series', 10);
            $table->unsignedBigInteger('correlative');
            $table->string('full_number', 30)->unique();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->string('client_document_type', 20);
            $table->string('client_document_number', 25);
            $table->string('client_name', 200);
            $table->string('client_address', 255)->nullable();
            $table->string('status', 20)->default('issued');
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('electronic_status', 25)->default('not_applicable');
            $table->string('tax_regime_snapshot', 20);
            $table->char('currency_code', 3)->default('PEN');
            $table->decimal('exchange_rate', 12, 4)->default('1.0000');
            $table->decimal('tax_rate_percent', 8, 4)->default('18.0000');
            $table->decimal('taxable_amount', 12, 2)->default('0.00');
            $table->decimal('exempt_amount', 12, 2)->default('0.00');
            $table->decimal('unaffected_amount', 12, 2)->default('0.00');
            $table->decimal('discount_total', 12, 2)->default('0.00');
            $table->decimal('subtotal', 12, 2)->default('0.00');
            $table->decimal('tax_amount', 12, 2)->default('0.00');
            $table->decimal('total', 12, 2)->default('0.00');
            $table->decimal('internal_cost_total', 12, 2)->default('0.00');
            $table->decimal('paid_amount', 12, 2)->default('0.00');
            $table->decimal('balance_due', 12, 2)->default('0.00');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique('active_service_order_id', 'invoices_active_service_order_unique');
            $table->unique(['branch_id', 'series', 'correlative'], 'invoices_branch_series_correlative_unique');
            $table->index(['branch_id', 'issued_at'], 'invoices_branch_issued_idx');
            $table->index(['branch_id', 'status', 'payment_status'], 'invoices_branch_statuses_idx');
            $table->index(['branch_id', 'client_id'], 'invoices_branch_client_idx');
        });

        DB::statement(
            "ALTER TABLE invoices ADD CONSTRAINT chk_invoices_enums CHECK (document_type IN ('internal_sale_note', 'boleta', 'factura', 'credit_note_factura', 'credit_note_boleta', 'debit_note_factura', 'debit_note_boleta') AND status IN ('draft', 'issued', 'cancelled') AND payment_status IN ('unpaid', 'partial', 'paid') AND electronic_status IN ('not_applicable', 'pending', 'accepted', 'rejected', 'voided') AND tax_regime_snapshot IN ('NRUS', 'RER', 'RMT', 'GENERAL') AND currency_code IN ('PEN', 'USD'))",
        );

        DB::statement(
            'ALTER TABLE invoices ADD CONSTRAINT chk_invoices_amounts CHECK (correlative >= 1 AND exchange_rate > 0 AND tax_rate_percent >= 0 AND taxable_amount >= 0 AND exempt_amount >= 0 AND unaffected_amount >= 0 AND discount_total >= 0 AND subtotal >= 0 AND tax_amount >= 0 AND total >= 0 AND internal_cost_total >= 0 AND paid_amount >= 0 AND balance_due >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
