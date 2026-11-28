@extends('layouts.admin')
@section('page-title', $kind === 'coupons' ? 'Online coupons' : 'Shipping and pickup')
@section('content')
    @include('admin.business.billing.errors')
    <a href="{{ route('admin.business.ecommerce.index', $tenant) }}" class="btn btn-outline-secondary mb-3">E-commerce</a>
    @foreach(collect([null])->concat($rows->items()) as $row)
        <form class="card content-card p-3 mb-3" method="POST" action="{{ route('admin.business.ecommerce.options.save', [$tenant, $kind, $row?->id]) }}">
            @csrf
            <h2 class="h6">{{ $row ? ($row->name ?? $row->code) : 'Add checkout option' }}</h2>
            <div class="row g-3 align-items-end">
                @if($kind === 'coupons')
                    <label class="col-md-3">Code<input required name="code" class="form-control" value="{{ $row?->code }}"></label>
                    <label class="col-md-3">Discount type
                        <select name="kind" class="form-select"><option value="fixed">Fixed</option><option value="percent" @selected($row?->kind === 'percent')>Percentage</option></select>
                    </label>
                    <label class="col-md-2">Value<input required name="value" inputmode="decimal" class="form-control" value="{{ $row ? \App\Services\Billing\BillingAmounts::format($row->value) : '' }}"></label>
                    <label class="col-md-2">Minimum order<input required name="minimum" inputmode="decimal" class="form-control" value="{{ \App\Services\Billing\BillingAmounts::format($row?->minimum_minor) }}"></label>
                    <label class="col-md-2">Discount cap<input name="cap" inputmode="decimal" class="form-control" value="{{ $row?->cap_minor === null ? '' : \App\Services\Billing\BillingAmounts::format($row->cap_minor) }}"></label>
                    <label class="col-md-2">Usage limit<input name="usage_limit" min="1" type="number" class="form-control" value="{{ $row?->usage_limit }}"></label>
                    <label class="col-md-2">Billing item ID<input name="item_id" min="1" type="number" class="form-control" value="{{ $row?->item_id }}"></label>
                    <label class="col-md-2">Category<select name="category_id" class="form-select"><option value="">All</option>
                        @foreach($directories['categories'] as $entry)<option value="{{ $entry->id }}" @selected($row?->category_id === $entry->id)>{{ $entry->name }}</option>@endforeach
                    </select></label>
                    @foreach(['starts_at' => 'Starts (IST)', 'ends_at' => 'Ends (IST)'] as $field => $label)
                        <label class="col-md-3">{{ $label }}<input type="datetime-local" name="{{ $field }}" class="form-control" value="{{ $row?->$field ? \Illuminate\Support\Carbon::parse($row->$field)->setTimezone(\App\Services\Billing\Gst::TIMEZONE)->format('Y-m-d\TH:i') : '' }}"></label>
                    @endforeach
                @else
                    <label class="col-md-3">Method name<input required name="name" class="form-control" value="{{ $row?->name }}"></label>
                    <label class="col-md-3">Fulfillment type<select name="kind" class="form-select">
                        @foreach(['standard' => 'Standard shipping', 'local' => 'Local delivery', 'pickup' => 'Store pickup'] as $key => $label)
                            <option value="{{ $key }}" @selected($row?->kind === $key)>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <label class="col-md-3">Flat fee (INR)<input required name="amount" inputmode="decimal" class="form-control" value="{{ \App\Services\Billing\BillingAmounts::format($row?->amount_minor) }}"></label>
                    <label class="col-md-3">Free from (INR)<input name="free_from" inputmode="decimal" class="form-control" value="{{ $row?->free_from_minor === null ? '' : \App\Services\Billing\BillingAmounts::format($row->free_from_minor) }}"></label>
                    <label class="col-md-4">Billing service for paid delivery<select name="charge_item_id" class="form-select"><option value="">None</option>
                        @foreach($services as $service)<option value="{{ $service->id }}" @selected($row?->charge_item_id === $service->id)>{{ $service->name }} ({{ $service->code }})</option>@endforeach
                    </select></label>
                    <label class="col-md-4">Eligible states<select name="states[]" class="form-select" multiple>
                        @foreach(\App\Services\Billing\Gst::STATES as $key => $label)
                            <option value="{{ $key }}" @selected($row && in_array((string) $key, json_decode($row->states, true), true))>{{ $label }}</option>
                        @endforeach
                    </select></label>
                    <label class="col-md-4">Eligible PIN codes (comma-separated)<input class="form-control" name="pins" value="{{ $row ? implode(', ', json_decode($row->pins, true)) : '' }}"></label>
                @endif
                <label class="col-md-auto"><input class="form-check-input" type="checkbox" name="active" value="1" @checked($row?->active ?? true)> Active</label>
                <div class="col-md-auto"><button class="btn btn-primary">{{ $row ? 'Save' : 'Add' }}</button></div>
            </div>
        </form>
    @endforeach
    {{ $rows->links() }}
@endsection
