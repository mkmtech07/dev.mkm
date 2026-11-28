@extends('layouts.admin')
@section('page-title', ($document ? 'Edit ' : 'New ').($kind === 'expense' ? 'expense' : 'income receipt'))
@section('content')
    @include('admin.business.billing.errors')
    @php($money = \App\Services\Billing\BillingAmounts::format(...))
    <form class="card content-card" method="POST" enctype="multipart/form-data" action="{{ route('admin.business.expenses.store', [$tenant,$kind,...($document ? [$document->id] : [])]) }}">
        @include('admin.business.accounting.scope')
        <input type="hidden" name="request_key" value="{{ old('request_key', $key) }}">
        <div class="card-body row g-3">
            <p class="mb-0">{{ $context->branch->name }}</p>
            <label class="col-md-4">Date<input class="form-control" type="date" name="document_date" value="{{ old('document_date', $document?->document_date ?? today(\App\Services\Billing\Gst::TIMEZONE)->toDateString()) }}" required></label>
            <label class="col-md-4">Category<select class="form-select" name="category_id" required><option value="">Choose category</option>
                @foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id', $document?->category_id) == $category->id)>{{ $category->name }}</option>@endforeach
            </select></label>
            <label class="col-md-4">{{ $kind === 'expense' ? 'Taxable or pre-tax amount' : 'Amount received' }} (₹)
                <input class="form-control" name="amount" inputmode="decimal" required value="{{ old('amount', $document ? $money($document->base_minor) : '') }}"></label>
            <label class="col-md-6">{{ $kind === 'expense' ? 'Payee' : 'Payer' }}<input class="form-control" name="payee" maxlength="160" value="{{ old('payee', $document?->payee) }}"></label>
            <label class="col-md-6">Reference<input class="form-control" name="reference" maxlength="160" value="{{ old('reference', $document?->reference) }}"></label>
            @if($kind === 'expense')
                <label class="col-md-6">Existing supplier ID (optional)<input class="form-control" name="supplier_id" type="number" min="1" value="{{ old('supplier_id', $document?->supplier_id) }}">
                    @if($supplier)<span class="small">{{ $supplier->code }} · {{ $supplier->name }}</span>@endif</label>
                <label class="col-md-6">Due date<input class="form-control" type="date" name="due_on" value="{{ old('due_on', $document?->due_on) }}"></label>
                @foreach(['cgst','sgst','utgst','igst'] as $tax)
                    <label class="col-md-3">Recorded {{ strtoupper($tax) }} (₹)<input class="form-control" name="{{ $tax }}" inputmode="decimal" value="{{ old($tax, $document ? $money($document->{$tax.'_minor'}) : '') }}"></label>
                @endforeach
            @endif
            <label class="col-md-6">Settlement method<select class="form-select" name="method" @required($kind === 'income')>
                <option value="">{{ $kind === 'expense' ? 'Unpaid expense' : 'Choose method' }}</option>
                @foreach(\App\Models\Billing\SalesPayment::METHODS as $code => $label)<option value="{{ $code }}" @selected(old('method', $document?->payment_method) === $code)>{{ $label }}</option>@endforeach
            </select></label>
            <label class="col-md-6">Private supporting document<input class="form-control" type="file" name="attachment" accept="application/pdf,image/jpeg,image/png">
                <span class="small text-secondary">PDF, JPEG or PNG up to 4 MB.</span></label>
            <label class="col-12">Description<input class="form-control" name="description" required maxlength="500" value="{{ old('description', $document?->description) }}"></label>
            <label class="col-12">Notes<textarea class="form-control" name="notes" maxlength="1000" rows="2">{{ old('notes', $document?->notes) }}</textarea></label>
        </div>
        <div class="card-footer"><button class="btn btn-primary">Save draft</button></div>
    </form>
@endsection
