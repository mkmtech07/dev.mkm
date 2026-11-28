@extends('layouts.admin')
@section('page-title', 'Edit online product')
@section('content')
    @include('admin.business.billing.errors')
    <a href="{{ route('admin.business.ecommerce.products', $tenant) }}" class="btn btn-outline-secondary mb-3">Online products</a>
    <form class="card content-card p-4" method="POST" enctype="multipart/form-data" action="{{ route('admin.business.ecommerce.product.save', [$tenant, $catalogItem->id]) }}">
        @csrf
        <h2 class="h5 mb-3">{{ $catalogItem->name }} · {{ $catalogItem->code }}</h2>
        <div class="row g-3">
            @foreach(['title' => 'Online title', 'slug' => 'Product slug', 'summary' => 'Short description', 'variant' => 'Variant label'] as $field => $label)
                <label class="col-md-6">{{ $label }}
                    <input class="form-control" name="{{ $field }}" @required(in_array($field, ['title', 'slug'], true)) value="{{ old($field, $product?->$field ?? ($field === 'title' ? $catalogItem->name : '')) }}">
                </label>
            @endforeach
            <label class="col-12">Description<textarea name="description" rows="4" class="form-control">{{ old('description', $product?->description) }}</textarea></label>
            @foreach(['category_id' => 'categories', 'brand_id' => 'brands', 'group_id' => 'groups'] as $field => $directory)
                <label class="col-md-4">{{ ucfirst($directory) }}
                    <select class="form-select" name="{{ $field }}"><option value="">None</option>
                        @foreach($directories[$directory] as $entry)
                            <option value="{{ $entry->id }}" @selected(old($field, $product?->$field) == $entry->id)>{{ $entry->name }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            @foreach(['price' => 'Online override (INR)', 'compare' => 'Compare-at price (INR)'] as $field => $label)
                @php($minor = $field.'_minor')
                <label class="col-md-6">{{ $label }}<input class="form-control" inputmode="decimal" name="{{ $field }}" @readonly(! $canPrice) value="{{ old($field, $product?->$minor === null ? '' : \App\Services\Billing\BillingAmounts::format($product->$minor)) }}"></label>
            @endforeach
            <label class="col-12">Product images<input class="form-control" type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple></label>
            @foreach(['replace_images' => 'Replace or clear images', 'published' => 'Published', 'featured' => 'Featured'] as $field => $label)
                <label class="col-md-4"><input class="form-check-input" type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $product?->$field ?? false))> {{ $label }}</label>
            @endforeach
        </div>
        <div class="mt-4"><button class="btn btn-primary">Save listing</button></div>
    </form>
@endsection
