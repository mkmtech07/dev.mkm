@extends('layouts.admin')
@section('page-title', ucfirst($kind).' voucher')
@section('content')
    @include('admin.business.billing.errors')
    <form class="card content-card" method="POST" enctype="multipart/form-data" action="{{ route('admin.business.accounting.journal.store', [$tenant, ...($entry ? [$entry->id] : [])]) }}">
        @include('admin.business.accounting.scope')
        <input type="hidden" name="kind" value="{{ $kind }}">
        <input type="hidden" name="request_key" value="{{ old('request_key', $key) }}">
        <div class="card-body">
            <p>Posting scope <strong>{{ $context->branch?->name ?? 'Business-level' }}</strong></p>
            @if($kind === 'contra')<p class="text-secondary">Debit the receiving cash, bank or clearing account and credit the sending account.</p>@endif
            <div class="row g-2 mb-3">
                <label class="col-md-3">Date<input class="form-control" type="date" name="journal_date" required value="{{ old('journal_date', $entry?->journal_date ?? $defaultDate) }}"></label>
                <label class="col-md-4">Reference<input class="form-control" name="reference" maxlength="160" value="{{ old('reference', $entry?->reference) }}"></label>
                <label class="col-md-5">Narration<input class="form-control" name="narration" maxlength="500" required value="{{ old('narration', $entry?->narration) }}"></label>
            </div>
            @include('admin.business.accounting.lines-form')
            <label class="form-label mt-3">Private supporting document (PDF, JPEG or PNG, up to 4 MB)
                <input class="form-control" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png">
            </label>
        </div>
        <div class="card-footer d-flex gap-2">
            <button class="btn btn-outline-primary" name="submit_action" value="save">Save draft</button>
            <button class="btn btn-primary" name="submit_action" value="post">Post voucher</button>
        </div>
    </form>
@endsection
