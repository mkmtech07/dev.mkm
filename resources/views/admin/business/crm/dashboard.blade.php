@extends('layouts.admin')
@section('page-title', request()->routeIs('admin.business.crm.reports') ? 'CRM reports' : 'CRM dashboard')
@section('content')
    @include('admin.business.billing.errors')
    @unless($enabled)<p class="alert alert-info">CRM access has ended. These records are available for historical review.</p>@endunless
    @include('admin.business.crm.filters')
    @php
        $total = $states->sum();
        $open = $pipeline->where('kind', 'open');
        $money = fn ($value) => '₹'.\App\Services\Billing\BillingAmounts::format((int) $value);
    @endphp
    <div class="row g-3 mb-4">
        @foreach([
            'Leads' => $total, 'New leads' => $states->get('new', 0), 'Qualified leads' => $states->get('qualified', 0),
            'Converted leads' => $states->get('converted', 0), 'Lead conversion rate' => $total ? number_format(100 * $states->get('converted', 0) / $total, 1).'%' : '—',
            'Open opportunities' => $open->sum('total'), 'Weighted forecast' => $money($open->sum('weighted_minor')),
            'Won opportunities' => $pipeline->where('kind','won')->sum('total'), 'Won opportunity value' => $money($pipeline->where('kind','won')->sum('value_minor')),
            'Lost opportunities' => $pipeline->where('kind','lost')->sum('total'), 'Upcoming follow-ups' => $activity->follow_ups,
            'Overdue activities' => $activity->overdue, 'Completed activities' => $activity->complete,
        ] as $label => $value)
            <div class="col-6 col-lg-3"><div class="card content-card p-3 h-100"><span class="text-secondary">{{ $label }}</span><strong class="fs-5">{{ $value }}</strong></div></div>
        @endforeach
    </div>
    <p class="text-secondary">Forecast and won values are CRM estimates. Issued sales are reported in Billing.</p>
    <div class="d-flex gap-3 flex-wrap mb-3">
        <a href="{{ route('admin.business.crm.targets', [$tenant, ...request()->only(['branch_id','assigned_user_id'])]) }}">Sales target achievement</a>
        @if($attribution)<a href="{{ route('admin.business.crm.attribution', [$tenant, ...request()->only(['branch_id','assigned_user_id','from','to','pipeline_id'])]) }}">Quotation and invoice attribution</a>@endif
        @if($retention)<a href="{{ route('admin.business.crm.retention', [$tenant, ...request()->only(['branch_id','from','to'])]) }}">Customer retention</a>@endif
        @foreach(['leads' => 'Leads', 'opportunities' => 'Opportunities', 'activities' => 'Activities'] as $kind => $label)
            <a href="{{ route('admin.business.crm.list', [$tenant, $kind, ...request()->only(['from','to','branch_id','assigned_user_id','pipeline_id','search'])]) }}">{{ $label }}</a>
        @endforeach
    </div>
    @if($support)
        <section class="mb-4"><h2 class="h5">Customer support</h2><div class="row g-2">
            @foreach(['open' => ['Open tickets', $support->open_total], 'unassigned' => ['Unassigned tickets', $support->unassigned],
                'response' => ['Overdue first responses', $support->overdue_response], 'resolution' => ['Overdue resolutions', $support->overdue_resolution],
                'resolved' => ['Recently resolved', $support->recently_resolved]] as $view => [$label, $value])
                <div class="col-6 col-lg"><div class="card content-card p-3 h-100"><a href="{{ route('admin.business.crm.support.index', [$tenant, ...request()->only(['branch_id','assigned_user_id','from','to']), 'view' => $view]) }}">{{ $label }}</a><strong>{{ $value }}</strong></div></div>
            @endforeach
        </div></section>
    @endif
    <section class="card content-card p-3 mb-4">
        <h2 class="h5">Current sales targets</h2>
        @forelse($targetSummary as $target)
            @php($lastDay = \Illuminate\Support\Carbon::parse($target->ends_before, 'UTC')->timezone(\App\Services\Billing\Gst::TIMEZONE)->subDay())
            <p class="mb-1"><strong>{{ ucfirst($target->period) }}</strong> · {{ $money($target->won_minor) }} won / {{ $money($target->target_minor) }} target
                @if($target->target_minor > 0) · {{ number_format(100 * $target->won_minor / $target->target_minor, 1) }}% achieved @endif
                · through {{ $lastDay->format('d M Y') }} IST</p>
        @empty<p class="mb-0">No targets in scope for the selected period.</p>@endforelse
    </section>
    <div class="row g-3">
        @foreach([
            ['Leads by source', $sources, fn ($row) => [$row->name, $row->total]],
            ['Leads by status', $states->map(fn ($count, $name) => (object) ['name' => ucfirst($name), 'total' => $count]), fn ($row) => [$row->name, $row->total]],
            ['Sales stages', $pipeline, fn ($row) => [$row->name, $row->total.' · '.$money($row->kind === 'open' ? $row->weighted_minor : $row->value_minor)]],
            ['Lead assignment', $leadsByAssignee, fn ($row) => [$row->name, $row->converted.' converted of '.$row->total]],
            ['Salesperson performance', $performance, fn ($row) => [$row->name, $row->won.' won of '.$row->total.' · '.$money($row->won_minor)]],
            ['Loss reasons', $lost, fn ($row) => [$row->lost_reason, $row->total]],
        ] as [$section, $records, $format])
            <section class="col-lg-6"><div class="card content-card p-3 h-100">
                <h2 class="h5">{{ $section }}</h2>
                <ul class="list-group list-group-flush">
                    @forelse($records as $row)
                        @php([$label, $amount] = $format($row))
                        <li class="list-group-item p-2 d-flex justify-content-between gap-3"><span class="text-break">{{ $label }}</span><strong>{{ $amount }}</strong></li>
                    @empty
                        <li class="list-group-item px-0">No matching records.</li>
                    @endforelse
                </ul>
            </div></section>
        @endforeach
    </div>
@endsection
