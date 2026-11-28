@extends('layouts.admin')
@section('page-title', $record->name)
@section('content')
    @include('admin.business.billing.errors')
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="btn btn-outline-secondary" href="{{ route('admin.business.crm.list', [$tenant, $kind]) }}">All {{ $kind }}</a>
        @if($enabled)
            <a class="btn btn-outline-primary" href="{{ route('admin.business.crm.activity.create', [$tenant, $type.'_id' => $record->id]) }}">Add activity</a>
            @if($isLead ? !in_array($record->status, ['converted', 'archived'], true) : !$record->closed_at)
                <a class="btn btn-primary" href="{{ route('admin.business.crm.edit', [$tenant, $kind, $record->id]) }}">Edit {{ $type }}</a>
            @endif
            @if($isLead && !$related && in_array($record->status, ['qualified','converted'], true))
                <a class="btn btn-outline-primary" href="{{ route('admin.business.crm.create', [$tenant, 'opportunities', 'lead' => $record->id]) }}">Create opportunity</a>
            @endif
        @endif
    </div>
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">{{ $record->reference }}</h2>
        @if($isLead)
            <p>Status · {{ ucfirst($record->status) }}</p>
            <p>{{ collect([$record->company, $record->contact, $record->email, $record->phone, $record->alternate_phone])->filter()->implode(' · ') }}</p>
            @if($record->address)<p>{{ $record->address }}</p>@endif
            @if($record->follow_up_at)<p>Follow-up · {{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($record->follow_up_at)) }} IST</p>@endif
            @if($related)<p><a href="{{ route('admin.business.crm.record', [$tenant, 'opportunities', $related->id]) }}">Opportunity {{ $related->reference }}</a></p>@endif
        @else
            <p>Stage · {{ $stages->firstWhere('id', $record->stage_id)?->name ?? 'Retired stage' }}</p>
            @if($record->expected_on)<p>Expected close · {{ $record->expected_on }}</p>@endif
            @if($record->next_action)<p>Next action · {{ $record->next_action }}</p>@endif
            @if($record->lost_reason)<p>Loss reason · {{ $record->lost_reason }}</p>@endif
        @endif
        <p>Assigned user #{{ $record->assigned_user_id }} · {{ ucfirst($record->priority) }} priority · ₹{{ \App\Services\Billing\BillingAmounts::format($record->value_minor) }}</p>
        @if($record->customer_id)<p><a href="{{ route('admin.business.customers.show', [$tenant, $record->customer_id]) }}">Open customer record #{{ $record->customer_id }}</a></p>@endif
        @if($record->interests)<p>Interests · {{ $record->interests }}</p>@endif
        @if($record->notes)<p class="text-break">{{ $record->notes }}</p>@endif
    </section>
    @if($enabled && $isLead)
        @if($allowed = \App\Services\Crm\CrmSales::LEAD_STATES[$record->status])
            <form method="POST" action="{{ route('admin.business.crm.lead.state', [$tenant, $record->id]) }}" class="row g-2 align-items-end mb-3">
                @csrf
                <label class="col-md-3">New state<select class="form-select" name="status" required>
                    @foreach($allowed as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach
                </select></label>
                <label class="col-md-6">Reason<input class="form-control" name="reason" maxlength="500"></label>
                <div class="col-auto"><button class="btn btn-outline-primary">Update lead status</button></div>
            </form>
        @endif
        @if($record->status === 'qualified')
            <form method="POST" action="{{ route('admin.business.crm.lead.convert', [$tenant, $record->id]) }}" class="card content-card p-3 mb-3">
                @csrf
                <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <h2 class="h5">Convert lead</h2>
                <div class="row g-2 align-items-end">
                    <label class="col-md-5">Existing customer ID (leave blank to create a customer)
                        <input class="form-control" name="customer_id" type="number" min="1" value="{{ old('customer_id') }}">
                    </label>
                    @unless($related)
                        <label class="col-md-4">Optional new opportunity<select class="form-select" name="pipeline_id"><option value="">Customer only</option>
                            @foreach($pipelines as $pipeline)<option value="{{ $pipeline->id }}" @selected(old('pipeline_id') == $pipeline->id)>{{ $pipeline->name }}</option>@endforeach
                        </select></label>
                    @endunless
                    <div class="col-auto"><button class="btn btn-primary">Convert to customer</button></div>
                </div>
            </form>
        @endif
    @elseif($enabled && !$isLead && (!$record->closed_at || $canReopen))
        <form method="POST" action="{{ route('admin.business.crm.opportunity.move', [$tenant, $record->id]) }}" class="row g-2 align-items-end mb-3">
            @csrf
            <input type="hidden" name="version" value="{{ $record->version }}">
            <label class="col-md-4">Destination stage<select name="stage_id" class="form-select" required>
                @foreach($stages as $stage)
                    @if(!$record->closed_at || $stage->kind === 'open')
                        <option value="{{ $stage->id }}" @selected($record->stage_id === $stage->id)>{{ $stage->name }} · {{ $stage->probability }}%</option>
                    @endif
                @endforeach
            </select></label>
            <label class="col-md-5">Reason for loss or reopening<input name="reason" maxlength="500" class="form-control"></label>
            <div class="col-auto"><button class="btn btn-outline-primary">Move opportunity</button></div>
        </form>
    @endif
    @if($quotations !== null)
        <section class="card content-card p-3 mt-3">
            <h2 class="h5">Linked quotations and revisions</h2>
            @if($canQuote)
                <div class="d-flex flex-wrap gap-3 align-items-end mb-2">
                    <a class="btn btn-primary" href="{{ route('admin.business.quotations.create', [$tenant, 'crm_opportunity_id' => $record->id]) }}">Create quotation</a>
                    <form method="POST" class="d-flex flex-wrap gap-2 align-items-end" action="{{ route('admin.business.crm.opportunity.quote', [$tenant, $record->id]) }}">
                        @csrf
                        <label>Existing quotation ID<input class="form-control" type="number" name="quotation_id" min="1" required></label>
                        <button class="btn btn-outline-primary">Link quotation</button>
                    </form>
                </div>
            @endif
            <ul class="list-group list-group-flush">
                @forelse($quotations as $quote)
                    <li class="list-group-item px-0"><a href="{{ route('admin.business.quotations.show', [$tenant, $quote]) }}">{{ $quote->reference() }}</a>
                        · Revision {{ $quote->revision_number }} · {{ ucfirst($quote->effectiveStatus()) }}
                        @if($quote->invoice_id) · Invoice available from quotation details @endif
                    </li>
                @empty<li class="list-group-item px-0">No quotations linked.</li>@endforelse
            </ul>
            {{ $quotations->links() }}
        </section>
    @endif
    @include('admin.business.crm.activity-timeline')
    @include('admin.business.crm.history')
@endsection
