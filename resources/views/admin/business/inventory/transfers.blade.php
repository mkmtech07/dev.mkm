@extends('layouts.admin')
@section('page-title', 'Stock transfers')
@section('content')
    @php
        $format = \App\Services\Billing\BillingAmounts::format(...);
    @endphp
    @include('admin.business.billing.errors')
    @if($transfer)
        <section class="card content-card mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2"><h2 class="h5 mb-0">{{ $transfer->number }}</h2><a href="{{ route('admin.business.inventory.transfers.show', $tenant) }}">All transfers</a></div>
            <div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-sm-3">Status</dt><dd class="col-sm-9">{{ ucfirst($transfer->status) }}</dd>
                    <dt class="col-sm-3">Source</dt><dd class="col-sm-9">{{ $transfer->source_branch }} / {{ $transfer->source }}</dd>
                    <dt class="col-sm-3">Destination</dt><dd class="col-sm-9">{{ $transfer->destination_branch }} / {{ $transfer->destination }}</dd>
                    <dt class="col-sm-3">Created</dt><dd class="col-sm-9">{{ $transfer->created_at }} {{ $transfer->creator }}</dd>
                    @if($transfer->dispatched_at) <dt class="col-sm-3">Dispatched</dt><dd class="col-sm-9">{{ $transfer->dispatched_at }} {{ $transfer->dispatcher }}</dd> @endif
                    @if($transfer->received_at) <dt class="col-sm-3">Received</dt><dd class="col-sm-9">{{ $transfer->received_at }} {{ $transfer->receiver }}</dd> @endif
                    @if($transfer->notes) <dt class="col-sm-3">Notes</dt><dd class="col-sm-9">{{ $transfer->notes }}</dd> @endif
                </dl>
                <ul class="list-group mb-3">
                    @foreach($lines as $line)
                        <li class="list-group-item d-flex justify-content-between"><span>{{ $line->name }}</span><span>{{ $format($line->quantity_milli, 3) }} {{ $line->unit }}</span></li>
                    @endforeach
                </ul>
                @if($canOperate)
                    @php
                        $actions = match (true) {
                            $transfer->status === 'draft' && $branch->id === $transfer->branch_id => ['dispatch' => 'Dispatch transfer', 'cancel' => 'Cancel draft'],
                            $transfer->status === 'dispatched' && $branch->id === $transfer->destination_branch_id => ['receive' => 'Receive transfer'],
                            default => [],
                        };
                    @endphp
                    <div class="d-flex gap-2">
                        @foreach($actions as $action => $label)
                            <form method="POST" action="{{ route('admin.business.inventory.transfers.action', [$tenant, $transfer->id, $action]) }}">@csrf<button class="btn {{ $action === 'cancel' ? 'btn-outline-secondary' : 'btn-primary' }}">{{ $label }}</button></form>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
    @elseif($canOperate)
        <details class="card content-card mb-3" @if($errors->any()) open @endif>
            <summary class="card-header fw-semibold">New transfer</summary>
            @if($warehouses->isEmpty() || $destinations->count() < 2 || $items->isEmpty())
                <div class="card-body text-secondary">A transfer requires two eligible warehouses and an inventory-tracked product.</div>
            @else
                <form class="card-body row g-3" method="POST" action="{{ route('admin.business.inventory.transfers.store', $tenant) }}">
                    @csrf
                    @include('admin.business.inventory.request-key')
                    <div class="col-md-6">@include('admin.business.inventory.select', ['field' => 'warehouse_id', 'label' => 'Source warehouse', 'options' => $warehouses->pluck('name', 'id')])</div>
                    <div class="col-md-6">@include('admin.business.inventory.select', ['field' => 'destination_warehouse_id', 'label' => 'Destination warehouse',
                        'options' => $destinations->mapWithKeys(fn ($w) => [$w->id => $w->branch.' / '.$w->name])])</div>
                    <div class="col-12">@include('admin.business.inventory.line-editor', ['lineType' => 'transfer',
                        'lineOptions' => $items->mapWithKeys(fn ($i) => [$i->id => $i->code.' · '.$i->name.' ('.$i->unit.')'])])</div>
                    <label class="col-12"><span class="form-label d-block">Notes</span><textarea class="form-control" name="notes" maxlength="1000">{{ old('notes') }}</textarea></label>
                    <div class="col-12"><button class="btn btn-primary">Save draft</button></div>
                </form>
            @endif
        </details>
    @endif
    @unless($transfer)
        <section class="card content-card">
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Transfer</th><th>Source</th><th>Destination</th><th>Status</th><th>Dispatched</th><th>Received</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr><td><a href="{{ route('admin.business.inventory.transfers.show', [$tenant, $row->id]) }}">{{ $row->number }}</a></td>
                            <td>{{ $row->source_branch }} / {{ $row->source }}</td><td>{{ $row->destination_branch }} / {{ $row->destination }}</td>
                            <td>{{ ucfirst($row->status) }}</td><td>{{ $row->dispatched_at }}</td><td>{{ $row->received_at }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary p-4">No transfers in this branch scope.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @if($rows->hasPages()) <div class="card-footer">{{ $rows->links('pagination::bootstrap-5') }}</div> @endif
        </section>
    @endunless
@endsection
