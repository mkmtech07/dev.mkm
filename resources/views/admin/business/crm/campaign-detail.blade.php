@extends('layouts.admin')
@section('page-title', $record->name)
@section('content')
    @include('admin.business.billing.errors')
    <a href="{{ route('admin.business.crm.campaigns', $tenant) }}">Campaigns</a>
    @php($transitions = \App\Services\Crm\CrmCampaigns::TRANSITIONS[$record->status])
    <section class="card content-card p-3 my-3">
        <dl class="row mb-2">
            <dt class="col-sm-3">Status</dt><dd class="col-sm-9">{{ ucfirst($record->status) }}</dd>
            <dt class="col-sm-3">Channel</dt><dd class="col-sm-9">{{ \App\Services\Crm\CrmCustomers::CHANNELS[$record->channel] }}</dd>
            <dt class="col-sm-3">Dates</dt><dd class="col-sm-9">{{ $record->starts_on }} to {{ $record->ends_on }}</dd>
            <dt class="col-sm-3">Planned budget</dt><dd class="col-sm-9">₹{{ \App\Services\Billing\BillingAmounts::format((int) $record->budget_minor) }}</dd>
            <dt class="col-sm-3">Assigned to</dt><dd class="col-sm-9">{{ $assignee }}</dd>
            <dt class="col-sm-3">Segment</dt><dd class="col-sm-9">{{ $segment->name }}</dd>
        </dl>
        @if($record->description)<p class="text-break">{{ $record->description }}</p>@endif
        @if($transitions)
            <form action="{{ route('admin.business.crm.campaign.transition', [$tenant, $record->id]) }}" method="POST" class="d-flex flex-wrap gap-2 align-items-end">
                @csrf
                <label>Next status <select name="status" class="form-select" required>
                    @foreach($transitions as $state)<option value="{{ $state }}">{{ ucfirst($state) }}</option>@endforeach
                </select></label>
                <button class="btn btn-primary">Update status</button>
            </form>
        @endif
    </section>
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">Campaign attribution</h2>
        <p>{{ $leads }} leads · {{ $opportunities }} opportunities · {{ $won->total }} won · ₹{{ \App\Services\Billing\BillingAmounts::format((int) $won->value_minor) }} in won opportunity value</p>
        @if($transitions)
            <form action="{{ route('admin.business.crm.campaign.link', [$tenant, $record->id]) }}" method="POST" class="d-flex flex-wrap gap-2 align-items-end">
                @csrf
                <label>Record type <select name="kind" class="form-select"><option value="lead">Lead</option><option value="opportunity">Opportunity</option></select></label>
                <label>Record ID <input type="number" name="related_id" min="1" required class="form-control"></label>
                <button class="btn btn-outline-primary">Link record</button>
            </form>
        @endif
        <ul class="mb-0 mt-2">
            @foreach($linkedRecords as $link)
                <li><a href="{{ route('admin.business.crm.record', [$tenant, $link->lead_id ? 'leads' : 'opportunities', $link->lead_id ?? $link->opportunity_id]) }}">{{ $link->lead_reference ?? $link->opportunity_reference }}</a></li>
            @endforeach
        </ul>
        {{ $linkedRecords->links() }}
    </section>
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">Eligible recipients</h2>
        @if($recipients)
            <p>Contact permissions are checked when you open this list or download a CSV. Campaigns are tracked here for planning and attribution.</p>
            <a class="align-self-start" href="{{ route('admin.business.crm.campaign.export', [$tenant, $record->id]) }}">Export recipients as CSV</a>
            <div class="table-responsive"><table class="table"><thead><tr><th>Customer</th><th>Code</th><th>Contact</th></tr></thead><tbody>
                @forelse($recipients as $row)
                    <tr><td><a href="{{ route('admin.business.customers.show', [$tenant, $row->id]) }}">{{ $row->name }}</a></td><td>{{ $row->code }}</td><td>{{ $row->contact }}</td></tr>
                @empty<tr><td colspan="3">No customers currently match the segment and channel permissions.</td></tr>@endforelse
            </tbody></table></div>
            {{ $recipients->links() }}
        @else
            <p class="mb-0">This segment requires authorized Billing history.</p>
        @endif
    </section>
    <section class="card content-card p-3">
        <h2 class="h5">Campaign history</h2>
        <ul>
            @forelse($history as $event)
                @php($details = json_decode($event->details, true))
                <li>{{ ucfirst(str_replace('_', ' ', $event->action)) }} by {{ $event->actor }} on {{ \Illuminate\Support\Carbon::parse($event->created_at, 'UTC')->timezone(\App\Services\Billing\Gst::TIMEZONE)->format('d M Y H:i') }} IST
                    @isset($details['to']) · {{ ucfirst($details['from']) }} to {{ ucfirst($details['to']) }} @endisset
                </li>
            @empty<li>No recorded changes.</li>@endforelse
        </ul>
        {{ $history->links() }}
    </section>
@endsection
