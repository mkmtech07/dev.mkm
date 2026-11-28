@include('admin.business.billing.errors')
<form class="card content-card p-3 mb-4" method="get">
    <div class="row g-3 align-items-end">
        <div class="col-sm-4 col-lg-3">
            <label class="form-label" for="erp-from">From</label>
            <input class="form-control" type="date" id="erp-from" name="from" value="{{ old('from', request('from')) }}">
        </div>
        <div class="col-sm-4 col-lg-3">
            <label class="form-label" for="erp-to">To</label>
            <input class="form-control" type="date" id="erp-to" name="to" value="{{ old('to', request('to')) }}">
        </div>
        <div class="col-sm-4 col-lg-3">
            <label class="form-label" for="erp-year">Financial year (start year)</label>
            <input class="form-control" type="number" id="erp-year" name="year" min="1900" max="9998"
                value="{{ old('year', $window->year) }}" aria-describedby="erp-calendar">
        </div>
        <div class="col-sm-auto"><button class="btn btn-primary">Apply filters</button></div>
    </div>
    <p class="form-text mb-0 mt-2" id="erp-calendar">
        Financial year starts in {{ \Illuminate\Support\Carbon::createFromDate(2000, $fiscal_start_month, 1)->format('F') }}.
        Showing {{ $window->from }} to {{ $window->to }} for {{ $scope['branch'] ?? 'all branches' }}.
    </p>
</form>
