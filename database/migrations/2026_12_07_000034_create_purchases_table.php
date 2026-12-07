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
        Schema::create('purchases', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('document_type', 30);
            $table->string('document_series', 15);
            $table->string('document_number', 25);
            $table->char('currency_code', 3)->default('PEN');
            $table->decimal('exchange_rate', 12, 4)->default('1.0000');
            $table->date('issued_at');
            $table->timestamp('received_at');
            $table->string('payment_condition', 20)->default('cash');
            $table->date('due_date')->nullable();
            $table->boolean('is_tax_credit_eligible')->default(false);
            $table->decimal('subtotal', 12, 2)->default('0.00');
            $table->decimal('tax_amount', 12, 2)->default('0.00');
            $table->decimal('total', 12, 2)->default('0.00');
            $table->decimal('total_pen', 12, 2)->default('0.00');
            $table->string('status', 20)->default('posted');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(
                ['branch_id', 'supplier_id', 'document_type', 'document_series', 'document_number'],
                'purchases_branch_supplier_doc_unique',
            );
            $table->index(['branch_id', 'issued_at'], 'purchases_branch_issued_idx');
            $table->index(['branch_id', 'supplier_id'], 'purchases_branch_supplier_idx');
        });

        DB::statement(
            "ALTER TABLE purchases ADD CONSTRAINT chk_purchases_document_type CHECK (document_type IN ('factura', 'boleta', 'internal_receipt', 'credit_note', 'debit_note'))",
        );

        DB::statement(
            "ALTER TABLE purchases ADD CONSTRAINT chk_purchases_currency CHECK (currency_code IN ('PEN', 'USD'))",
        );

        DB::statement(
            "ALTER TABLE purchases ADD CONSTRAINT chk_purchases_payment_condition CHECK (payment_condition IN ('cash', 'credit'))",
        );

        DB::statement(
            'ALTER TABLE purchases ADD CONSTRAINT chk_purchases_amounts CHECK (exchange_rate > 0 AND subtotal >= 0 AND tax_amount >= 0 AND total >= 0 AND total_pen >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('purchases');
    }
};
