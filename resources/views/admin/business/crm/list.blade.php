@extends('layouts.admin')
@section('page-title', $calendar ? 'CRM calendar' : ucfirst($kind))
@section('content')
    @include('admin.business.billing.errors')
    <div class="d-flex flex-wrap gap-2 mb-3">
        @if($write)
            <a class="btn btn-primary" href="{{ $isActivity ? route('admin.business.crm.activity.create', $tenant) : route('admin.business.crm.create', [$tenant, $kind]) }}">
                New {{ match($kind) {'leads' => 'lead', 'opportunities' => 'opportunity', default => 'activity'} }}
            </a>
        @endif
        <a class="btn btn-outline-secondary" href="{{ route('admin.business.crm.export', [$tenant, $kind, ...request()->only(['search','from','to','branch_id','assigned_user_id','pipeline_id','status','source_id','kind']), ...($period ? ['from' => $period[0], 'to' => $period[1]] : [])]) }}">Export CSV</a>
        @if($kind === 'opportunities')<a class="btn btn-outline-secondary" href="{{ route('admin.business.crm.board', $tenant) }}">Sales pipeline</a>@endif
    </div>
    @include('admin.business.crm.filters')
    @if($calendar)<h2 class="h5">{{ $period[0] }} to {{ $period[1] }} (IST)</h2>@endif
    <div class="card content-card table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>{{ $isActivity ? 'Activity' : 'Record' }}</th><th>Branch</th><th>Assigned to</th><th>{{ $kind === 'opportunities' ? 'Stage' : 'Status' }}</th><th>{{ $isActivity ? 'Schedule (IST)' : 'Value (INR)' }}</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td>
                    @if($isActivity)
                        <a href="{{ route('admin.business.crm.activity.show', [$tenant, $row->id]) }}">{{ $row->subject }}</a>
                        <div class="small text-secondary">{{ \App\Services\Crm\CrmActivities::KINDS[$row->kind] }}</div>
                    @else
                        <a href="{{ route('admin.business.crm.record', [$tenant, $kind, $row->id]) }}">{{ $row->name }}</a>
                        <div class="small text-secondary">{{ $row->reference }} @if(isset($row->source)) · {{ $row->source }} @endif</div>
                    @endif
                </td>
                <td>{{ $row->branch_name }}</td><td>{{ $row->salesperson }}</td><td>{{ $row->stage ?? ucfirst($row->status) }}</td>
                <td>{{ $isActivity ? str_replace('T', ' ', \App\Services\Crm\CrmSales::local($row->scheduled_at)) : \App\Services\Billing\BillingAmounts::format($row->value_minor) }}</td>
            </tr>
        @empty
            <tr><td colspan="5">No records match these filters.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-3">{{ $rows->links() }}</div>
@endsection
