<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_shifts', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'branch_id', 'tenant_branches', 'shift_branch', true);
            $table->string('name', 100);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('break_minutes');
            $table->unsignedSmallInteger('grace_minutes');
            $table->unsignedTinyInteger('working_days');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('active')->default(true);
            $table->index(['tenant_id', 'branch_id', 'active', 'starts_on']);
        });

        Schema::create('hr_shift_assignments', function (Blueprint $table): void {
            $this->forEmployee($table, 'shift_assignment');
            $this->link($table, 'shift_id', 'hr_shifts', 'assignment_shift');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->date('active_start')->nullable()->virtualAs('case when cancelled_at is null then starts_on else null end');
            $table->unsignedBigInteger('actor_id');
            $table->unique(['tenant_id', 'employee_id', 'active_start'], 'hr_shift_assignment_start');
            $table->index(['tenant_id', 'employee_id', 'starts_on']);
            $table->index(['tenant_id', 'branch_id', 'starts_on']);
        });

        Schema::create('hr_holidays', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'branch_id', 'tenant_branches', 'holiday_branch', true);
            $table->unsignedBigInteger('calendar_key');
            $table->date('holiday_on');
            $table->string('name', 120);
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'calendar_key', 'holiday_on'], 'hr_holiday_calendar_day');
            $table->index(['tenant_id', 'active', 'holiday_on']);
        });

        Schema::create('hr_attendance', function (Blueprint $table): void {
            $this->forEmployee($table, 'attendance');
            $this->link($table, 'shift_id', 'hr_shifts', 'attendance_shift', true);
            $table->date('work_date');
            $table->dateTime('scheduled_start')->nullable();
            $table->dateTime('scheduled_end')->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->unsignedSmallInteger('grace_minutes')->default(0);
            $table->string('status', 16);
            $table->string('origin', 10);
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->unsignedSmallInteger('worked_minutes')->nullable();
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_minutes')->default(0);
            $table->unsignedSmallInteger('overtime_minutes')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->unique(['tenant_id', 'employee_id', 'work_date'], 'hr_attendance_employee_day');
            $table->index(['tenant_id', 'branch_id', 'work_date', 'status'], 'hr_attendance_branch_day');
        });

        Schema::create('hr_attendance_corrections', function (Blueprint $table): void {
            $this->forEmployee($table, 'attendance_correction');
            $this->link($table, 'attendance_id', 'hr_attendance', 'correction_attendance');
            $table->unsignedInteger('attendance_version');
            $table->string('status', 12);
            $table->json('proposal');
            $table->string('reason', 500);
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->index(['tenant_id', 'branch_id', 'status', 'id'], 'hr_correction_queue');
            $table->index(['tenant_id', 'attendance_id', 'status'], 'hr_correction_subject');
        });

        Schema::create('hr_leave_types', function (Blueprint $table): void {
            $this->owned($table);
            $table->string('code', 24);
            $table->string('name', 100);
            $table->boolean('paid');
            $table->boolean('allow_overdraw')->default(false);
            $table->unsignedSmallInteger('annual_units')->default(0);
            $table->unsignedSmallInteger('carry_units')->default(0);
            $table->boolean('active')->default(true);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('hr_leave_requests', function (Blueprint $table): void {
            $this->forEmployee($table, 'leave_request');
            $this->link($table, 'leave_type_id', 'hr_leave_types', 'request_type');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('half_day');
            $table->boolean('paid');
            $table->unsignedSmallInteger('units');
            $table->string('status', 12);
            $table->string('reason', 500);
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->index(['tenant_id', 'employee_id', 'status', 'starts_on', 'ends_on'], 'hr_leave_request_overlap');
            $table->index(['tenant_id', 'branch_id', 'status', 'id'], 'hr_leave_request_queue');
        });

        Schema::create('hr_leave_days', function (Blueprint $table): void {
            $this->owned($table);
            $this->link($table, 'leave_request_id', 'hr_leave_requests', 'leave_day_request');
            $table->date('leave_on');
            $table->unsignedTinyInteger('units');
            $table->unique(['tenant_id', 'leave_request_id', 'leave_on'], 'hr_leave_request_day');
            $table->index(['tenant_id', 'leave_on']);
        });

        Schema::create('hr_leave_balance_events', function (Blueprint $table): void {
            $this->forEmployee($table, 'leave_balance_event');
            $this->link($table, 'leave_type_id', 'hr_leave_types', 'balance_type');
            $this->link($table, 'leave_request_id', 'hr_leave_requests', 'balance_request', true);
            $table->unsignedSmallInteger('year');
            $table->smallInteger('units');
            $table->string('kind', 16);
            $table->string('occurrence', 50)->nullable();
            $table->string('reason', 500);
            $table->unsignedBigInteger('actor_id');
            $table->unique(['tenant_id', 'employee_id', 'leave_type_id', 'year', 'occurrence'], 'hr_leave_balance_once');
            $table->index(['tenant_id', 'employee_id', 'leave_type_id', 'year'], 'hr_leave_balance_scope');
            $table->index(['tenant_id', 'branch_id', 'year']);
        });

        Schema::create('hr_profile_corrections', function (Blueprint $table): void {
            $this->forEmployee($table, 'profile_correction');
            $table->unsignedInteger('employee_version');
            $table->text('proposal');
            $table->string('status', 12);
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->index(['tenant_id', 'branch_id', 'status', 'id'], 'hr_profile_correction_queue');
        });
    }

    public function down(): void
    {
        foreach (['hr_profile_corrections', 'hr_leave_balance_events', 'hr_leave_days', 'hr_leave_requests', 'hr_leave_types',
            'hr_attendance_corrections', 'hr_attendance', 'hr_holidays', 'hr_shift_assignments', 'hr_shifts'] as $table) {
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

    private function forEmployee(Blueprint $table, string $key): void
    {
        $this->owned($table);
        $this->link($table, 'employee_id', 'hr_employees', $key.'_employee');
        $this->link($table, 'branch_id', 'tenant_branches', $key.'_branch');
    }

    private function link(Blueprint $table, string $column, string $target, string $key, bool $nullable = false): void
    {
        $table->unsignedBigInteger($column)->nullable($nullable);
        $table->index(['tenant_id', $column], 'hr_'.$key.'_idx');
        $table->foreign(['tenant_id', $column], 'hr_'.$key.'_fk')->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
    }
};
