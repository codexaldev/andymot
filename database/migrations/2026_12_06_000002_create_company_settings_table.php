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
        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('business_name', 200);
            $table->string('trade_name', 150);
            $table->char('ruc', 11);
            $table->string('tax_regime', 20)->default('RMT');
            $table->char('currency_code', 3)->default('PEN');
            $table->string('currency_symbol', 10)->default('S/');
            $table->string('logo_path', 255)->nullable();
            $table->char('primary_color', 7)->default('#1D4ED8');
            $table->string('address', 255);
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('website', 255)->nullable();
            $table->text('receipt_footer')->nullable();
            $table->json('whatsapp_templates')->nullable();
            $table->timestamps();
        });

        DB::statement(
            "ALTER TABLE company_settings ADD CONSTRAINT chk_company_settings_tax_regime CHECK (tax_regime IN ('NRUS', 'RER', 'RMT', 'GENERAL'))",
        );

        DB::statement(
            "ALTER TABLE company_settings ADD CONSTRAINT chk_company_settings_currency_code CHECK (currency_code IN ('PEN', 'USD'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
