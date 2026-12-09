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
        Schema::create('service_reminders', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->foreignId('source_service_order_id')->nullable()->constrained('service_orders')->restrictOnDelete();
            $table->foreignId('returned_service_order_id')->nullable()->constrained('service_orders')->restrictOnDelete();
            $table->string('reminder_type', 20);
            $table->string('title', 160);
            $table->date('due_at')->nullable();
            $table->unsignedInteger('due_mileage_km')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'due_at'], 'service_reminders_branch_status_due_idx');
            $table->index(['vehicle_id', 'status'], 'service_reminders_vehicle_status_idx');
            $table->index(['branch_id', 'client_id'], 'service_reminders_branch_client_idx');
        });

        DB::statement(
            "ALTER TABLE service_reminders ADD CONSTRAINT chk_service_reminders_enums CHECK (reminder_type IN ('1_month', '3_months', '6_months', 'mileage', 'custom') AND status IN ('pending', 'sent', 'returned', 'dismissed'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('service_reminders');
    }
};
