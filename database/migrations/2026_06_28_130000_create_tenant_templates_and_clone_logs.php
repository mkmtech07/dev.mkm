<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('category')->nullable()->index();
            $table->foreignId('source_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('thumbnail')->nullable();
            $table->boolean('status')->default(true)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->integer('sort_order')->default(0)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'is_default', 'sort_order'], 'tenant_templates_display_index');
        });

        Schema::create('tenant_clone_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_template_id')->nullable()->constrained('tenant_templates')->nullOnDelete();
            $table->foreignId('source_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('target_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->enum('clone_type', ['template_to_tenant', 'tenant_to_tenant'])->default('template_to_tenant')->index();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending')->index();
            $table->json('selected_modules')->nullable();
            $table->json('cloned_counts')->nullable();
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['source_tenant_id', 'target_tenant_id'], 'tenant_clone_logs_tenants_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_clone_logs');
        Schema::dropIfExists('tenant_templates');
    }
};
