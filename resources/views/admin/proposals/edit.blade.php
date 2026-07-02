@extends('layouts.admin')

@section('title', 'Edit '.$proposal->proposal_no)
@section('page-title', 'Edit Proposal')

@section('content')
    <form method="POST" action="{{ route('admin.proposals.update', $proposal) }}">
        @csrf
        @method('PUT')
        @include('admin.proposals.form', ['submitLabel' => 'Update Proposal'])
    </form>
@endsection
