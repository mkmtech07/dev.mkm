<div class="row g-2">
    <label class="col-md-3">Name <input class="form-control" name="name" value="{{ $item->name ?? '' }}" required maxlength="100"></label>
    <label class="col-md-2">Code <input class="form-control" name="code" value="{{ $item->code ?? '' }}" required maxlength="24" @readonly($item)></label>
    <label class="col-md-3">Category <select class="form-select" name="category" @disabled($item)>
        @foreach($categories as $category => $kind)<option value="{{ $category }}" @selected($item?->category === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }} · {{ $kind }}</option>@endforeach
    </select></label>
    @if($item)<input type="hidden" name="category" value="{{ $item->category }}">@endif
    <label class="col-md-2">Order <input class="form-control" type="number" name="position" min="0" max="65535" value="{{ $item->position ?? 0 }}" required></label>
    <label class="col-md-2">Status <select class="form-select" name="active"><option value="1">Active</option><option value="0" @selected($item && ! $item->active)>Inactive</option></select></label>
    <label class="col-md-3">Effective date <input class="form-control" type="date" name="effective_on" value="{{ $item->effective_on ?? '' }}" @readonly($item)></label>
</div>
