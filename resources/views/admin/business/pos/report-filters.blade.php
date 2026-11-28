<form method="GET" class="card content-card mb-3"><div class="card-body d-flex flex-wrap gap-2 align-items-end">
    <label class="form-label mb-0">From<input class="form-control" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></label>
    <label class="form-label mb-0">Through<input class="form-control" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></label>
    @foreach(['branch' => ['Branch', 'branches'], 'counter_id' => ['Counter', 'counters'], 'cashier_id' => ['Cashier', 'cashiers']] as $field => [$label, $key])
        <label class="form-label mb-0">{{ $label }}<select class="form-select" name="{{ $field }}">
            <option value="">Any</option>
            @foreach($options[$key] as $id => $name)<option value="{{ $id }}" @selected(($filters[$field] ?? null) == $id)>{{ $name }}</option>@endforeach
        </select></label>
    @endforeach
    @if($invoiceSearch)<label class="form-label mb-0">Invoice number<input class="form-control" name="invoice" value="{{ $filters['invoice'] ?? '' }}" maxlength="50"></label>@endif
    <button class="btn btn-outline-primary">Apply filters</button>
</div></form>
