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
        Schema::create('clients', static function (Blueprint $table): void {
            $table->id();
            $table->string('document_type', 20);
            $table->string('document_number', 25);
            $table->string('full_name', 200);
            $table->string('phone_whatsapp', 25)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('whatsapp_operational_consent')->default(false);
            $table->boolean('whatsapp_marketing_consent')->default(false);
            $table->timestamp('consent_recorded_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_anonymized')->default(false);
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamps();

            $table->unique(['document_type', 'document_number'], 'clients_document_unique');
            $table->index('full_name');
            $table->index('phone_whatsapp');
            $table->index('is_anonymized');
        });

        DB::statement(
            "ALTER TABLE clients ADD CONSTRAINT chk_clients_document_type CHECK (document_type IN ('dni', 'ruc', 'ce', 'passport'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
