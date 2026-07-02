<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restore_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('file_name')->nullable();
            $table->string('file_path')->nullable();
            $table->enum('restore_type', ['content_import', 'backup_restore', 'tenant_restore'])->default('content_import')->index();
            $table->foreignId('target_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->enum('mode', ['preview', 'append', 'replace'])->default('preview')->index();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending')->index();
            $table->json('selected_modules')->nullable();
            $table->json('restored_counts')->nullable();
            $table->json('skipped_modules')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['restore_type', 'status', 'created_at']);
            $table->index(['target_tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_logs');
    }
};
