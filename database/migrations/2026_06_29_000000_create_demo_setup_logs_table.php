<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_setup_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('demo_type')->nullable()->index();
            $table->foreignId('target_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->enum('mode', ['append', 'replace'])->default('append')->index();
            $table->json('selected_modules')->nullable();
            $table->json('seeded_counts')->nullable();
            $table->json('skipped_modules')->nullable();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending')->index();
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['demo_type', 'status']);
            $table->index(['target_tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_setup_logs');
    }
};
