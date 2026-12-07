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
        Schema::create('branch_stocks', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('physical_stock', 12, 4)->default('0.0000');
            $table->decimal('reserved_stock', 12, 4)->default('0.0000');
            $table->decimal('available_stock', 12, 4)->storedAs('physical_stock - reserved_stock');
            $table->decimal('average_cost', 12, 4)->default('0.0000');
            $table->decimal('min_stock', 12, 4)->default('0.0000');
            $table->string('bin_location', 60)->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'product_id'], 'branch_stocks_branch_product_unique');
            $table->index(['branch_id', 'available_stock'], 'branch_stocks_branch_available_idx');
        });

        DB::statement(
            'ALTER TABLE branch_stocks ADD CONSTRAINT chk_branch_stocks_non_negative CHECK (physical_stock >= 0 AND reserved_stock >= 0 AND physical_stock >= reserved_stock AND average_cost >= 0 AND min_stock >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_stocks');
    }
};
