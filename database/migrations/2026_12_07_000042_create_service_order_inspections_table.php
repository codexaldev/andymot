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
        Schema::create('service_order_inspections', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('service_order_id')->unique()->constrained('service_orders')->restrictOnDelete();
            $table->string('spare_tire', 20)->default('ok');
            $table->string('jack_and_wrench', 20)->default('ok');
            $table->string('canopy_roof', 20)->default('ok');
            $table->string('windshield', 20)->default('ok');
            $table->string('wiper', 20)->default('ok');
            $table->string('doors_curtains', 20)->default('ok');
            $table->string('mirrors', 20)->default('ok');
            $table->string('radio_speakers', 20)->default('not_applicable');
            $table->string('battery', 20)->default('ok');
            $table->string('gas_tank_valve', 20)->default('not_applicable');
            $table->string('ownership_card_soat', 20)->default('ok');
            $table->json('exterior_condition_tags')->nullable();
            $table->text('exterior_notes')->nullable();
            $table->text('valuables_notes')->nullable();
            $table->foreignId('inspected_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('inspected_at');
            $table->timestamps();

            $table->index(['branch_id', 'service_order_id'], 'so_inspections_branch_order_idx');
        });

        $allowed = "('ok', 'damaged', 'missing', 'not_applicable')";

        DB::statement(
            "ALTER TABLE service_order_inspections ADD CONSTRAINT chk_so_inspections_checklist CHECK (
                spare_tire IN {$allowed}
                AND jack_and_wrench IN {$allowed}
                AND canopy_roof IN {$allowed}
                AND windshield IN {$allowed}
                AND wiper IN {$allowed}
                AND doors_curtains IN {$allowed}
                AND mirrors IN {$allowed}
                AND radio_speakers IN {$allowed}
                AND battery IN {$allowed}
                AND gas_tank_valve IN {$allowed}
                AND ownership_card_soat IN {$allowed}
            )",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_inspections');
    }
};
