<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_settings', function (Blueprint $table): void {
            $table->foreignId('tenant_id')->primary()->constrained()->restrictOnDelete();
            $table->boolean('self_service')->default(false);
            $table->boolean('employee_clock')->default(false);
            $table->timestamps();
        });

        foreach (['departments', 'designations'] as $kind) {
            Schema::create('hr_'.$kind, function (Blueprint $table) use ($kind): void {
                $this->owned($table);
                $this->link($table, 'branch_id', 'tenant_branches', $kind.'_branch', true);
                $table->string('name', 100);
                $table->string('code', 32);
                $table->boolean('active')->default(true);
                $table->unique(['tenant_id', 'code'], 'hr_'.$kind.'_code');
                $table->index(['tenant_id', 'branch_id', 'active'], 'hr_'.$kind.'_scope');
            });
        }

        Schema::create('hr_employees', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'branch_id', 'tenant_branches', 'employee_branch');
            $this->link($table, 'department_id', 'hr_departments', 'employee_department', true);
            $this->link($table, 'designation_id', 'hr_designations', 'employee_designation', true);
            $this->link($table, 'manager_id', 'hr_employees', 'employee_manager', true);
            $table->string('code', 32);
            $table->string('name', 160);
            $table->date('joined_on');
            $table->string('employment_type', 16);
            $table->string('status', 16);
            $table->date('effective_on');
            $table->text('personal')->nullable();
            $table->text('bank')->nullable();
            $table->text('statutory')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'branch_id', 'status', 'id'], 'hr_employee_scope');
            $table->index(['tenant_id', 'department_id', 'status'], 'hr_employee_department_status');
        });

        Schema::create('hr_employee_memberships', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'employee_id', 'hr_employees', 'employee_member_employee');
            $table->unsignedBigInteger('membership_id');
            $table->unique(['tenant_id', 'employee_id']);
            $table->unique(['tenant_id', 'membership_id']);
            $table->foreign(['tenant_id', 'membership_id'], 'hr_employee_member_fk')
                ->references(['tenant_id', 'id'])->on('tenant_memberships')->cascadeOnDelete();
        });

        Schema::create('hr_department_managers', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'department_id', 'hr_departments', 'department_manager_department');
            $this->link($table, 'employee_id', 'hr_employees', 'department_manager_employee');
            $table->unique(['tenant_id', 'department_id'], 'hr_department_one_manager');
        });

        Schema::create('hr_employment_history', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'employee_id', 'hr_employees', 'history_employee');
            $this->link($table, 'branch_id', 'tenant_branches', 'history_branch');
            $this->link($table, 'department_id', 'hr_departments', 'history_department', true);
            $this->link($table, 'designation_id', 'hr_designations', 'history_designation', true);
            $this->link($table, 'manager_id', 'hr_employees', 'history_manager', true);
            $table->date('effective_on');
            $table->string('employment_type', 16);
            $table->string('status', 16);
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('actor_id');
            $table->index(['tenant_id', 'employee_id', 'effective_on', 'id'], 'hr_history_effective');
        });

        Schema::create('hr_employee_documents', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'employee_id', 'hr_employees', 'document_employee');
            $table->string('kind', 12);
            $table->string('label', 120);
            $table->uuid('directory')->unique();
            $table->string('path');
            $table->unsignedBigInteger('uploaded_by');
            $table->index(['tenant_id', 'employee_id', 'kind', 'id'], 'hr_document_scope');
        });

        Schema::create('hr_audit_events', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'employee_id', 'hr_employees', 'audit_employee', true);
            // Retain the recorded actor even after the Workspace login is removed.
            $table->unsignedBigInteger('actor_id');
            $table->string('action', 48);
            $table->json('details');
            $table->index(['tenant_id', 'employee_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['hr_audit_events', 'hr_employee_documents', 'hr_employment_history', 'hr_department_managers',
            'hr_employee_memberships', 'hr_employees', 'hr_designations', 'hr_departments', 'hr_settings'] as $table) {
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

    private function link(Blueprint $table, string $column, string $target, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $table->index(['tenant_id', $column], 'hr_'.$key.'_idx');
        $table->foreign(['tenant_id', $column], 'hr_'.$key.'_fk')->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
    }
};
