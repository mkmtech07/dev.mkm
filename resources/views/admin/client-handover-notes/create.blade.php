@extends('layouts.admin')

@section('title', 'Create Handover Note')
@section('page-title', 'Create Client Handover Note')

@section('content')
    <form method="POST" action="{{ route('admin.client-handover-notes.store') }}">
        @csrf
        @include('admin.client-handover-notes.form', ['submitLabel' => 'Create Handover Note'])
    </form>
@endsection
