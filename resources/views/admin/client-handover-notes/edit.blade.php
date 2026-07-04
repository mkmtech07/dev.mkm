@extends('layouts.admin')

@section('title', 'Edit '.$note->handover_no)
@section('page-title', 'Edit Client Handover Note')

@section('content')
    <form method="POST" action="{{ route('admin.client-handover-notes.update', $note) }}">
        @csrf
        @method('PUT')
        @include('admin.client-handover-notes.form', ['submitLabel' => 'Update Handover Note'])
    </form>
@endsection
