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
        Schema::create('inventory_closures', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('closed_through_date');
            $table->foreignId('closed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('closed_at');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'year', 'month'], 'inventory_closures_branch_period_unique');
            $table->index(['branch_id', 'closed_through_date'], 'inventory_closures_branch_date_idx');
        });

        DB::statement(
            'ALTER TABLE inventory_closures ADD CONSTRAINT chk_inventory_closures_period CHECK (year >= 2020 AND month >= 1 AND month <= 12)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_closures');
    }
};
