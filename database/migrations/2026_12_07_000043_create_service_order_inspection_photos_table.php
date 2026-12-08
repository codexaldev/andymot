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
        Schema::create('service_order_inspection_photos', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('service_order_id')->constrained('service_orders')->restrictOnDelete();
            $table->foreignId('inspection_id')->constrained('service_order_inspections')->restrictOnDelete();
            $table->string('disk', 20)->default('local');
            $table->string('path', 255);
            $table->string('mime_type', 50)->default('image/jpeg');
            $table->unsignedInteger('size_bytes');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->string('caption', 120)->nullable();
            $table->unsignedTinyInteger('sort_order')->default(1);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'service_order_id'], 'so_photos_branch_order_idx');
            $table->index(['inspection_id', 'sort_order'], 'so_photos_inspection_sort_idx');
        });

        DB::statement(
            "ALTER TABLE service_order_inspection_photos ADD CONSTRAINT chk_so_photos_constraints CHECK (disk = 'local' AND size_bytes > 0 AND width > 0 AND height > 0 AND sort_order BETWEEN 1 AND 4)",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('service_order_inspection_photos');
    }
};
