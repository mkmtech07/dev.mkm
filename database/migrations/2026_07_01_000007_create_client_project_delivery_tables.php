<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_projects', function (Blueprint $table): void {
            $table->id();
            $table->string('project_no')->nullable()->unique();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('proposal_id')->nullable()->constrained('proposals')->nullOnDelete();
            $table->unsignedBigInteger('client_requirement_id')->nullable()->index();
            $table->foreignId('service_package_id')->nullable()->constrained('service_packages')->nullOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('client_name');
            $table->string('client_business_name')->nullable();
            $table->string('client_phone', 30)->nullable();
            $table->string('client_email')->nullable();
            $table->string('project_title');
            $table->string('project_type', 100)->nullable();
            $table->string('package_name')->nullable();
            $table->longText('project_summary')->nullable();
            $table->enum('current_stage', [
                'lead_received',
                'proposal_sent',
                'proposal_accepted',
                'advance_paid',
                'requirement_collected',
                'design_started',
                'development_started',
                'demo_sent',
                'revision',
                'final_delivery',
                'payment_completed',
                'maintenance_active',
                'completed',
                'cancelled',
            ])->default('lead_received')->index();
            $table->enum('priority', ['low', 'medium', 'high', 'urgent'])->default('medium')->index();
            $table->enum('payment_status', ['unpaid', 'advance_paid', 'partial_paid', 'paid', 'refunded', 'cancelled'])->default('unpaid')->index();
            $table->decimal('total_amount', 12, 2)->nullable();
            $table->decimal('advance_amount', 12, 2)->nullable();
            $table->decimal('paid_amount', 12, 2)->nullable();
            $table->decimal('due_amount', 12, 2)->nullable();
            $table->date('start_date')->nullable();
            $table->date('expected_delivery_date')->nullable()->index();
            $table->date('actual_delivery_date')->nullable();
            $table->string('demo_url')->nullable();
            $table->string('final_url')->nullable();
            $table->string('admin_url')->nullable();
            $table->string('domain_name')->nullable();
            $table->string('hosting_provider')->nullable();
            $table->date('maintenance_start_date')->nullable();
            $table->date('maintenance_end_date')->nullable();
            $table->longText('internal_notes')->nullable();
            $table->longText('client_notes')->nullable();
            $table->enum('status', ['active', 'on_hold', 'completed', 'cancelled'])->default('active')->index();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'current_stage', 'expected_delivery_date'], 'client_projects_status_stage_delivery_idx');
            $table->index(['client_name', 'client_phone']);
            $table->index(['payment_status', 'due_amount']);
        });

        Schema::create('client_project_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('stage', 100)->nullable()->index();
            $table->enum('status', ['pending', 'in_progress', 'completed', 'cancelled'])->default('pending')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->integer('sort_order')->default(0)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('client_project_stage_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $table->string('from_stage', 100)->nullable();
            $table->string('to_stage', 100);
            $table->text('note')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('client_project_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_project_id')->constrained('client_projects')->cascadeOnDelete();
            $table->longText('note');
            $table->enum('note_type', ['internal', 'client', 'delivery', 'payment', 'revision'])->default('internal')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_project_notes');
        Schema::dropIfExists('client_project_stage_logs');
        Schema::dropIfExists('client_project_tasks');
        Schema::dropIfExists('client_projects');
    }
};
