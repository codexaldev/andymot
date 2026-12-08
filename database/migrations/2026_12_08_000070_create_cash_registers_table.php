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
        Schema::create('cash_registers', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('register_code', 30)->unique();
            $table->string('status', 15)->default('open');
            $table->unsignedBigInteger('open_branch_lock')
                ->nullable()
                ->storedAs("CASE WHEN status = 'open' THEN branch_id ELSE NULL END");
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('opened_at');
            $table->decimal('opening_amount', 12, 2)->default('0.00');
            $table->text('opening_notes')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->decimal('expected_closing_amount', 12, 2)->nullable();
            $table->decimal('counted_closing_amount', 12, 2)->nullable();
            $table->decimal('discrepancy_amount', 12, 2)->nullable();
            $table->text('closing_notes')->nullable();
            $table->timestamps();

            $table->unique('open_branch_lock', 'cash_registers_open_branch_unique');
            $table->index(['branch_id', 'status', 'opened_at'], 'cash_registers_branch_status_idx');
            $table->index(['branch_id', 'opened_at'], 'cash_registers_branch_opened_idx');
        });

        DB::statement(
            "ALTER TABLE cash_registers ADD CONSTRAINT chk_cash_registers_status CHECK (status IN ('open', 'closed'))",
        );

        DB::statement(
            'ALTER TABLE cash_registers ADD CONSTRAINT chk_cash_registers_amounts CHECK (opening_amount >= 0 AND (counted_closing_amount IS NULL OR counted_closing_amount >= 0))',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_registers');
    }
};
