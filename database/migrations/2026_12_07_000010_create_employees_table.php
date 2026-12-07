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
        Schema::create('employees', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('document_type', 20)->default('dni');
            $table->string('document_number', 20);
            $table->string('full_name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('specialty', 20)->default('general');
            $table->string('commission_type', 30)->default('none');
            $table->decimal('commission_value', 12, 4)->default('0.0000');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'document_type', 'document_number'], 'employees_branch_document_unique');
            $table->index(['branch_id', 'is_active']);
            $table->index(['branch_id', 'specialty']);
        });

        DB::statement(
            "ALTER TABLE employees ADD CONSTRAINT chk_employees_document_type CHECK (document_type IN ('dni', 'ruc', 'ce', 'passport'))",
        );

        DB::statement(
            "ALTER TABLE employees ADD CONSTRAINT chk_employees_specialty CHECK (specialty IN ('engine', 'electrical', 'bodywork', 'general'))",
        );

        DB::statement(
            "ALTER TABLE employees ADD CONSTRAINT chk_employees_commission_type CHECK (commission_type IN ('percentage_labor', 'fixed_per_service', 'none'))",
        );

        DB::statement(
            'ALTER TABLE employees ADD CONSTRAINT chk_employees_commission_value CHECK (commission_value >= 0)',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
