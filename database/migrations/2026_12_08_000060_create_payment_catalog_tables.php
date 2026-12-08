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
        Schema::create('banks', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 120);
            $table->string('short_name', 40);
            $table->string('account_number', 40)->nullable();
            $table->string('cci', 30)->nullable();
            $table->string('account_holder', 150)->nullable();
            $table->char('currency_code', 3)->default('PEN');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'name'], 'banks_active_name_idx');
        });

        DB::statement(
            "ALTER TABLE banks ADD CONSTRAINT chk_banks_currency CHECK (currency_code IN ('PEN', 'USD'))",
        );

        Schema::create('yape_accounts', static function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 15)->default('yape');
            $table->string('alias', 100);
            $table->string('phone_number', 20);
            $table->string('holder_name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['provider', 'is_active'], 'yape_accounts_provider_active_idx');
        });

        DB::statement(
            "ALTER TABLE yape_accounts ADD CONSTRAINT chk_yape_accounts_provider CHECK (provider IN ('yape', 'plin'))",
        );

        Schema::create('payment_terms', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->unsignedSmallInteger('days')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'days'], 'payment_terms_active_days_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_terms');
        Schema::dropIfExists('yape_accounts');
        Schema::dropIfExists('banks');
    }
};
