<form method="GET" class="card content-card mb-3">
    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
        <label class="form-label mb-0">Number, subject or customer<input class="form-control" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100"></label>
        <label class="form-label mb-0">Status<select class="form-select" name="status"><option value="">Any</option>
            @foreach($statuses as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ ucfirst($status) }}</option>@endforeach
        </select></label>
        <label class="form-label mb-0">Branch<select class="form-select" name="branch"><option value="">Current scope</option>
            @foreach($branches as $id => $name)<option value="{{ $id }}" @selected(($filters['branch'] ?? null) == $id)>{{ $name }}</option>@endforeach
        </select></label>
        <label class="form-label mb-0">Customer code<input class="form-control" name="customer_code" maxlength="60" value="{{ $filters['customer_code'] ?? $customerSelection?->code }}"></label>
        <label class="form-label mb-0">From<input class="form-control" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></label>
        <label class="form-label mb-0">Through<input class="form-control" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></label>
        <button class="btn btn-outline-primary">Apply filters</button>
        @if($customerSelection)<div class="w-100 small text-secondary">Customer {{ $customerSelection->name }} ({{ $customerSelection->code }})</div>@endif
    </div>
</form>
