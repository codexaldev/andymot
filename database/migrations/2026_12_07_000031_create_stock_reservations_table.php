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
        Schema::create('stock_reservations', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 12, 4);
            $table->string('status', 20)->default('active');
            $table->string('reference_type', 100);
            $table->unsignedBigInteger('reference_id');
            $table->string('idempotency_key', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'idempotency_key'], 'stock_reservations_branch_idempotency_unique');
            $table->index(['branch_id', 'product_id', 'status'], 'stock_reservations_branch_product_status_idx');
            $table->index(['branch_id', 'reference_type', 'reference_id'], 'stock_reservations_branch_reference_idx');
        });

        DB::statement(
            "ALTER TABLE stock_reservations ADD CONSTRAINT chk_stock_reservations_status CHECK (status IN ('active', 'released', 'committed'))",
        );

        DB::statement(
            'ALTER TABLE stock_reservations ADD CONSTRAINT chk_stock_reservations_quantity CHECK (quantity > 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};
