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
        Schema::create('tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 100);
            $table->decimal('rate', 12, 4);
            $table->string('sunat_code', 10)->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement(
            'ALTER TABLE tax_rates ADD CONSTRAINT chk_tax_rates_rate_range CHECK (rate >= 0 AND rate <= 100)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rates');
    }
};
