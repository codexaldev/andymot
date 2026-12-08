<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('electronic_document_attempts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('electronic_document_id')->constrained('electronic_documents')->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('action', 30);
            $table->string('outcome', 20);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('sunat_code', 30)->nullable();
            $table->text('message')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('created_at')->useCurrent();

            $table->index(['branch_id', 'electronic_document_id', 'id'], 'electronic_attempts_doc_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_document_attempts');
    }
};
