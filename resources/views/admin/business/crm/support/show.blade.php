@extends('layouts.admin')
@section('page-title', $ticket->subject)
@section('content')
    @include('admin.business.billing.errors')
    @php($base = 'admin.business.crm.support.')
    @php($params = [$tenant, $ticket->id])
    @php($finished = in_array($ticket->status, \App\Services\Crm\SupportTickets::FINISHED, true))
    @php($next = array_filter(\App\Services\Crm\SupportTickets::STATES[$ticket->status], fn ($status) => $enabled || $status !== 'reopened'))
    @php($local = fn ($value) => $value ? str_replace('T', ' ', \App\Services\Crm\CrmSales::local($value)).' IST' : 'Pending')
    <a href="{{ route($base.'index', $tenant) }}">All support tickets</a>
    <div class="row g-3 mt-1 mb-3">
        <section class="col-lg-6"><div class="card content-card p-3 h-100">
            <h2 class="h5">{{ $ticket->reference }}</h2>
            <p>{{ \App\Services\Crm\SupportTickets::label($ticket->status) }} · {{ ucfirst($ticket->priority) }} · {{ $category }} · {{ $assign ?? 'Unassigned or unavailable' }}</p>
            @unless($enabled)<p class="text-body-secondary">Existing ticket handling is available.</p>@endunless
            <dl class="row mb-0">
                <dt class="col-sm-6">Opened</dt><dd class="col-sm-6">{{ $local($ticket->created_at) }}</dd>
                @foreach(['response' => ['First response', 'first_response_at'], 'resolution' => ['Resolution', 'resolved_at']] as $key => [$label, $done])
                    @php($due = $ticket->{$key.'_due_at'})
                    @php($state = $ticket->{$done} ? ($ticket->{$done} <= $due ? 'Met' : 'Late') : ($finished ? 'Incomplete' : ($due < now()->toDateTimeString() ? 'Overdue' : ($due <= now()->addHour()->toDateTimeString() ? 'Due within one hour' : 'Pending'))))
                    <dt class="col-sm-6">{{ $label }} deadline</dt><dd class="col-sm-6">{{ $local($due) }} · {{ $state }}</dd>
                    <dt class="col-sm-6">{{ $label }} recorded</dt><dd class="col-sm-6">{{ $local($ticket->{$done}) }}</dd>
                @endforeach
                @if($ticket->closed_at)<dt class="col-sm-6">Closed</dt><dd class="col-sm-6">{{ $local($ticket->closed_at) }}</dd>@endif
            </dl>
            <ul class="mb-0">
                @if($customer)<li><a href="{{ route('admin.business.customers.show', [$tenant, $customer]) }}">{{ $customer->name }}</a></li>@endif
                @if($order)<li><a href="{{ route('admin.business.ecommerce.order', [$tenant, $order->id]) }}">Order {{ $order->number }} · returns and refunds</a></li>@endif
                @if($invoice)<li><a href="{{ route('admin.business.billing.invoices.show', [$tenant, $invoice]) }}">Invoice {{ $invoice->number ?? '#'.$invoice->id }} · payments and credits</a></li>@endif
            </ul>
        </div></section>
        <section class="col-lg-6"><div class="card content-card p-3 h-100">
            <h2 class="h5">Ticket actions</h2>
            @if($next)
                <form action="{{ route($base.'change', [...$params, 'status']) }}" method="post" class="row g-2 mb-2 align-items-end">@csrf
                    <input type="hidden" name="version" value="{{ $ticket->version }}">
                    <label class="col-sm-5">Status <select name="status" class="form-select">@foreach($next as $status)<option value="{{ $status }}">{{ \App\Services\Crm\SupportTickets::label($status) }}</option>@endforeach</select></label>
                    <label class="col-sm-7">Reason (required when reopening) <input name="reason" class="form-control" maxlength="500"></label>
                    <div class="col-12"><button class="btn btn-outline-primary">Update status</button></div>
                </form>
            @endif
            @unless($finished)
                @foreach(['assign' => 'Assign ticket', ...($enabled ? ['priority' => 'Update priority', 'escalate' => 'Escalate ticket'] : [])] as $action => $button)
                    <form action="{{ route($base.'change', [...$params, $action]) }}" method="post" class="d-flex flex-wrap gap-2 align-items-end mb-2">@csrf
                        <input type="hidden" name="version" value="{{ $ticket->version }}">
                        @if($action === 'assign')
                            <label>Assigned user <select name="assigned_user_id" class="form-select"><option value="">Unassigned</option>
                                @foreach($assignees as $id => $user)<option value="{{ $id }}" @selected($id == $ticket->assigned_user_id)>{{ $user }}</option>@endforeach
                            </select></label>
                        @elseif($action === 'priority')
                            <label>Priority <select name="priority" class="form-select">@foreach(\App\Services\Crm\CrmSales::PRIORITIES as $priority)<option value="{{ $priority }}" @selected($priority === $ticket->priority)>{{ ucfirst($priority) }}</option>@endforeach</select></label>
                        @else
                            <label>Escalation reason <input name="reason" class="form-control" required maxlength="500"></label>
                        @endif
                        <button class="btn btn-outline-primary">{{ $button }}</button>
                    </form>
                @endforeach
            @endunless
            @if($finished && !$next)<p class="mb-0">No further actions are available.</p>@endif
        </div></section>
    </div>
    @unless($finished)
        <div class="row g-3 mb-3">
            @foreach(['public' => 'Customer-facing reply', 'internal' => 'Internal note'] as $kind => $label)
                <section class="col-lg-6"><form class="card content-card p-3 h-100" action="{{ route($base.'reply', $params) }}" method="post" enctype="multipart/form-data">@csrf
                    <h2 class="h5">{{ $label }}</h2><input type="hidden" name="kind" value="{{ $kind }}">
                    <label>Message <textarea name="body" class="form-control" rows="4" required maxlength="6000">{{ old('kind') === $kind ? old('body') : '' }}</textarea></label>
                    <label class="my-2">Attachment (optional, up to 4 MB) <input type="file" name="attachment" class="form-control" accept="image/jpeg,image/png,application/pdf"></label>
                    <div><button class="btn btn-primary">{{ $kind === 'public' ? 'Post reply' : 'Save internal note' }}</button></div>
                </form></section>
            @endforeach
        </div>
    @endunless
    <section class="card content-card p-3 mb-3">
        <h2 class="h5">Conversation</h2>
        @foreach($messages as $message)
            <article class="p-3 border rounded mb-2 {{ $message->kind === 'internal' ? 'bg-warning-subtle' : '' }}">
                <h3 class="h6">{{ ['opening'=>'Ticket opened','customer'=>'Customer reply','public'=>'Customer-facing reply','internal'=>'Staff-only note'][$message->kind] }}</h3>
                <p class="small text-body-secondary">{{ $message->actor ?? 'Storefront customer' }} · {{ $local($message->created_at) }}</p>
                <p class="text-break" style="white-space: pre-wrap">{{ $message->body }}</p>
                @if($message->attachment)<a href="{{ route($base.'attachment', [...$params, $message->id]) }}">Download attachment</a>@endif
            </article>
        @endforeach
        {{ $messages->links() }}
    </section>
    <section class="card content-card p-3">
        <h2 class="h5">Ticket history</h2>
        <ul class="mb-2">@foreach($events as $event)
            @php($details = json_decode($event->details, true))
            <li>{{ \App\Services\Crm\SupportTickets::label($event->action) }} · {{ $event->actor ?? ($event->threshold ? 'SLA scheduler' : 'Storefront customer') }} · {{ $local($event->created_at) }}
                @if($event->threshold) · {{ \App\Services\Crm\SupportTickets::label($event->threshold) }} @endif
                @if(isset($details['reason'])) · {{ $details['reason'] }} @endif
                @if(isset($details['met_deadline'])) · {{ $details['met_deadline'] ? 'Within SLA' : 'Outside SLA' }} @endif
            </li>
        @endforeach</ul>
        {{ $events->links() }}
    </section>
@endsection
