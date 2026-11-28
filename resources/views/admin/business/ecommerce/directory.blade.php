@extends('layouts.admin')
@section('page-title', 'Online '.ucfirst($kind))
@section('content')
    @include('admin.business.billing.errors')
    <a href="{{ route('admin.business.ecommerce.index', $tenant) }}" class="btn btn-outline-secondary mb-3">E-commerce</a>
    @foreach(collect([null])->concat($rows->items()) as $row)
        <form class="card content-card p-3 mb-3" method="POST" enctype="multipart/form-data" action="{{ route('admin.business.ecommerce.directory.save', [$tenant, $kind, $row?->id]) }}">
            @csrf
            <h2 class="h6">{{ $row?->name ?? 'Add entry' }}</h2>
            <div class="row align-items-end g-3">
                <label class="col-md-3">Name<input required class="form-control" name="name" value="{{ $row?->name }}"></label>
                <label class="col-md-3">Slug<input required class="form-control" name="slug" value="{{ $row?->slug }}"></label>
                @if($kind === 'categories')
                    <label class="col-md-3">Parent
                        <select class="form-select" name="parent_id"><option value="">None</option>
                            @foreach($directories['categories']->where('id', '!=', $row?->id) as $entry)
                                <option value="{{ $entry->id }}" @selected($row?->parent_id === $entry->id)>{{ $entry->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="col-md-3">Display order<input type="number" min="0" max="99999" required class="form-control" name="display_order" value="{{ $row?->display_order ?? 0 }}"></label>
                    <label class="col-md-4">Image<input type="file" class="form-control" name="image" accept="image/jpeg,image/png,image/webp"></label>
                    <label class="col-md-auto"><input type="checkbox" class="form-check-input" name="featured" value="1" @checked($row?->featured)> Featured</label>
                @endif
                <label class="col-md-auto"><input type="checkbox" class="form-check-input" name="active" value="1" @checked($row?->active ?? true)> Active</label>
                <div class="col-md-auto"><button class="btn btn-primary">{{ $row ? 'Save' : 'Add' }}</button></div>
            </div>
        </form>
    @endforeach
    {{ $rows->links() }}
@endsection
