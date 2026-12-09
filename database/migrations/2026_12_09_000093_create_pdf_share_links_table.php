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
        Schema::create('pdf_share_links', static function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('target_type', 25);
            $table->unsignedBigInteger('target_id');
            $table->string('format', 10)->default('a4');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('download_count')->default(0);
            $table->timestamp('last_downloaded_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'target_type', 'target_id'], 'pdf_links_branch_target_idx');
            $table->index(['expires_at', 'revoked_at'], 'pdf_links_expiry_idx');
        });

        DB::statement(
            "ALTER TABLE pdf_share_links ADD CONSTRAINT chk_pdf_share_links_enums CHECK (target_type IN ('invoice', 'service_order') AND format IN ('a4', '80mm'))",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_share_links');
    }
};
