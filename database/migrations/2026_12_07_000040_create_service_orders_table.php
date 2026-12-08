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
        Schema::create('service_orders', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('document_series_id')->nullable()->constrained('document_series')->restrictOnDelete();
            $table->string('order_code', 30)->unique();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('lead_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('driver_name', 150)->nullable();
            $table->string('driver_phone', 25)->nullable();
            $table->string('service_type', 25)->default('corrective');
            $table->string('payer_type', 25)->default('client');
            $table->unsignedInteger('mileage')->default(0);
            $table->string('fuel_level', 20)->default('half');
            $table->string('gas_level', 20)->nullable();
            $table->text('reported_issue');
            $table->text('diagnosis_notes')->nullable();
            $table->string('status', 30)->default('received');
            $table->text('cancellation_reason')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestamp('received_at');
            $table->timestamp('recorded_at');
            $table->string('manual_ticket_number', 40)->nullable();
            $table->boolean('is_contingency')->default(false);
            $table->timestamp('estimated_delivery_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'received_at'], 'service_orders_branch_status_received_idx');
            $table->index(['vehicle_id', 'received_at'], 'service_orders_vehicle_received_idx');
            $table->index(['branch_id', 'client_id'], 'service_orders_branch_client_idx');
            $table->index(['branch_id', 'lead_employee_id'], 'service_orders_branch_employee_idx');
            $table->index(['branch_id', 'manual_ticket_number'], 'service_orders_branch_manual_ticket_idx');
        });

        DB::statement(
            "ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_service_type CHECK (service_type IN ('preventive', 'corrective', 'warranty', 'insurance'))",
        );

        DB::statement(
            "ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_payer_type CHECK (payer_type IN ('client', 'workshop_warranty', 'brand_warranty', 'insurance'))",
        );

        DB::statement(
            "ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_status CHECK (status IN ('quote', 'rejected', 'received', 'in_progress', 'waiting_parts', 'waiting_approval', 'ready', 'delivered', 'withdrawn_unfinished', 'cancelled'))",
        );

        DB::statement(
            "ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_fuel_levels CHECK (fuel_level IN ('empty', 'quarter', 'half', 'three_quarters', 'full') AND (gas_level IS NULL OR gas_level IN ('empty', 'quarter', 'half', 'three_quarters', 'full')))",
        );

        DB::statement(
            'ALTER TABLE service_orders ADD CONSTRAINT chk_service_orders_lock_and_mileage CHECK (lock_version >= 1 AND mileage >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('service_orders');
    }
};
