<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qa_checklist_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('project_type', 100)->nullable()->index();
            $table->boolean('status')->default(true)->index();
            $table->integer('sort_order')->default(0)->index();
            $this->nullableUserForeign($table, 'created_by');
            $this->nullableUserForeign($table, 'updated_by');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('qa_checklist_template_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('qa_checklist_template_id')
                ->constrained('qa_checklist_templates')
                ->cascadeOnDelete();
            $table->string('category', 100)->nullable()->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('priority', ['low', 'medium', 'high', 'critical'])->default('medium')->index();
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_required')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('qa_checklist_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('run_no')->nullable()->unique();
            $table->foreignId('qa_checklist_template_id')
                ->nullable()
                ->constrained('qa_checklist_templates')
                ->nullOnDelete();
            $this->nullableForeign($table, 'client_project_id', 'client_projects');
            $this->nullableForeign($table, 'tenant_id', 'tenants');
            $table->string('title');
            $table->string('project_name')->nullable();
            $table->string('website_url')->nullable();
            $table->string('admin_url')->nullable();
            $table->string('client_name')->nullable();
            $table->string('business_name')->nullable();
            $table->enum('status', ['draft', 'in_progress', 'passed', 'failed', 'needs_fix', 'approved', 'cancelled'])
                ->default('draft')
                ->index();
            $table->unsignedInteger('total_items')->default(0);
            $table->unsignedInteger('passed_items')->default(0);
            $table->unsignedInteger('failed_items')->default(0);
            $table->unsignedInteger('needs_fix_items')->default(0);
            $table->unsignedInteger('pending_items')->default(0);
            $table->unsignedInteger('not_applicable_items')->default(0);
            $table->longText('final_notes')->nullable();
            $this->nullableUserForeign($table, 'tested_by');
            $this->nullableUserForeign($table, 'approved_by');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $this->nullableUserForeign($table, 'created_by');
            $this->nullableUserForeign($table, 'updated_by');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['client_project_id', 'status']);
            $table->index(['tenant_id', 'status']);
            $table->index(['created_at', 'status']);
        });

        Schema::create('qa_checklist_run_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('qa_checklist_run_id')
                ->constrained('qa_checklist_runs')
                ->cascadeOnDelete();
            $table->string('category', 100)->nullable()->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('priority', ['low', 'medium', 'high', 'critical'])->default('medium')->index();
            $table->enum('status', ['pending', 'pass', 'fail', 'needs_fix', 'not_applicable'])->default('pending')->index();
            $table->text('note')->nullable();
            $table->text('fix_note')->nullable();
            $table->timestamp('tested_at')->nullable();
            $this->nullableUserForeign($table, 'tested_by');
            $table->integer('sort_order')->default(0)->index();
            $table->boolean('is_required')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_checklist_run_items');
        Schema::dropIfExists('qa_checklist_runs');
        Schema::dropIfExists('qa_checklist_template_items');
        Schema::dropIfExists('qa_checklist_templates');
    }

    private function nullableForeign(Blueprint $table, string $column, string $foreignTable): void
    {
        if (Schema::hasTable($foreignTable)) {
            $table->foreignId($column)->nullable()->constrained($foreignTable)->nullOnDelete();

            return;
        }

        $table->unsignedBigInteger($column)->nullable()->index();
    }

    private function nullableUserForeign(Blueprint $table, string $column): void
    {
        $this->nullableForeign($table, $column, 'users');
    }
};
