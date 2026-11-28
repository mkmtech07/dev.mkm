@extends('layouts.admin')
@section('page-title', 'Online store settings')
@section('content')
    @include('admin.business.billing.errors')
    <a href="{{ route('admin.business.ecommerce.index', $tenant) }}" class="btn btn-outline-secondary mb-3">E-commerce</a>
    <form class="card content-card p-4" method="POST" enctype="multipart/form-data" action="{{ route('admin.business.ecommerce.settings.save', $tenant) }}">
        @csrf
        <div class="row g-3">
            @foreach(['name' => 'Display name', 'slug' => 'Store slug'] as $field => $label)
                <label class="col-md-6">{{ $label }}<input class="form-control" required maxlength="{{ $field === 'slug' ? 80 : 160 }}" name="{{ $field }}" value="{{ old($field, $store?->$field) }}"></label>
            @endforeach
            <label class="col-md-6">Fulfillment warehouse
                <select class="form-select" required name="warehouse_id">
                    <option value="">Choose a warehouse</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $store?->warehouse_id) == $warehouse->id)>{{ $warehouse->branch_name }} / {{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="col-md-6">Reservation minutes before confirmation
                <input class="form-control" required type="number" min="5" max="1440" name="reservation_minutes" value="{{ old('reservation_minutes', $store?->reservation_minutes ?? 30) }}">
            </label>
            @foreach(['logo', 'favicon', 'banner', 'promotion'] as $field)
                <label class="col-md-6">{{ ucfirst($field) }}<input class="form-control" type="file" name="{{ $field }}" accept="image/jpeg,image/png,image/webp"></label>
            @endforeach
            @foreach(['email' => 'Contact email', 'phone' => 'Contact phone', 'address' => 'Store address', 'announcement' => 'Announcement',
                'footer' => 'Footer information', 'instagram' => 'Instagram URL', 'facebook' => 'Facebook URL'] as $field => $label)
                <label class="col-md-6">{{ $label }}<input class="form-control" name="{{ $field }}" value="{{ old($field, $appearance[$field] ?? '') }}"></label>
            @endforeach
            @foreach(['primary' => '#175c4a', 'secondary' => '#d8eddf'] as $field => $default)
                <label class="col-md-3">{{ ucfirst($field) }} color<input class="form-control form-control-color" type="color" name="{{ $field }}" value="{{ old($field, $appearance[$field] ?? $default) }}"></label>
            @endforeach
            @foreach(['description' => 'Store description', ...\App\Services\Ecommerce\Storefront::POLICIES] as $field => $label)
                <label class="col-12">{{ $label }}<textarea class="form-control" rows="3" name="{{ $field }}">{{ old($field, $appearance[$field] ?? '') }}</textarea></label>
            @endforeach
            <fieldset class="col-12">
                <legend class="fs-6">Accepted payments</legend>
                @foreach(\App\Services\Ecommerce\Storefront::PAYMENTS as $method => $label)
                    <label class="form-check"><input type="checkbox" class="form-check-input" name="payments[]" value="{{ $method }}" @checked(in_array($method, old('payments', $appearance['payments'] ?? ['cod']), true))> {{ $label }}</label>
                @endforeach
            </fieldset>
            @foreach(['instructions' => 'Payment instructions', 'upi_id' => 'UPI ID', 'bank_name' => 'Bank name', 'bank_holder' => 'Account holder', 'bank_number' => 'Account number', 'bank_ifsc' => 'IFSC'] as $field => $label)
                <label class="col-md-6">{{ $label }}
                    <input class="form-control" name="manual_payment[{{ $field }}]" value="{{ old('manual_payment.'.$field, $appearance['manual_payment'][$field] ?? '') }}">
                </label>
            @endforeach
            <p class="col-12 mb-0 text-secondary">Currency INR · Timezone Asia/Kolkata</p>
            @foreach(['published' => 'Published', 'maintenance' => 'Maintenance mode'] as $field => $label)
                <label class="col-md-3"><input class="form-check-input" type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $store?->$field))> {{ $label }}</label>
            @endforeach
        </div>
        <div class="mt-4"><button class="btn btn-primary">Save store</button></div>
    </form>
@endsection
