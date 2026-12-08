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
        Schema::create('electronic_invoicing_settings', static function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30)->default('fake');
            $table->string('environment', 20)->default('beta');
            $table->boolean('is_enabled')->default(false);
            $table->string('boleta_dispatch_mode', 25)->default('individual');
            $table->unsignedTinyInteger('void_deadline_days')->default(7);
            $table->string('pse_endpoint_url', 255)->nullable();
            $table->text('pse_token_encrypted')->nullable();
            $table->text('sunat_sol_user_encrypted')->nullable();
            $table->text('sunat_sol_password_encrypted')->nullable();
            $table->string('certificate_path', 255)->nullable();
            $table->text('certificate_password_encrypted')->nullable();
            $table->string('certificate_subject', 255)->nullable();
            $table->timestamp('certificate_expires_at')->nullable();
            $table->unsignedSmallInteger('certificate_alert_days')->default(30);
            $table->timestamp('last_connection_tested_at')->nullable();
            $table->string('last_connection_status', 20)->nullable();
            $table->string('last_connection_message', 500)->nullable();
            $table->timestamps();
        });

        DB::statement(
            "ALTER TABLE electronic_invoicing_settings ADD CONSTRAINT chk_electronic_settings_enums CHECK (provider IN ('fake', 'pse_http', 'greenter') AND environment IN ('beta', 'production') AND boleta_dispatch_mode IN ('individual', 'daily_summary') AND void_deadline_days >= 1 AND void_deadline_days <= 30 AND certificate_alert_days >= 1 AND certificate_alert_days <= 365)",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('electronic_invoicing_settings');
    }
};
