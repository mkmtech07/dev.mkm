@extends('layouts.admin')
@section('title', 'Reviewed Depreciation')
@section('page-title', 'Reviewed Depreciation')
@section('content')
@include('admin.business.erp.feedback')
@if($asset)
    <p><a href="{{ route('admin.business.erp.assets.show', [$tenant, $asset->id]) }}">{{ $asset->name }}</a></p>
@endif
<dl class="row">
    <dt class="col-sm-4">Period</dt><dd class="col-sm-8">{{ substr($review->period_on, 0, 7) }}</dd>
    <dt class="col-sm-4">Reviewed charge in paise</dt><dd class="col-sm-8">{{ $review->amount_minor }}</dd>
    <dt class="col-sm-4">Posting branch ID</dt><dd class="col-sm-8">{{ $review->branch_id }}</dd>
</dl>
@if($review->journal_id)
    <a href="{{ route('admin.business.accounting.journal', [$tenant, $review->journal_id]) }}">Posted Accounting journal</a>
@elseif((int) $review->reviewed_by !== $context->membership->user_id)
    <form method="post" class="row g-2" action="{{ route('admin.business.erp.depreciation.post', [$tenant, $review->id]) }}">
        @include('admin.business.erp.scope')
        @include('admin.business.erp.fields', ['fields' => [
            'expense_account_id' => ['Depreciation expense account ID', 'number'],
            'accumulated_account_id' => ['Accumulated depreciation account ID', 'number'],
        ]])
        <div><button class="btn btn-primary">Post to Accounting</button></div>
    </form>
@else
    <p>A different authorized operator must post this reviewed period.</p>
@endif
@endsection
