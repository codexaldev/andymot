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
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->string('origin', 20)->default('workshop')->after('service_order_id');
            $table->string('payment_condition', 20)->default('cash')->after('electronic_status');
            $table->foreignId('payment_term_id')
                ->nullable()
                ->after('payment_condition')
                ->constrained('payment_terms')
                ->nullOnDelete();
            $table->date('due_date')->nullable()->after('payment_term_id');

            $table->index(['branch_id', 'due_date'], 'invoices_branch_due_idx');
            $table->index(['branch_id', 'origin'], 'invoices_branch_origin_idx');
        });

        DB::statement('ALTER TABLE invoices DROP CONSTRAINT chk_invoices_enums');

        DB::statement(
            "ALTER TABLE invoices ADD CONSTRAINT chk_invoices_enums CHECK (document_type IN ('internal_sale_note', 'quote', 'boleta', 'factura', 'credit_note_factura', 'credit_note_boleta', 'debit_note_factura', 'debit_note_boleta') AND status IN ('draft', 'issued', 'cancelled') AND payment_status IN ('unpaid', 'partial', 'paid') AND electronic_status IN ('not_applicable', 'pending', 'accepted', 'rejected', 'voided') AND tax_regime_snapshot IN ('NRUS', 'RER', 'RMT', 'GENERAL') AND currency_code IN ('PEN', 'USD'))",
        );

        DB::statement(
            "ALTER TABLE invoices ADD CONSTRAINT chk_invoices_pos_credit CHECK (origin IN ('workshop', 'pos') AND payment_condition IN ('cash', 'credit'))",
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT chk_invoices_pos_credit');
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT chk_invoices_enums');

        DB::statement(
            "ALTER TABLE invoices ADD CONSTRAINT chk_invoices_enums CHECK (document_type IN ('internal_sale_note', 'boleta', 'factura', 'credit_note_factura', 'credit_note_boleta', 'debit_note_factura', 'debit_note_boleta') AND status IN ('draft', 'issued', 'cancelled') AND payment_status IN ('unpaid', 'partial', 'paid') AND electronic_status IN ('not_applicable', 'pending', 'accepted', 'rejected', 'voided') AND tax_regime_snapshot IN ('NRUS', 'RER', 'RMT', 'GENERAL') AND currency_code IN ('PEN', 'USD'))",
        );

        Schema::table('invoices', static function (Blueprint $table): void {
            $table->dropIndex('invoices_branch_due_idx');
            $table->dropIndex('invoices_branch_origin_idx');
            $table->dropConstrainedForeignId('payment_term_id');
            $table->dropColumn(['origin', 'payment_condition', 'due_date']);
        });
    }
};
