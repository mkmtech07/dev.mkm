@extends('layouts.admin')
@section('page-title', 'CRM reminders')
@section('content')
    <div class="card content-card list-group list-group-flush">
        @forelse($rows as $row)
            @php($url = match(true) {
                !empty($row->ticket_id) => route('admin.business.crm.support.show', [$tenant, $row->ticket_id]),
                (bool) $row->activity_id => route('admin.business.crm.activity.show', [$tenant, $row->activity_id]),
                default => route('admin.business.crm.record', [$tenant, $row->lead_id ? 'leads' : 'opportunities', $row->lead_id ?? $row->opportunity_id]),
            })
            <div class="list-group-item d-flex align-items-center justify-content-between gap-3">
                <div><a class="{{ $row->read_at ? '' : 'fw-bold' }}" href="{{ $url }}">{{ ucfirst(str_replace('_',' ', $row->kind)) }}</a>
                    <div class="small text-secondary">{{ str_replace('T', ' ', \App\Services\Crm\CrmSales::local($row->created_at)) }} IST</div>
                </div>
                @if($enabled && !$row->read_at)
                    <form method="POST" action="{{ route('admin.business.crm.reminder.read', [$tenant, $row->id]) }}">@csrf
                        <button class="btn btn-sm btn-outline-primary">Mark read</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="p-3 mb-0">No CRM reminders in this workspace scope.</p>
        @endforelse
    </div>
    <div class="mt-3">{{ $rows->links() }}</div>
@endsection
