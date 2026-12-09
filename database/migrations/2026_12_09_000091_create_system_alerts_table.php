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
        Schema::create('system_alerts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('alert_key', 120);
            $table->string('category', 40);
            $table->string('severity', 15)->default('warning');
            $table->string('title', 180);
            $table->string('message', 500);
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('action_url', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('detected_at');
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'alert_key'], 'system_alerts_branch_key_unique');
            $table->index(['branch_id', 'status', 'severity'], 'system_alerts_branch_status_severity_idx');
            $table->index(['branch_id', 'category', 'status'], 'system_alerts_branch_category_idx');
        });

        DB::statement(
            "ALTER TABLE system_alerts ADD CONSTRAINT chk_system_alerts_enums CHECK (category IN ('low_stock', 'electronic_issue', 'overdue_credit', 'stale_stock_order', 'overdue_reminder', 'cash_discrepancy', 'certificate_expiry') AND severity IN ('info', 'warning', 'critical') AND status IN ('active', 'acknowledged', 'resolved'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('system_alerts');
    }
};
