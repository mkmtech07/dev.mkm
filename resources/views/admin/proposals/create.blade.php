@extends('layouts.admin')

@section('title', 'Create Proposal')
@section('page-title', 'Create Proposal')

@section('content')
    <form method="POST" action="{{ route('admin.proposals.store') }}">
        @csrf
        @include('admin.proposals.form', ['submitLabel' => 'Create Proposal'])
    </form>
@endsection
