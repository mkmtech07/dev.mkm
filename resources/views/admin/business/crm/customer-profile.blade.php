<section class="card content-card p-3 mt-3">
    <div class="d-flex flex-wrap justify-content-between gap-3">
        <h2 class="h5">CRM customer history</h2>
        <div class="d-flex gap-3 flex-wrap">
            @if($crmProfile['write'])<a href="{{ route('admin.business.crm.activity.create', [$tenant, 'customer_id' => $customer->id]) }}">Record activity</a>@endif
            @if($crmProfile['accounting'])<a href="{{ route('admin.business.accounting.report', [$tenant, 'customers', 'party' => $customer->id]) }}">Accounting statement</a>@endif
        </div>
    </div>
    <div class="row g-3">
        @foreach(['leads' => 'Converted leads', 'opportunities' => 'Opportunities'] as $kind => $label)
            <div class="col-md-6">
                <h3 class="h6">{{ $label }}</h3>
                <ul class="mb-2">
                    @forelse($crmProfile[$kind] as $record)
                        <li><a href="{{ route('admin.business.crm.record', [$tenant, $kind, $record->id]) }}">{{ $record->name }}</a> · {{ $record->reference }}</li>
                    @empty<li>No records in this workspace scope.</li>@endforelse
                </ul>
                {{ $crmProfile[$kind]->links() }}
            </div>
        @endforeach
        @if($crmProfile['pos'] !== null)
            <div class="col-md-6"><h3 class="h6">POS purchases</h3><ul>
                @forelse($crmProfile['pos'] as $record)
                    <li><a href="{{ route('admin.business.pos.transactions.show', [$tenant, $record->id]) }}">POS sale #{{ $record->id }}</a> · {{ $record->sale_date }}</li>
                @empty<li>No recorded POS purchases in this scope.</li>@endforelse
            </ul>{{ $crmProfile['pos']->links() }}</div>
        @endif
        @if($crmProfile['online'] !== null)
            <div class="col-md-6"><h3 class="h6">Online orders</h3><ul>
                @forelse($crmProfile['online'] as $record)
                    <li><a href="{{ route('admin.business.ecommerce.order', [$tenant, $record->id]) }}">{{ $record->number }}</a> · {{ ucfirst($record->status) }}</li>
                @empty<li>No online orders in this scope.</li>@endforelse
            </ul>{{ $crmProfile['online']->links() }}</div>
        @endif
    </div>
</section>
@include('admin.business.crm.customer-communications', ['communications' => $crmProfile['communications']])
@if($crmProfile['support'] !== null)
    <section class="card content-card p-3 mt-3">
        <h2 class="h5"><a href="{{ route('admin.business.crm.support.index', [$tenant, 'customer_id' => $customer->id]) }}">Customer support history</a></h2>
        <ul class="mb-0">
            @forelse($crmProfile['support'] as $ticket)
                <li><a href="{{ route('admin.business.crm.support.show', [$tenant, $ticket->id]) }}">{{ $ticket->reference }} · {{ $ticket->subject }}</a> · {{ \App\Services\Crm\SupportTickets::label($ticket->status) }}</li>
            @empty<li>No support tickets in this scope.</li>@endforelse
        </ul>
        {{ $crmProfile['support']->links() }}
    </section>
@endif
@include('admin.business.crm.activity-timeline', ['activities' => $crmProfile['activities']])
