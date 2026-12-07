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
        Schema::create('suppliers', static function (Blueprint $table): void {
            $table->id();
            $table->string('ruc', 11)->unique();
            $table->string('business_name', 200);
            $table->string('trade_name', 150)->nullable();
            $table->string('contact_name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        DB::statement(
            'ALTER TABLE suppliers ADD CONSTRAINT chk_suppliers_ruc_length CHECK (CHAR_LENGTH(ruc) = 11)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
