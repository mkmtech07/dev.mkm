<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->string('proration', 12)->default('calendar');
            $table->boolean('separate_approval')->default(true);
            $table->boolean('allow_upi')->default(false);
            $table->timestamps();
        });
        Schema::create('payroll_components', function (Blueprint $table): void {
            $this->owned($table);
            $table->string('code', 24);
            $table->string('name', 100);
            $table->string('category', 24);
            $table->string('kind', 16);
            $table->boolean('active')->default(true);
            $table->date('effective_on')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unique(['tenant_id', 'code']);
        });
        Schema::create('payroll_structures', function (Blueprint $table): void {
            $this->owned($table);
            $table->string('name', 100);
            $table->date('effective_on');
            $table->boolean('active')->default(true);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'name', 'effective_on']);
        });
        Schema::create('payroll_structure_lines', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'structure_id', 'payroll_structures', 'structure_line_structure');
            $this->link($table, 'component_id', 'payroll_components', 'structure_line_component');
            $table->string('basis', 16);
            $table->unsignedBigInteger('value');
            $table->unique(['tenant_id', 'structure_id', 'component_id'], 'payroll_structure_component_unique');
        });
        Schema::create('payroll_assignments', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'employee_id', 'hr_employees', 'assignment_employee');
            $this->link($table, 'structure_id', 'payroll_structures', 'assignment_structure');
            $table->date('effective_on');
            $table->string('reason', 500);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'employee_id', 'effective_on'], 'payroll_assignment_unique');
        });
        Schema::create('payroll_statutory_rules', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'employee_id', 'hr_employees', 'rule_employee');
            $this->link($table, 'component_id', 'payroll_components', 'rule_component');
            $table->date('effective_on');
            $table->boolean('eligible');
            $table->string('basis', 250);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'employee_id', 'component_id', 'effective_on'], 'payroll_rule_unique');
        });
        Schema::create('payroll_runs', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'branch_id', 'tenant_branches', 'run_branch', true);
            $table->unsignedBigInteger('scope_id');
            $table->date('period');
            $table->string('status', 16);
            $table->json('warnings')->nullable();
            $table->json('employee_selection')->nullable();
            $table->string('calculation_hash', 64)->nullable();
            $table->date('open_period')->nullable()->virtualAs("case when status <> 'finalized' then period else null end");
            $table->unique(['tenant_id', 'scope_id', 'open_period'], 'payroll_one_open_run');
            $table->index(['tenant_id', 'branch_id', 'status', 'period'], 'payroll_run_scope_idx');
        });
        Schema::create('payroll_financing', function (Blueprint $table): void {
            $this->owned($table);
            $this->employeeScope($table, 'financing');
            $table->string('kind', 12);
            $table->string('status', 16);
            $table->unsignedBigInteger('principal_minor');
            $table->unsignedTinyInteger('installment_count');
            $table->date('first_period');
            $table->string('reason', 500);
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->index(['tenant_id', 'branch_id', 'status']);
        });
        Schema::create('payroll_installments', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'financing_id', 'payroll_financing', 'installment_financing');
            $table->date('period');
            $table->unsignedBigInteger('amount_minor');
            $table->unique(['tenant_id', 'financing_id', 'period']);
        });
        Schema::create('payroll_recovery_reviews', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'run_id', 'payroll_runs', 'recovery_review_run');
            $this->link($table, 'financing_id', 'payroll_financing', 'recovery_review_finance');
            $table->unsignedBigInteger('amount_minor');
            $table->string('reason', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'run_id', 'financing_id'], 'payroll_recovery_review_unique');
        });
        Schema::create('payroll_commissions', function (Blueprint $table): void {
            $this->owned($table);
            $this->employeeScope($table, 'commission');
            $this->link($table, 'run_id', 'payroll_runs', 'commission_run');
            $this->link($table, 'invoice_id', 'sales_invoices', 'commission_invoice');
            $table->unsignedBigInteger('amount_minor');
            $table->json('source');
            $table->string('reason', 500);
            $table->foreignId('approved_by')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'invoice_id']);
            $table->index(['tenant_id', 'run_id', 'employee_id']);
        });
        Schema::create('payroll_inputs', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'run_id', 'payroll_runs', 'input_run');
            $this->link($table, 'employee_id', 'hr_employees', 'input_employee');
            $this->link($table, 'component_id', 'payroll_components', 'input_component');
            $table->unsignedBigInteger('amount_minor');
            $table->string('basis', 250);
            $table->string('reason', 500);
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'run_id', 'employee_id', 'component_id'], 'payroll_input_unique');
        });
        Schema::create('payroll_statements', function (Blueprint $table): void {
            $this->owned($table);
            $this->employeeScope($table, 'statement');
            $this->link($table, 'run_id', 'payroll_runs', 'statement_run');
            $this->link($table, 'original_id', 'payroll_statements', 'statement_original', true);
            $table->string('supplement_key', 64)->nullable();
            $table->date('period');
            $table->string('kind', 12)->default('regular');
            $table->boolean('cross_branch')->default(false);
            $table->string('employee_code', 32);
            $table->string('employee_name', 150);
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('department', 100)->nullable();
            $table->string('designation', 100)->nullable();
            $table->json('inputs');
            foreach (['gross', 'deductions', 'employer'] as $amount) {
                $table->unsignedBigInteger($amount.'_minor');
            }
            $table->bigInteger('net_minor');
            $table->dateTime('finalized_at')->nullable();
            $table->unique(['tenant_id', 'original_id', 'supplement_key'], 'payroll_supplement_unique');
            $table->index(['tenant_id', 'employee_id', 'period'], 'payroll_statement_employee_period');
            $table->index(['tenant_id', 'branch_id', 'period', 'finalized_at'], 'payroll_statement_branch_period');
        });
        Schema::create('payroll_finalized_periods', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'employee_id', 'hr_employees', 'final_period_employee');
            $this->link($table, 'statement_id', 'payroll_statements', 'final_period_statement');
            $table->date('period');
            $table->unique(['tenant_id', 'employee_id', 'period'], 'payroll_finalized_employee_period');
        });
        Schema::create('payroll_lines', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'statement_id', 'payroll_statements', 'line_statement');
            $table->string('code', 32);
            $table->string('name', 100);
            $table->string('kind', 16);
            $table->string('category', 24);
            $table->unsignedBigInteger('amount_minor');
            $table->json('basis');
        });
        Schema::create('payroll_events', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'branch_id', 'tenant_branches', 'event_branch');
            $this->link($table, 'statement_id', 'payroll_statements', 'event_statement', true);
            $this->link($table, 'financing_id', 'payroll_financing', 'event_financing', true);
            $this->link($table, 'line_id', 'payroll_lines', 'event_line', true);
            $this->link($table, 'reverses_id', 'payroll_events', 'event_reverses', true);
            $table->string('kind', 24);
            $table->string('reference', 96);
            $table->date('event_on');
            $table->bigInteger('amount_minor');
            $table->string('method', 16)->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('entries');
            $table->unique(['tenant_id', 'kind', 'reference']);
            $table->unique(['tenant_id', 'reverses_id']);
            $table->index(['tenant_id', 'statement_id', 'kind']);
            $table->index(['tenant_id', 'financing_id', 'kind']);
            $table->index(['tenant_id', 'branch_id', 'event_on']);
        });
        Schema::create('payroll_audit', function (Blueprint $table): void {
            $this->owned($table);
            $table->string('subject', 24);
            $table->unsignedBigInteger('subject_id');
            $table->string('action', 24);
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->json('details');
            $table->index(['tenant_id', 'subject', 'subject_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['payroll_audit', 'payroll_events', 'payroll_lines', 'payroll_finalized_periods', 'payroll_statements',
            'payroll_inputs', 'payroll_commissions', 'payroll_recovery_reviews', 'payroll_installments', 'payroll_financing', 'payroll_runs',
            'payroll_statutory_rules', 'payroll_assignments', 'payroll_structure_lines', 'payroll_structures',
            'payroll_components', 'payroll_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function owned(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
        $table->unique(['tenant_id', 'id']);
        $table->timestamps();
    }

    private function employeeScope(Blueprint $table, string $key): void
    {
        $this->link($table, 'employee_id', 'hr_employees', $key.'_employee');
        $this->link($table, 'branch_id', 'tenant_branches', $key.'_branch');
    }

    private function link(Blueprint $table, string $column, string $target, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $table->index(['tenant_id', $column], 'payroll_'.$key.'_idx');
        $table->foreign(['tenant_id', $column], 'payroll_'.$key.'_fk')->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
    }
};
