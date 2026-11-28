@extends('layouts.admin')
@section('page-title', 'Stock adjustments')
@section('content')
    @php($format = \App\Services\Billing\BillingAmounts::format(...))
    @include('admin.business.billing.errors')
    @if($canOperate)
        <details class="card content-card mb-3" @if($errors->any()) open @endif>
            <summary class="card-header fw-semibold">New adjustment</summary>
            @if($warehouses->isEmpty() || $items->isEmpty())
                <div class="card-body text-secondary">Set up an active warehouse and an inventory-tracked product to post an adjustment.</div>
            @else
                <form class="card-body row g-3" method="POST" action="{{ route('admin.business.inventory.adjustments.store', $tenant) }}">
                    @csrf
                    @include('admin.business.inventory.request-key')
                    <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'warehouse_id', 'label' => 'Warehouse', 'options' => $warehouses->pluck('name', 'id')])</div>
                    <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'item_id', 'label' => 'Item', 'options' => $items->pluck('name', 'id')])</div>
                    <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'reason', 'label' => 'Adjustment reason', 'options' => $reasons])</div>
                    <div class="col-md-4">@include('admin.business.inventory.select', ['field' => 'direction', 'label' => 'Direction', 'options' => ['increase' => 'Increase', 'decrease' => 'Decrease']])</div>
                    <label class="col-md-4"><span class="form-label d-block">Quantity</span><input class="form-control" name="quantity" inputmode="decimal" value="{{ old('quantity') }}" required></label>
                    <label class="col-md-4"><span class="form-label d-block">Unit cost (INR)</span><input class="form-control" name="unit_cost" inputmode="decimal" value="{{ old('unit_cost') }}"><small class="text-secondary">Required for opening stock. Optional for other increases.</small></label>
                    <label class="col-md-4"><span class="form-label d-block">Corrects movement ID</span><input class="form-control" name="corrects_movement_id" type="number" min="1" step="1" value="{{ old('corrects_movement_id') }}"><small class="text-secondary">For a correction, copy the earlier ID from Stock movements.</small></label>
                    <label class="col-12"><span class="form-label d-block">Reason details</span><textarea class="form-control" name="notes" maxlength="1000" required>{{ old('notes') }}</textarea></label>
                    <div class="col-12"><button class="btn btn-primary">Post adjustment</button></div>
                </form>
            @endif
        </details>
    @endif
    <section class="card content-card">
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Date</th><th>Item</th><th>Warehouse</th><th>Reason</th><th>Previous</th><th>Resulting</th><th>Posted by</th></tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr><td>{{ $row->movement_date }}</td><td>{{ $row->item }}</td><td>{{ $row->warehouse }}</td>
                        <td>{{ $reasons[$row->reason] }}<div class="small text-secondary">{{ $row->notes }}</div>
                            @if($row->corrects_movement_id) <small>Corrects movement #{{ $row->corrects_movement_id }}</small> @endif</td>
                        <td>{{ $format($row->before_milli, 3) }}</td><td>{{ $format($row->after_milli, 3) }}</td><td>{{ $row->actor }}</td></tr>
                @empty
                    <tr><td colspan="7" class="text-center text-secondary p-4">No stock adjustments in this branch scope.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($rows->hasPages()) <div class="card-footer">{{ $rows->links('pagination::bootstrap-5') }}</div> @endif
    </section>
@endsection
