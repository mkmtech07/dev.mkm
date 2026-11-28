@extends('layouts.admin')
@section('title', 'My HR Payroll')
@section('page-title', 'My HR Payroll')
@section('content')
@include('admin.business.billing.errors')
<a class="btn btn-outline-secondary mb-3" href="{{ route('admin.business.hr.me.index', $tenant) }}">My HR</a>
<h2 class="h5">My salary history</h2>
@include('admin.business.payroll.statement-list', ['personal' => true])
<h2 class="h5">My advances and loans</h2>
@include('admin.business.payroll.financing-list', ['rows' => $financing, 'personal' => true])
@include('admin.business.payroll.financing-form', ['personal' => true])
<h2 class="h5">My payments, recoveries and repayments</h2>
@include('admin.business.payroll.event-list', ['personal' => true])
@endsection
