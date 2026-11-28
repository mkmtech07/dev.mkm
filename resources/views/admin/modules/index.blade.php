@extends('layouts.admin')

@section('title', 'Module Manager')
@section('page-title', 'Module Manager')

@section('content')
    <div class="d-flex flex-wrap gap-2 mb-4">
        <a class="btn btn-primary" href="{{ route('admin.tenants.index') }}">Businesses</a>
        <a class="btn btn-outline-primary" href="{{ route('admin.subscription-plans.index') }}">Subscription plans</a>
    </div>
    <div class="card content-card table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th scope="col">Module</th><th scope="col">Category</th><th scope="col">Availability</th><th scope="col">Dependencies</th><th scope="col">Usage limit</th></tr></thead>
            <tbody>
                @foreach($registry as $key => $module)
                    <tr>
                        <td><div class="fw-semibold">{{ $module['name'] }}</div><div class="text-secondary small">{{ $module['description'] }}</div><code>{{ $key }}</code></td>
                        <td>{{ $module['category'] }}</td>
                        <td><span class="badge {{ $module['available'] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $module['available'] ? 'Implemented' : 'Planned' }}</span></td>
                        <td>{{ collect($module['dependencies'])->map(fn ($dependency) => $registry[$dependency]['name'])->join(', ') ?: '—' }}</td>
                        <td>{{ $module['limit'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
