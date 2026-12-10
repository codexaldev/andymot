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
        Schema::table('invoices', static function (Blueprint $table): void {
            $table->string('price_tier', 20)
                ->default('normal')
                ->after('currency_code');
        });

        DB::statement(
            "ALTER TABLE invoices ADD CONSTRAINT chk_invoices_price_tier CHECK (price_tier IN ('normal', 'preferential', 'vip'))",
        );

        Schema::table('service_orders', static function (Blueprint $table): void {
            $table->timestamp('sent_to_sales_at')
                ->nullable()
                ->after('recorded_at');
            $table->index(['branch_id', 'sent_to_sales_at']);
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', static function (Blueprint $table): void {
            $table->dropIndex(['branch_id', 'sent_to_sales_at']);
            $table->dropColumn('sent_to_sales_at');
        });

        DB::statement('ALTER TABLE invoices DROP CONSTRAINT chk_invoices_price_tier');

        Schema::table('invoices', static function (Blueprint $table): void {
            $table->dropColumn('price_tier');
        });
    }
};
