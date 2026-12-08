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
        Schema::create('maintenance_kits', static function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('service_type', 25)->default('preventive');
            $table->json('compatible_models')->nullable();
            $table->unsignedInteger('recommended_interval_km')->nullable();
            $table->unsignedSmallInteger('estimated_minutes')->default(60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'name'], 'maintenance_kits_active_name_idx');
        });

        DB::statement(
            "ALTER TABLE maintenance_kits ADD CONSTRAINT chk_maintenance_kits_service_type CHECK (service_type IN ('preventive', 'corrective', 'warranty', 'insurance'))",
        );

        DB::statement(
            'ALTER TABLE maintenance_kits ADD CONSTRAINT chk_maintenance_kits_non_negative CHECK (estimated_minutes >= 0 AND (recommended_interval_km IS NULL OR recommended_interval_km >= 0))',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_kits');
    }
};
