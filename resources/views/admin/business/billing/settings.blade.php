@extends('layouts.admin')
@section('page-title', 'Billing Settings')
@section('content')
    @php($url = route('admin.business.billing.settings', $tenant))
    <form method="GET" action="{{ $url }}" class="d-flex flex-wrap align-items-end gap-2 mb-3">
        <div>
            <label for="billing-scope" class="form-label">Billing profile</label>
            <select class="form-select" id="billing-scope" name="branch_id"><option value="">Business defaults</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int) $branchId === $branch->id)>{{ $branch->name }}</option>@endforeach</select>
        </div>
        <button class="btn btn-outline-primary">Open profile</button>
    </form>
    <form class="card content-card" method="POST" enctype="multipart/form-data" action="{{ route('admin.business.billing.settings.update', $tenant) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="branch_id" value="{{ $branchId }}">
        @include('admin.business.billing.errors')
        <div class="card-body p-4">
            <p class="text-secondary">Branch profiles replace business defaults. Configure the registration used by each location. Currency is INR.</p>
            <div class="row g-3">
                @foreach(['legal_name' => 'Legal name', 'trade_name' => 'Trade name', 'gstin' => 'GSTIN', 'phone' => 'Phone', 'email' => 'Email', 'series' => 'Number series (1–4 letters or digits)', 'signatory' => 'Authorized signatory text'] as $field => $label)
                    <div class="col-md-4">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        @php($value = old($field, $details[$field] ?? ($field === 'legal_name' ? $tenant->name : ($field === 'series' ? 'MAIN' : ''))))
                        <input class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" value="{{ is_scalar($value) ? $value : '' }}" @required(in_array($field, ['legal_name', 'series'], true))>
                    </div>
                @endforeach
                <div class="col-md-4">
                    <label for="state_code" class="form-label">Registered or supplier state</label>
                    <select class="form-select" id="state_code" name="state_code" required><option value="">Select state</option>@foreach(\App\Services\Billing\Gst::STATES as $code => $state)<option value="{{ $code }}" @selected((string) old('state_code', $details['state_code'] ?? '') === (string) $code)>{{ $code }} · {{ $state }}</option>@endforeach</select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="registered">GST registration</label>
                    <select class="form-select" id="registered" name="registered"><option value="0" @selected(!old('registered', $details['registered'] ?? false))>Unregistered</option><option value="1" @selected(old('registered', $details['registered'] ?? false))>Regular GST registration</option></select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="fy_start_month">Financial year start month (1–12)</label>
                    <input class="form-control" id="fy_start_month" name="fy_start_month" type="number" min="1" max="12" value="{{ (int) old('fy_start_month', $details['fy_start_month'] ?? 4) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="hsn_digits">Minimum HSN digits for GST</label>
                    <select class="form-select" id="hsn_digits" name="hsn_digits">@foreach([4, 6] as $digits)<option value="{{ $digits }}" @selected((int) old('hsn_digits', $details['hsn_digits'] ?? 4) === $digits)>{{ $digits }}</option>@endforeach</select>
                </div>
                <div class="col-md-4"><label class="form-label" for="logo">Logo (JPEG, up to 256 KB)</label><input class="form-control" type="file" name="logo" id="logo" accept=".jpg,.jpeg,image/jpeg">@if(!empty($details['logo_path']))<div class="form-text">A logo is configured.</div>@endif</div>
                @foreach(['address' => 'Supplier address', 'bank_details' => 'Bank details', 'payment_terms' => 'Payment terms', 'invoice_notes' => 'Default invoice notes and terms'] as $field => $label)
                    <div class="col-md-6"><label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        @php($value = old($field, $details[$field] ?? ''))
                        <textarea class="form-control" name="{{ $field }}" id="{{ $field }}" rows="3" @required($field === 'address')>{{ is_string($value) ? $value : '' }}</textarea>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="card-footer"><button class="btn btn-primary">Save billing profile</button></div>
    </form>
@endsection
