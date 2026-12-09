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
        Schema::table('company_settings', static function (Blueprint $table): void {
            $table->string('commission_accrual_mode', 25)->default('on_full_payment')->after('whatsapp_templates');
            $table->unsignedSmallInteger('stale_stock_alert_hours')->default(72)->after('commission_accrual_mode');
            $table->unsignedSmallInteger('default_pdf_link_ttl_minutes')->default(1440)->after('stale_stock_alert_hours');
        });

        DB::statement(
            "ALTER TABLE company_settings ADD CONSTRAINT chk_company_settings_phase10 CHECK (commission_accrual_mode IN ('on_full_payment', 'proportional') AND stale_stock_alert_hours >= 1 AND stale_stock_alert_hours <= 8760 AND default_pdf_link_ttl_minutes >= 5 AND default_pdf_link_ttl_minutes <= 43200)",
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE company_settings DROP CHECK chk_company_settings_phase10');

        Schema::table('company_settings', static function (Blueprint $table): void {
            $table->dropColumn([
                'commission_accrual_mode',
                'stale_stock_alert_hours',
                'default_pdf_link_ttl_minutes',
            ]);
        });
    }
};
