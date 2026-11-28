@extends('layouts.admin')
@section('title', $section === 'payslips' ? 'Payslips' : 'Salary Payments')
@section('page-title', $section === 'payslips' ? 'Payslips' : 'Salary Payments')
@section('content')
@include('admin.business.billing.errors')
@if(!$enabled)<p>Existing finalized payroll settlements.</p>@endif
@include('admin.business.payroll.statement-list', ['personal' => false, 'download' => $section === 'payslips'])
@endsection
