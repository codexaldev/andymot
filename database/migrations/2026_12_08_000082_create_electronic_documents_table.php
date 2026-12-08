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
        Schema::create('electronic_documents', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('invoice_id')->unique()->constrained('invoices')->restrictOnDelete();
            $table->string('provider', 30);
            $table->string('environment', 20);
            $table->string('dispatch_mode', 25)->default('individual');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->string('sunat_ticket', 80)->nullable();
            $table->string('sunat_response_code', 30)->nullable();
            $table->text('sunat_response_description')->nullable();
            $table->json('sunat_notes')->nullable();
            $table->string('digest_hash', 120)->nullable();
            $table->text('qr_payload')->nullable();
            $table->string('xml_path', 255)->nullable();
            $table->string('cdr_path', 255)->nullable();
            $table->string('legal_pdf_a4_path', 255)->nullable();
            $table->string('legal_pdf_80mm_path', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'created_at'], 'electronic_documents_branch_status_idx');
            $table->index(['branch_id', 'next_retry_at'], 'electronic_documents_branch_retry_idx');
        });

        DB::statement(
            "ALTER TABLE electronic_documents ADD CONSTRAINT chk_electronic_documents_enums CHECK (provider IN ('fake', 'pse_http', 'greenter') AND environment IN ('beta', 'production') AND dispatch_mode IN ('individual', 'daily_summary') AND status IN ('pending', 'accepted', 'rejected', 'voided'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_documents');
    }
};
