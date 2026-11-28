<section class="card content-card p-3 mt-3">
    <h2 class="h5">History</h2>
    <ul class="list-group list-group-flush">
        @forelse($history as $event)
            @php($details = json_decode($event->details, true))
            <li class="list-group-item px-0">
                <strong>{{ ucfirst(str_replace('_', ' ', $event->action)) }}</strong> · {{ $event->actor }} ·
                {{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($event->created_at)) }} IST
                @if(isset($details['from'], $details['to']))<div>{{ ucfirst($details['from']) }} to {{ ucfirst($details['to']) }}</div>@endif
                @if(isset($details['reason']) || isset($details['note']))<div>{{ $details['reason'] ?? $details['note'] }}</div>@endif
            </li>
        @empty
            <li class="list-group-item px-0">No events recorded.</li>
        @endforelse
    </ul>
    {{ $history->links() }}
</section>
