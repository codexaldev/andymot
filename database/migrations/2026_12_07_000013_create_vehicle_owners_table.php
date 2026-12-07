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
        Schema::create('vehicle_owners', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->constrained('vehicles')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->boolean('is_current')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'is_current']);
            $table->index(['client_id', 'is_current']);
        });

        DB::statement(
            'ALTER TABLE vehicle_owners ADD CONSTRAINT chk_vehicle_owners_current_state CHECK ((is_current = 1 AND ended_at IS NULL) OR (is_current = 0 AND ended_at IS NOT NULL))',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_owners');
    }
};
