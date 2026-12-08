<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->dropForeign(['client_id']);
        });

        Schema::table('invoices', static function (Blueprint $table): void {
            $table->unsignedBigInteger('client_id')->nullable()->change();
            $table->foreign('client_id')->references('id')->on('clients')->restrictOnDelete();

            $table->string('idempotency_key', 80)->nullable()->after('full_number');
            $table->foreignId('related_invoice_id')
                ->nullable()
                ->after('service_order_id')
                ->constrained('invoices')
                ->restrictOnDelete();
            $table->string('sunat_note_reason_code', 4)->nullable()->after('related_invoice_id');
            $table->string('sunat_note_reason_description', 255)->nullable()->after('sunat_note_reason_code');

            $table->unique(['branch_id', 'idempotency_key'], 'invoices_branch_idempotency_unique');
            $table->index(['branch_id', 'related_invoice_id'], 'invoices_branch_related_idx');
            $table->index(['branch_id', 'electronic_status'], 'invoices_branch_electronic_idx');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->dropUnique('invoices_branch_idempotency_unique');
            $table->dropIndex('invoices_branch_related_idx');
            $table->dropIndex('invoices_branch_electronic_idx');
            $table->dropConstrainedForeignId('related_invoice_id');
            $table->dropColumn([
                'idempotency_key',
                'sunat_note_reason_code',
                'sunat_note_reason_description',
            ]);
            $table->dropForeign(['client_id']);
        });

        Schema::table('invoices', static function (Blueprint $table): void {
            $table->unsignedBigInteger('client_id')->nullable(false)->change();
            $table->foreign('client_id')->references('id')->on('clients')->restrictOnDelete();
        });
    }
};
