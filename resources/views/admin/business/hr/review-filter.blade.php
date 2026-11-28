<form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
    <label>Status <select class="form-select" name="status">
        @foreach(['pending', 'approved', 'rejected'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>@endforeach
    </select></label>
    <button class="btn btn-outline-primary">Filter</button>
</form>
