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
        Schema::create('vehicles', static function (Blueprint $table): void {
            $table->id();
            $table->string('plate', 15)->nullable()->unique();
            $table->string('vin', 40)->nullable()->unique();
            $table->string('engine_number', 40)->nullable()->unique();
            $table->string('municipal_code', 30)->nullable();
            $table->string('brand', 60)->default('Bajaj');
            $table->string('model', 100);
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('color', 50)->nullable();
            $table->unsignedSmallInteger('engine_displacement_cc')->nullable();
            $table->string('fuel_type', 20)->default('gasoline');
            $table->unsignedInteger('current_odometer_km')->default(0);
            $table->foreignId('current_owner_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('municipal_code');
            $table->index('current_owner_id');
            $table->index('is_active');
        });

        DB::statement(
            "ALTER TABLE vehicles ADD CONSTRAINT chk_vehicles_fuel_type CHECK (fuel_type IN ('gasoline', 'lpg', 'cng', 'dual_lpg', 'dual_cng'))",
        );

        DB::statement(
            'ALTER TABLE vehicles ADD CONSTRAINT chk_vehicles_identifier_required CHECK (plate IS NOT NULL OR vin IS NOT NULL OR engine_number IS NOT NULL)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
