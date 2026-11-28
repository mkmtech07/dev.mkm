@extends('layouts.admin')
@section('page-title', $title)
@section('content')
    @php
        $supplier = $type === 'suppliers';
        $base = 'admin.business.'.($supplier ? 'purchases' : 'inventory').'.'.$type.'.';
        $heading = $supplier ? 'supplier' : 'warehouse';
    @endphp
    @include('admin.business.billing.errors')
    @if($entry)
        <section class="card content-card mb-3">
            <div class="card-header d-flex flex-wrap justify-content-between gap-2">
                <h2 class="h5 mb-0">{{ $entry->name }} <small class="text-secondary">{{ $entry->code }}</small></h2>
                <div class="d-flex gap-3">
                    @unless($supplier)
                        <a href="{{ route('admin.business.inventory.stock.index', [$tenant, 'view' => 'warehouses', 'warehouse_id' => $entry->id]) }}">View warehouse stock</a>
                    @endunless
                    <a href="{{ route($base.'show', $tenant) }}">All {{ $type }}</a>
                </div>
            </div>
            <dl class="card-body row g-3 mb-0">
                @foreach($fields as $field => $label)
                    @if(isset($entry->$field))
                        <div class="col-sm-6 col-lg-4"><dt>{{ $label }}</dt><dd>{{ $choices[$field][$entry->$field] ?? $entry->$field }}</dd></div>
                    @endif
                @endforeach
                <div class="col-sm-6 col-lg-4"><dt>Status</dt><dd>{{ $entry->active ? 'Active' : 'Inactive' }} @if($entry->is_default ?? false) · Default @endif</dd></div>
            </dl>
        </section>
    @endif
    @if($canManage)
        <details class="card content-card mb-3" @if($errors->any()) open @endif>
            <summary class="card-header fw-semibold">{{ $entry ? 'Edit' : 'New' }} {{ $heading }}</summary>
            <form class="card-body row g-3" method="POST" action="{{ route($base.($entry ? 'update' : 'store'), $entry ? [$tenant, $entry->id] : $tenant) }}">
                @csrf
                @if($entry) @method('PUT') @endif
                @unless($supplier)
                    <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                    <div class="col-12 text-secondary">Branch {{ $branch->name }}</div>
                @endunless
                @foreach($fields as $field => $label)
                    <div class="col-md-4">
                        @if(isset($choices[$field]))
                            @include('admin.business.inventory.select', ['field' => $field, 'label' => $label, 'options' => $choices[$field],
                                'default' => $entry->$field ?? '', 'optional' => $field !== 'type'])
                        @else
                            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                            <input class="form-control" id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}"
                                value="{{ old($field, $entry->$field ?? ($field === 'country' ? 'India' : '')) }}" @required(in_array($field, ['name', 'code', 'country'], true))>
                        @endif
                    </div>
                @endforeach
                @foreach($supplier ? ['active' => 'Active'] : ['active' => 'Active', 'is_default' => 'Default warehouse for this branch'] as $field => $label)
                    <label class="col-sm-6">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input class="form-check-input" name="{{ $field }}" type="checkbox" value="1" @checked(old($field, $entry->$field ?? ($field === 'active' || $rows->total() === 0)))> {{ $label }}
                    </label>
                @endforeach
                <div class="col-12"><button class="btn btn-primary">Save {{ $heading }}</button></div>
            </form>
        </details>
    @endif
    @if($supplier && $entry)
        <section class="card content-card mb-3">
            <h2 class="h6 card-header">Purchase history</h2>
            <ul class="list-group list-group-flush">
                @forelse($history as $document)
                    <li class="list-group-item d-flex flex-wrap gap-3">
                        <a href="{{ route('admin.business.purchases.documents.show', [$tenant, $finance ? 'invoices' : 'orders', $document->id]) }}">{{ $document->number }}</a>
                        <span>{{ $document->invoice_date ?? $document->ordered_on }}</span>
                        @if($finance)
                            <span>₹{{ \App\Services\Billing\BillingAmounts::format($document->total_minor) }}</span>
                            <span>Outstanding ₹{{ \App\Services\Billing\BillingAmounts::format($document->balance_minor) }}</span>
                        @else
                            <span>{{ str($document->status)->replace('_', ' ')->headline() }}</span>
                        @endif
                    </li>
                @empty
                    <li class="list-group-item text-secondary">No purchases in this branch scope.</li>
                @endforelse
            </ul>
            @if($history->hasPages()) <div class="card-footer">{{ $history->links('pagination::bootstrap-5') }}</div> @endif
        </section>
    @endif
    @unless($entry)
        <section class="card content-card">
            <form class="card-body row g-2 align-items-end" method="GET">
                <div class="col-sm"><label class="form-label" for="search">Search {{ $type }}</label><input type="search" id="search" name="search" class="form-control" value="{{ request('search') }}" maxlength="100"></div>
                <div class="col-sm">@include('admin.business.inventory.select', ['field' => 'status', 'label' => 'Status', 'optional' => true,
                    'default' => request('status'), 'placeholder' => 'All statuses', 'options' => ['active' => 'Active', 'inactive' => 'Inactive']])</div>
                @unless($supplier)
                    <div class="col-sm">@include('admin.business.inventory.select', ['field' => 'type', 'label' => 'Warehouse type', 'optional' => true,
                        'default' => request('type'), 'placeholder' => 'All types', 'options' => $choices['type']])</div>
                @endunless
                <div class="col-auto"><button class="btn btn-outline-primary">Filter</button></div>
            </form>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Code</th><th>Name</th><th>{{ $supplier ? 'Business name' : 'Branch' }}</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr><td>{{ $row->code }}</td><td><a href="{{ route($base.'show', [$tenant, $row->id]) }}">{{ $row->name }}</a></td>
                            <td>{{ $supplier ? $row->business_name : $row->branch_name }}</td>
                            <td>{{ $row->active ? 'Active' : 'Inactive' }} @if($row->is_default ?? false) · Default @endif</td></tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary p-4">No {{ $type }} match your filters.</td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @if($rows->hasPages()) <div class="card-footer">{{ $rows->links('pagination::bootstrap-5') }}</div> @endif
        </section>
    @endunless
@endsection
