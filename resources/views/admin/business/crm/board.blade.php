@extends('layouts.admin')
@section('page-title', 'Sales pipeline')
@section('content')
    @include('admin.business.billing.errors')
    @include('admin.business.crm.filters', ['kind' => 'opportunities'])
    @if(!$board['stages']->isEmpty())
        <p class="text-secondary">Up to 20 opportunities per stage. <a href="{{ route('admin.business.crm.list', [$tenant, 'opportunities', ...request()->only(['from','to','branch_id','assigned_user_id','search','status']), 'pipeline_id' => $id]) }}">View all matching opportunities</a>.</p>
        <div data-crm-board data-config="{{ json_encode($board, JSON_THROW_ON_ERROR) }}">
            <p role="status">Loading the sales pipeline…</p>
        </div>
        <noscript><p>Use the opportunity list to view and change stages.</p></noscript>
    @else
        <p>No pipeline stages are available for this selection.</p>
    @endif
@endsection
