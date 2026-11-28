@extends('layouts.admin')
@section('page-title', $views[$view])
@section('content')
    @php
        $prefix = 'admin.business.'.$route;
        $options = [
            'branch_id' => ['Branch', $branches->pluck('name', 'id')],
            'warehouse_id' => ['Warehouse', $warehouses->pluck('name', 'id')],
            'item_id' => ['Item', $items->mapWithKeys(fn ($item) => [$item->id => $item->code.' · '.$item->name])],
        ];
        if ($purchase) {
            $options['supplier_id'] = ['Supplier', $suppliers->mapWithKeys(fn ($supplier) => [$supplier->id => $supplier->code.' · '.$supplier->name])];
        }
        if ($view === 'movements') {
            $options['kind'] = ['Movement type', $types];
        }
    @endphp
    @include('admin.business.billing.errors')
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Reports">
        @foreach($views as $value => $text)
            <a class="btn btn-sm {{ $view === $value ? 'btn-primary' : 'btn-outline-primary' }}" @if($view === $value) aria-current="page" @endif
                href="{{ route($prefix.'.index', [$tenant, 'view' => $value]) }}">{{ $text }}</a>
        @endforeach
    </nav>
    <section class="card content-card">
        <form class="card-body row g-2 align-items-end" method="GET" action="{{ route($prefix.'.index', $tenant) }}">
            <input type="hidden" name="view" value="{{ $view }}">
            @foreach($options as $field => [$label, $values])
                <div class="col-sm-6 col-lg-3">@include('admin.business.inventory.select', ['field' => $field, 'label' => $label, 'options' => $values,
                    'optional' => true, 'placeholder' => 'All', 'default' => $filters[$field] ?? null])</div>
            @endforeach
            @if($purchase || in_array($view, ['movements', 'transit'], true))
                @foreach(['from' => 'From date', 'to' => 'To date'] as $field => $label)
                    <label class="col-sm-6 col-lg-3"><span class="form-label d-block">{{ $label }}</span><input class="form-control" type="date" name="{{ $field }}" value="{{ $filters[$field] ?? '' }}"></label>
                @endforeach
            @endif
            <div class="col-auto"><button class="btn btn-outline-primary">Apply filters</button></div>
            <div class="col-auto"><a class="btn btn-outline-secondary" href="{{ route($prefix.'.export', [$tenant, ...$filters]) }}">Export CSV</a></div>
        </form>
        @if($totals)
            <dl class="card-body border-top row g-2 mb-0">
                @foreach($totals as $label => $value)<div class="col-sm-4"><dt>{{ $label }}</dt><dd class="mb-0">₹{{ $value }}</dd></div>@endforeach
            </dl>
        @endif
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr>@foreach($columns as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($rows as $row)
                    <tr>@foreach($columns as $key => $label)
                        <td>{{ \App\Http\Controllers\Admin\Inventory\InventoryReportController::cell($key, $row->$key) }}</td>
                    @endforeach</tr>
                @empty
                    <tr><td class="text-secondary text-center p-4" colspan="{{ count($columns) }}">No records match the selected filters.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if($rows->hasPages()) <div class="card-footer">{{ $rows->links('pagination::bootstrap-5') }}</div> @endif
    </section>
@endsection
