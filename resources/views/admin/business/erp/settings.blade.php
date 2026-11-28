@extends('layouts.admin')
@section('title', 'ERP Settings')
@section('page-title', 'ERP Settings')
@section('content')
@include('admin.business.erp.feedback')
<form method="post" action="{{ route('admin.business.erp.settings.update', $tenant) }}" class="card content-card p-3">
    @include('admin.business.erp.scope')
    <div class="row g-3">
        @include('admin.business.erp.fields', ['fields' => [
            'dashboard_period' => ['Default dashboard window', ['month' => 'Current month', 'financial_year' => 'Current financial year'], $preferences['dashboard_period']],
            'budget_warning_percent' => ['Budget warning threshold (%)', 'number', $preferences['budget_warning_percent']],
            'budget_fiscal_month' => ['Financial year start month without Accounting (1–12)', 'number', $preferences['budget_fiscal_month']],
            'procurement_filter' => ['Default procurement filter', ['suggested' => 'Recommended', 'target' => 'At or below target', 'all' => 'All tracked items'], $preferences['procurement_filter']],
            'project_prefix' => ['Project code prefix', 'text', $preferences['project_prefix']],
            'require_finished_tasks' => ['Require finished tasks to complete project', [1 => 'Yes', 0 => 'No'], (int) $preferences['require_finished_tasks']],
            'asset_prefix' => ['Asset code prefix', 'text', $preferences['asset_prefix']],
            'asset_life_months' => ['Default straight-line useful life (months)', 'number', $preferences['asset_life_months']],
            'reminders_enabled' => ['In-app reminders', [1 => 'Enabled', 0 => 'Disabled'], (int) $preferences['reminders_enabled']],
            'reminder_lead_days' => ['Deadline reminder lead days', 'number', $preferences['reminder_lead_days']],
        ]])
    </div>
    <div><button class="btn btn-primary">Save settings</button></div>
</form>
@endsection
