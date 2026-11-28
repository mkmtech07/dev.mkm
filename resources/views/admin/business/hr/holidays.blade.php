@extends('layouts.admin')
@section('page-title', 'Holidays')
@section('content')
    @include('admin.business.billing.errors')
    @if($manage)
        <form method="POST" class="card content-card p-3 mb-3" action="{{ route('admin.business.hr.holidays.save', $tenant) }}">@csrf
            <div class="row g-2 align-items-end">
                <label class="col-md-3">Date <input class="form-control" type="date" name="holiday_on" required></label>
                <label class="col-md-4">Name <input class="form-control" name="name" maxlength="120" required></label>
                <label class="col-md-3">Calendar <select class="form-select" name="branch_id"><option value="">Business-wide</option>
                    @foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                </select></label>
                <input type="hidden" name="active" value="1"><div class="col-auto"><button class="btn btn-primary">Save holiday</button></div>
            </div>
        </form>
    @endif
    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3">
        <label>Calendar year <input class="form-control" type="number" name="year" min="1900" max="9998" value="{{ $year }}" required></label>
        <button class="btn btn-outline-primary">Filter</button>
    </form>
    <div class="table-responsive"><table class="table">
        <thead><tr><th scope="col">Date</th><th scope="col">Holiday</th><th scope="col">Calendar</th><th scope="col">Status</th>@if($manage)<th scope="col">Action</th>@endif</tr></thead>
        <tbody>@forelse($holidays as $holiday)
            <tr><td>{{ $holiday->holiday_on }}</td><td>{{ $holiday->name }}</td><td>{{ $holiday->branch_name ?? 'Business-wide' }}</td><td>{{ $holiday->active ? 'Active' : 'Retired' }}</td>
                @if($manage)
                    <td><form method="POST" action="{{ route('admin.business.hr.holidays.save', $tenant) }}">@csrf
                        <input type="hidden" name="holiday_on" value="{{ $holiday->holiday_on }}"><input type="hidden" name="name" value="{{ $holiday->name }}">
                        <input type="hidden" name="branch_id" value="{{ $holiday->branch_id }}">
                        <button class="btn btn-sm btn-outline-secondary" name="active" value="{{ $holiday->active ? 0 : 1 }}">{{ $holiday->active ? 'Retire' : 'Reactivate' }}</button>
                    </form></td>
                @endif
            </tr>
        @empty <tr><td colspan="{{ $manage ? 5 : 4 }}">No holidays in this calendar year.</td></tr>
        @endforelse</tbody>
    </table></div>
    {{ $holidays->links() }}
@endsection
