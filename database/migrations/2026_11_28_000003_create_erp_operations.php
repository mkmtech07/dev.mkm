<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->json('preferences');
            $table->timestamps();
        });

        Schema::create('erp_cost_centers', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table, true);
            $table->string('code', 40);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $this->reference($table, 'operator_id', 'tenant_memberships', true);
            $this->reference($table, 'parent_id', 'erp_cost_centers', true);
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('erp_budgets', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table, true);
            $this->reference($table, 'cost_center_id', 'erp_cost_centers');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unique(['tenant_id', 'cost_center_id', 'starts_on']);
        });

        Schema::create('erp_budget_revisions', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'budget_id', 'erp_budgets');
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');
            $table->foreignId('prepared_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->unsignedBigInteger('active_budget_id')->nullable()->virtualAs("CASE WHEN status = 'active' THEN budget_id ELSE NULL END");
            $table->unique(['budget_id', 'version']);
            $table->unique('active_budget_id');
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('erp_budget_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'revision_id', 'erp_budget_revisions');
            $this->reference($table, 'account_id', 'accounting_accounts', true);
            $this->reference($table, 'expense_category_id', 'accounting_categories', true);
            $table->string('category', 100);
            $table->unsignedTinyInteger('month');
            $table->unsignedBigInteger('amount_minor');
            $table->unique(['revision_id', 'category', 'month'], 'erp_budget_allocation_period');
        });

        Schema::create('erp_cost_allocations', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'cost_center_id', 'erp_cost_centers');
            $this->reference($table, 'line_id', 'accounting_lines');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'line_id']);
        });

        Schema::create('erp_commitment_allocations', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'cost_center_id', 'erp_cost_centers');
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('line_id');
            $table->foreign(['tenant_id', 'order_id', 'line_id'], 'erp_commitment_purchase_fk')
                ->references(['tenant_id', 'order_id', 'id'])->on('purchase_order_lines')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'line_id']);
        });

        Schema::create('erp_projects', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table);
            $table->string('code', 40);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $this->reference($table, 'customer_id', 'tenant_customers', true);
            $this->reference($table, 'cost_center_id', 'erp_cost_centers', true);
            $this->reference($table, 'budget_revision_id', 'erp_budget_revisions', true);
            $this->reference($table, 'manager_id', 'tenant_memberships');
            $table->date('starts_on');
            $table->date('target_on');
            $table->date('completed_on')->nullable();
            $table->string('priority', 10);
            $table->string('status', 20)->default('planned');
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'branch_id', 'status', 'target_on'], 'erp_projects_deadlines');
        });

        Schema::create('erp_project_members', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $this->reference($table, 'project_id', 'erp_projects');
            $this->reference($table, 'membership_id', 'tenant_memberships');
            $table->primary(['project_id', 'membership_id']);
            $table->index(['membership_id', 'project_id']);
        });

        Schema::create('erp_milestones', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'project_id', 'erp_projects');
            $table->string('name', 150);
            $table->date('due_on');
        });

        Schema::create('erp_tasks', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'project_id', 'erp_projects');
            $this->reference($table, 'milestone_id', 'erp_milestones', true);
            $this->reference($table, 'crm_activity_id', 'crm_activities', true);
            $this->reference($table, 'assignee_id', 'tenant_memberships');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('priority', 10);
            $table->date('starts_on');
            $table->date('due_on');
            $table->date('completed_on')->nullable();
            $table->unsignedInteger('effort_minutes')->nullable();
            $table->string('status', 20)->default('todo');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unique(['tenant_id', 'project_id', 'id']);
            $table->unique(['tenant_id', 'crm_activity_id']);
            $table->index(['tenant_id', 'assignee_id', 'status', 'due_on'], 'erp_tasks_deadlines');
        });

        Schema::create('erp_task_dependencies', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('project_id');
            foreach (['task_id', 'requires_id'] as $column) {
                $table->unsignedBigInteger($column);
                $table->foreign(['tenant_id', 'project_id', $column], 'erp_dependency_'.$column.'_fk')
                    ->references(['tenant_id', 'project_id', 'id'])->on('erp_tasks')->restrictOnDelete();
            }
            $table->primary(['task_id', 'requires_id']);
        });

        Schema::create('erp_project_links', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'project_id', 'erp_projects');
            $table->string('source_type', 30);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'source_type', 'source_id'], 'erp_project_source_unique');
            $table->index(['project_id', 'source_type']);
        });

        Schema::create('erp_asset_categories', function (Blueprint $table): void {
            $this->identity($table);
            $table->string('name', 150);
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('erp_assets', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table);
            $this->reference($table, 'category_id', 'erp_asset_categories');
            $this->reference($table, 'employee_id', 'hr_employees', true);
            $this->reference($table, 'supplier_id', 'purchase_suppliers', true);
            $this->reference($table, 'purchase_invoice_id', 'purchase_invoices', true);
            $this->reference($table, 'acquisition_journal_id', 'accounting_journals', true);
            $table->string('code', 40);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('location', 150);
            $table->string('serial_number', 100)->nullable();
            $table->date('acquired_on');
            $table->date('warranty_until')->nullable();
            $table->date('maintenance_on')->nullable();
            $table->string('condition', 30);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('cost_minor');
            $table->unsignedBigInteger('residual_minor');
            $table->unsignedSmallInteger('life_months');
            $table->date('depreciates_on');
            $table->date('disposed_on')->nullable();
            $table->unsignedBigInteger('proceeds_minor')->nullable();
            $table->unsignedBigInteger('disposal_book_minor')->nullable();
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'branch_id', 'status']);
        });

        Schema::create('erp_asset_events', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'asset_id', 'erp_assets');
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 30);
            $table->date('event_on');
            $table->json('details');
            $table->index(['asset_id', 'event_on']);
        });

        Schema::create('erp_depreciation_periods', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table);
            $this->reference($table, 'asset_id', 'erp_assets');
            $this->reference($table, 'journal_id', 'accounting_journals', true);
            $table->date('period_on');
            $table->unsignedBigInteger('amount_minor');
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->unique(['asset_id', 'period_on']);
            $table->unique('journal_id');
            $table->index(['tenant_id', 'branch_id', 'posted_at']);
        });

        Schema::create('erp_attachments', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'project_id', 'erp_projects', true);
            $this->reference($table, 'task_id', 'erp_tasks', true);
            $this->reference($table, 'asset_id', 'erp_assets', true);
            $table->uuid('directory_key')->unique();
            $table->string('label', 120);
            $table->string('path', 255);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
        });

        Schema::create('erp_project_comments', function (Blueprint $table): void {
            $this->identity($table);
            $this->reference($table, 'project_id', 'erp_projects');
            $this->reference($table, 'task_id', 'erp_tasks', true);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
        });

        Schema::create('erp_audit_events', function (Blueprint $table): void {
            $this->identity($table);
            $table->string('subject', 30);
            $table->unsignedBigInteger('subject_id');
            $table->string('action', 30);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('details');
            $table->index(['tenant_id', 'subject', 'subject_id', 'id'], 'erp_audit_subject');
        });

        Schema::create('erp_reminders', function (Blueprint $table): void {
            $this->identity($table);
            $this->branch($table, true);
            $this->reference($table, 'membership_id', 'tenant_memberships');
            $table->foreignId('notification_id')->unique()->constrained('admin_notifications')->restrictOnDelete();
            $table->string('kind', 35);
            $table->unsignedBigInteger('subject_id')->default(0);
            $table->string('dedup_key', 64)->unique();
            $table->index(['tenant_id', 'membership_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        foreach (['reminders', 'audit_events', 'project_comments', 'attachments', 'depreciation_periods', 'asset_events', 'assets', 'asset_categories',
            'project_links', 'task_dependencies', 'tasks', 'milestones', 'project_members', 'projects', 'commitment_allocations', 'cost_allocations',
            'budget_allocations', 'budget_revisions', 'budgets', 'cost_centers', 'settings'] as $table) {
            Schema::dropIfExists('erp_'.$table);
        }
    }

    private function identity(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $table->unique(['tenant_id', 'id'], $table->getTable().'_identity');
        $table->timestamps();
    }

    private function branch(Blueprint $table, bool $nullable = false): void
    {
        $this->reference($table, 'branch_id', 'tenant_branches', $nullable);
    }

    private function reference(Blueprint $table, string $column, string $target, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $name = $table->getTable().'_'.$column.'_fk';
        $table->foreign(['tenant_id', $column], $name)->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
    }
};
