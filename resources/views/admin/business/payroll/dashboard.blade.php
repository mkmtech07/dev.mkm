@extends('layouts.admin')
@section('title', 'Payroll Dashboard')
@section('page-title', 'Payroll Dashboard')
@section('content')
@include('admin.business.billing.errors')
<p>Payroll period {{ substr($metrics['period'], 0, 7) }}</p>
<div class="row g-3 mb-4">
    @foreach(['Eligible employees' => $metrics['eligible'], 'Pending run approvals' => $metrics['pending_approval'], 'Gross earnings' => $metrics['monthly']->gross,
        'Employee deductions' => $metrics['monthly']->deductions, 'Employer contributions' => $metrics['monthly']->employer, 'Employer cost' => $metrics['monthly']->total_cost,
        'Net payable' => $metrics['monthly']->net, 'Paid this payroll period' => $metrics['monthly']->paid, 'Outstanding salaries' => $metrics['outstanding_salary'],
        'Outstanding advances' => $metrics['advances'], 'Outstanding loans' => $metrics['loans'], 'Statutory liabilities' => $metrics['statutory']] as $label => $value)
        <div class="col-6 col-lg-3"><div class="card content-card p-3 h-100">
            <div>{{ $label }}</div>
            <strong>{{ $loop->index < 2 ? $value : '₹'.number_format($value / 100, 2) }}</strong>
        </div></div>
    @endforeach
</div>
<h2 class="h5">Current run status</h2>
@forelse($metrics['run_status'] as $status => $count)
    <p>{{ ucfirst($status) }} · {{ $count }}</p>
@empty
    <p>No runs this period.</p>
@endforelse
<a class="btn btn-primary" href="{{ route('admin.business.payroll.runs', $tenant) }}">Open payroll runs</a>
@endsection
