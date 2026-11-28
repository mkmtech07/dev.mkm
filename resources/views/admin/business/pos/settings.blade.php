@extends('layouts.admin')
@section('page-title', 'POS settings')
@section('content')
    @include('admin.business.billing.errors')
    @unless($context->branch)<p class="alert alert-info">Select a branch before saving business-wide POS settings.</p>@endunless
    <form method="POST" action="{{ route('admin.business.pos.settings.update', $tenant) }}" class="card content-card">
        @csrf
        @method('PUT')
        <input type="hidden" name="branch_id" value="{{ $context->branch?->id }}">
        <div class="card-body">
            <label class="form-label">Cashier discount limit (% per line)<input class="form-control" type="number" min="0" max="100" step=".01" name="discount_limit"
                value="{{ old('discount_limit', \App\Services\Billing\BillingAmounts::format($settings->cashier_discount_bps)) }}" required></label>
            <div class="form-text mb-3">Larger fixed or percentage discounts require approval for the quoted cart.</div>
            <label class="form-label d-block">Return policy printed on thermal receipts<textarea class="form-control" name="return_policy" maxlength="500" rows="4">{{ old('return_policy', $settings->return_policy) }}</textarea></label>
        </div>
        <div class="card-footer"><button class="btn btn-primary" @disabled(!$context->branch)>Save settings</button></div>
    </form>
@endsection
