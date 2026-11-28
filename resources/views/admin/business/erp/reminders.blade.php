@extends('layouts.admin')
@section('title', 'ERP Reminders')
@section('page-title', 'ERP Reminders')
@section('content')
@include('admin.business.erp.feedback')
<ul class="list-group">
    @forelse($rows as $reminder)
        <li class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span>{{ $reminder['label'] }} <small class="text-secondary">{{ $reminder['created_at'] }}</small></span>
            @if(!$reminder['read'])
                <form method="post" action="{{ route('admin.business.erp.reminders.read', [$tenant, $reminder['id']]) }}">
                    @include('admin.business.erp.scope')
                    <button class="btn btn-sm btn-outline-primary">Mark as read</button>
                </form>
            @endif
        </li>
    @empty<li class="list-group-item">No reminders in this scope.</li>@endforelse
</ul>
{{ $rows->links() }}
@endsection
