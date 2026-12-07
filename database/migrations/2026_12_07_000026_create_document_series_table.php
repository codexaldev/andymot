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
        Schema::create('document_series', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('document_type', 30);
            $table->string('series', 10)->unique();
            $table->unsignedBigInteger('current_number')->default(0);
            $table->unsignedTinyInteger('padding_length')->default(8);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['branch_id', 'document_type', 'is_active'], 'document_series_branch_type_active_idx');
        });

        DB::statement(
            "ALTER TABLE document_series ADD CONSTRAINT chk_document_series_type CHECK (document_type IN ('internal_sale_note', 'service_order', 'quote', 'factura', 'boleta', 'credit_note_factura', 'credit_note_boleta', 'debit_note_factura', 'debit_note_boleta'))",
        );

        DB::statement(
            'ALTER TABLE document_series ADD CONSTRAINT chk_document_series_padding CHECK (padding_length >= 4 AND padding_length <= 10)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('document_series');
    }
};
