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
        Schema::create('services', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 180);
            $table->string('category', 40)->default('general');
            $table->text('description')->nullable();
            $table->string('sunat_unit_code', 10)->default('ZZ');
            $table->string('tax_affectation', 20)->default('taxed');
            $table->decimal('base_price', 12, 4)->default('0.0000');
            $table->unsignedInteger('estimated_minutes')->default(30);
            $table->boolean('applies_detraction')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('category');
            $table->index('is_active');
        });

        DB::statement(
            "ALTER TABLE services ADD CONSTRAINT chk_services_category CHECK (category IN ('maintenance', 'engine', 'electrical', 'bodywork', 'brakes_suspension', 'conversion_gas', 'diagnostic', 'general'))",
        );

        DB::statement(
            "ALTER TABLE services ADD CONSTRAINT chk_services_sunat_unit_code CHECK (sunat_unit_code = 'ZZ')",
        );

        DB::statement(
            "ALTER TABLE services ADD CONSTRAINT chk_services_tax_affectation CHECK (tax_affectation IN ('taxed', 'exempt', 'unaffected'))",
        );

        DB::statement(
            'ALTER TABLE services ADD CONSTRAINT chk_services_positive_values CHECK (base_price >= 0 AND estimated_minutes > 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
