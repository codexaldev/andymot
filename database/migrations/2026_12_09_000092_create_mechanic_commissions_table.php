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
        Schema::create('mechanic_commissions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained('service_orders')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('invoice_item_id')->constrained('invoice_items')->restrictOnDelete();
            $table->string('entry_type', 15);
            $table->foreignId('reversed_commission_id')->nullable()->constrained('mechanic_commissions')->restrictOnDelete();
            $table->string('commission_type', 25);
            $table->decimal('commission_rate_or_value', 12, 4);
            $table->decimal('labor_base_amount', 12, 2);
            $table->decimal('collected_ratio', 12, 4)->default('1.0000');
            $table->decimal('commission_amount', 12, 2);
            $table->timestamp('occurred_at');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'employee_id', 'occurred_at'], 'mech_comm_branch_emp_date_idx');
            $table->index(['branch_id', 'invoice_id'], 'mech_comm_branch_invoice_idx');
            $table->index(['branch_id', 'invoice_item_id', 'entry_type'], 'mech_comm_branch_item_type_idx');
        });

        DB::statement(
            "ALTER TABLE mechanic_commissions ADD CONSTRAINT chk_mechanic_commissions_enums CHECK (entry_type IN ('accrual', 'reversal') AND commission_type IN ('percentage_labor', 'fixed_per_service'))",
        );

        DB::statement(
            "ALTER TABLE mechanic_commissions ADD CONSTRAINT chk_mechanic_commissions_amounts CHECK (commission_rate_or_value >= 0 AND labor_base_amount >= 0 AND collected_ratio >= 0 AND collected_ratio <= 1 AND ((entry_type = 'accrual' AND commission_amount > 0) OR (entry_type = 'reversal' AND commission_amount < 0)))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('mechanic_commissions');
    }
};
