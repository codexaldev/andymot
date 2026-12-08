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
        Schema::create('electronic_void_requests', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->string('void_type', 35);
            $table->string('batch_code', 40)->unique();
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->string('sunat_ticket', 80)->nullable();
            $table->string('sunat_response_code', 30)->nullable();
            $table->text('sunat_response_description')->nullable();
            $table->string('xml_path', 255)->nullable();
            $table->string('cdr_path', 255)->nullable();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('requested_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'invoice_id'], 'electronic_voids_branch_invoice_idx');
            $table->index(['branch_id', 'status'], 'electronic_voids_branch_status_idx');
        });

        DB::statement(
            "ALTER TABLE electronic_void_requests ADD CONSTRAINT chk_electronic_voids_enums CHECK (void_type IN ('communication_void_factura', 'daily_summary_void_boleta') AND status IN ('pending', 'accepted', 'rejected'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_void_requests');
    }
};
