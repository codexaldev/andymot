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
        Schema::create('service_order_status_logs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained('service_orders')->restrictOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('reason')->nullable();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('changed_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['service_order_id', 'changed_at'], 'so_status_logs_order_changed_idx');
            $table->index(['branch_id', 'changed_at'], 'so_status_logs_branch_changed_idx');
        });

        DB::statement(
            "ALTER TABLE service_order_status_logs ADD CONSTRAINT chk_so_status_logs_states CHECK ((from_status IS NULL OR from_status IN ('quote', 'rejected', 'received', 'in_progress', 'waiting_parts', 'waiting_approval', 'ready', 'delivered', 'withdrawn_unfinished', 'cancelled')) AND to_status IN ('quote', 'rejected', 'received', 'in_progress', 'waiting_parts', 'waiting_approval', 'ready', 'delivered', 'withdrawn_unfinished', 'cancelled'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_status_logs');
    }
};
