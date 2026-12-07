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
        Schema::create('branch_service_prices', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->decimal('price', 12, 4);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['branch_id', 'service_id'], 'branch_service_prices_unique');
        });

        DB::statement(
            'ALTER TABLE branch_service_prices ADD CONSTRAINT chk_branch_service_prices_price CHECK (price >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_service_prices');
    }
};
