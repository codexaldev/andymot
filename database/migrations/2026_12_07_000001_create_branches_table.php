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
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            $table->string('address', 255);
            $table->string('fiscal_address', 255)->nullable();
            $table->char('ubigeo', 6)->nullable();
            $table->char('sunat_establishment_code', 4)->default('0000');
            $table->string('phone', 30)->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement(
            'ALTER TABLE branches ADD CONSTRAINT chk_branches_sunat_code_len CHECK (CHAR_LENGTH(sunat_establishment_code) = 4)',
        );

        DB::statement(
            'ALTER TABLE branches ADD CONSTRAINT chk_branches_ubigeo_len CHECK (ubigeo IS NULL OR CHAR_LENGTH(ubigeo) = 6)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
