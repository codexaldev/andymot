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
        Schema::create('maintenance_kit_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('maintenance_kit_id')->constrained('maintenance_kits')->cascadeOnDelete();
            $table->string('item_type', 20);
            $table->foreignId('product_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->restrictOnDelete();
            $table->string('description', 255)->nullable();
            $table->decimal('quantity', 12, 4)->default('1.0000');
            $table->unsignedSmallInteger('sort_order')->default(1);
            $table->timestamps();

            $table->index(['maintenance_kit_id', 'sort_order'], 'kit_items_kit_sort_idx');
        });

        DB::statement(
            "ALTER TABLE maintenance_kit_items ADD CONSTRAINT chk_maintenance_kit_items_type CHECK (item_type IN ('part_stock', 'labor') AND quantity > 0 AND ((item_type = 'part_stock' AND product_id IS NOT NULL AND service_id IS NULL) OR (item_type = 'labor' AND service_id IS NOT NULL AND product_id IS NULL)))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_kit_items');
    }
};
