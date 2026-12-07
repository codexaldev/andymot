<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = (string) config('activitylog.table_name', 'activity_log');

        Schema::create($tableName, static function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('log_name', 100)->nullable();
            $table->text('description');
            $table->nullableMorphs('subject', 'subject');
            $table->string('event', 100)->nullable();
            $table->nullableMorphs('causer', 'causer');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->json('properties')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();

            $table->index('log_name');
            $table->index('event');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        $tableName = (string) config('activitylog.table_name', 'activity_log');

        Schema::dropIfExists($tableName);
    }
};
