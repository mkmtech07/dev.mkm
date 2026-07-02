@extends('layouts.admin')

@section('title', 'Edit '.$project->project_no)
@section('page-title', 'Edit Project Delivery')

@section('content')
    <form method="POST" action="{{ route('admin.client-projects.update', $project) }}">
        @csrf
        @method('PUT')
        @include('admin.client-projects.form', ['submitLabel' => 'Update Project'])
    </form>
@endsection
