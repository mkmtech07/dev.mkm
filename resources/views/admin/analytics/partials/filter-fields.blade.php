<div class="col-sm-6 col-lg-2">
    <label class="visually-hidden" for="range">Date range</label>
    <select class="form-select" id="range" name="range">
        <option value="today" @selected($range === 'today')>Today</option>
        <option value="last_7_days" @selected($range === 'last_7_days')>Last 7 days</option>
        <option value="last_30_days" @selected($range === 'last_30_days')>Last 30 days</option>
        <option value="this_month" @selected($range === 'this_month')>This month</option>
        <option value="custom" @selected($range === 'custom')>Custom range</option>
    </select>
</div>
<div class="col-sm-6 col-lg-2">
    <label class="visually-hidden" for="date_from">From date</label>
    <input class="form-control" id="date_from" name="date_from" type="date" value="{{ $dateFrom }}">
</div>
<div class="col-sm-6 col-lg-2">
    <label class="visually-hidden" for="date_to">To date</label>
    <input class="form-control" id="date_to" name="date_to" type="date" value="{{ $dateTo }}">
</div>
@if($tenants->isNotEmpty())
    <div class="col-sm-6 col-lg-3">
        <label class="visually-hidden" for="tenant_id">Tenant</label>
        <select class="form-select" id="tenant_id" name="tenant_id">
            @if(auth()->user()->isSuperAdmin())
                <option value="all" @selected($tenantFilter === 'all')>All tenants</option>
            @endif
            @foreach($tenants as $tenantOption)
                <option value="{{ $tenantOption->id }}" @selected((string) $tenantOption->id === (string) $tenantFilter)>
                    {{ $tenantOption->name }}{{ $tenantOption->is_demo ? ' (Demo)' : '' }}
                </option>
            @endforeach
        </select>
    </div>
@endif
