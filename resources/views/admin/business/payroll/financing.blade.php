@extends('layouts.admin')
@section('title', 'Employee Advances and Loans')
@section('page-title', 'Employee Advances and Loans')
@section('content')
@include('admin.business.billing.errors')
@if($enabled)
    @include('admin.business.payroll.financing-form', ['personal' => false])
@endif
@include('admin.business.payroll.financing-list', ['personal' => false])
@endsection
