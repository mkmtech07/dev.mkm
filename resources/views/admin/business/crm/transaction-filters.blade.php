<form method="get" class="row g-2 align-items-end mb-3">
    @foreach(['assigned_user_id', 'pipeline_id'] as $parameter)
        @if(isset($filters[$parameter]))<input name="{{ $parameter }}" type="hidden" value="{{ $filters[$parameter] }}">@endif
    @endforeach
    <label class="col-md-3">From (IST) <input type="date" name="from" class="form-control" value="{{ $filters['from'] ?? '' }}"></label>
    <label class="col-md-3">Through (IST) <input type="date" name="to" class="form-control" value="{{ $filters['to'] ?? '' }}"></label>
    <label class="col-md-3">Branch <select name="branch_id" class="form-select"><option value="">All in scope</option>
        @foreach($branches as $id => $label)<option value="{{ $id }}" @selected(($filters['branch_id'] ?? null) == $id)>{{ $label }}</option>@endforeach
    </select></label>
    <div class="col-md-3"><button class="btn btn-outline-primary">Apply filters</button></div>
</form>
