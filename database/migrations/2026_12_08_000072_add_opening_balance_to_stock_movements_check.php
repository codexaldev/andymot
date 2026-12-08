<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT chk_stock_movements_type');

        DB::statement(
            "ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_type CHECK (movement_type IN ('opening_balance', 'purchase_in', 'direct_in', 'direct_out', 'reservation_commit_out', 'warranty_out', 'customer_return_in', 'supplier_return_out', 'adjustment_in', 'adjustment_out'))",
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stock_movements DROP CONSTRAINT chk_stock_movements_type');

        DB::statement(
            "ALTER TABLE stock_movements ADD CONSTRAINT chk_stock_movements_type CHECK (movement_type IN ('purchase_in', 'direct_in', 'direct_out', 'reservation_commit_out', 'warranty_out', 'customer_return_in', 'supplier_return_out', 'adjustment_in', 'adjustment_out'))",
        );
    }
};
