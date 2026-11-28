@extends('layouts.admin')
@section('page-title', $employee ? $employee->name : 'Add employee')
@section('content')
    @include('admin.business.billing.errors')
    <a class="btn btn-outline-secondary mb-3" href="{{ route('admin.business.hr.employees.index', $tenant) }}">Employee directory</a>
    @if($selectedBranch && $admin && $employee)
        <p class="text-muted">Select All branches in the workspace to transfer this employee.</p>
    @endif
    <form class="card content-card p-3 mb-4" method="POST" action="{{ route('admin.business.hr.employees.save', [$tenant, $employee?->id]) }}">
        @csrf
        @if($employee)<input type="hidden" name="version" value="{{ $employee->version }}">@endif
        <fieldset class="row g-3" @disabled(!$editable)>
            <legend class="h5">Employment</legend>
            <label class="col-md-3">Employee code <input class="form-control" name="code" required maxlength="32" value="{{ old('code', $employee?->code) }}"></label>
            <label class="col-md-5">Full name <input class="form-control" name="name" required maxlength="160" value="{{ old('name', $employee?->name) }}"></label>
            <label class="col-md-4">Joining date <input type="date" class="form-control" name="joined_on" required value="{{ old('joined_on', $employee?->joined_on) }}" @readonly($employee)></label>
            @if($selectedBranch)
                <p class="col-md-4 mb-0">Branch <span class="d-block fw-medium">{{ $selectedBranch->name }}</span></p>
            @else
                <label class="col-md-4">Branch <select class="form-select" name="branch_id" required><option value="">Select branch</option>
                    @foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id', $employee?->branch_id) == $branch->id)>{{ $branch->name }}</option>@endforeach
                </select></label>
            @endif
            @foreach(['department_id' => ['Department', $departments], 'designation_id' => ['Designation', $designations], 'manager_id' => ['Reporting manager', $managers]] as $field => [$label, $options])
                <label class="col-md-4">{{ $label }} <select class="form-select" name="{{ $field }}"><option value="">Unassigned</option>
                    @foreach($options as $option)
                        @if(($option->active ?? true) || $employee?->{$field} === $option->id)
                            <option value="{{ $option->id }}" @selected(old($field, $employee?->{$field}) == $option->id)>{{ $option->name }}{{ isset($option->branch) ? ' · '.$option->branch : '' }}{{ ($option->active ?? true) ? '' : ' (inactive)' }}</option>
                        @endif
                    @endforeach
                </select></label>
            @endforeach
            @foreach(['employment_type' => ['Employment type', \App\Models\Hr\Employee::TYPES], 'status' => ['Employment status', \App\Models\Hr\Employee::STATUSES]] as $field => [$label, $options])
                <label class="col-md-4">{{ $label }} <select class="form-select" name="{{ $field }}" required>
                    @foreach($options as $option)
                        <option value="{{ $option }}" @selected(old($field, $employee?->{$field}) === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
                    @endforeach
                </select></label>
            @endforeach
            @if($employee)
                <label class="col-md-4">Change effective on <input type="date" class="form-control" name="effective_on" min="{{ $employee->effective_on }}" value="{{ old('effective_on') }}"></label>
                <label class="col-md-8">Reason for employment change <input class="form-control" name="reason" maxlength="500" value="{{ old('reason') }}"></label>
            @endif
        </fieldset>
        @if($admin)
            <fieldset class="row g-3 pt-3 mt-3 border-top">
                <legend class="h5">Workspace membership</legend>
                <label class="col-md-7">Linked member
                    <select class="form-select" name="membership_id"><option value="">No login linked</option>
                        @foreach($members as $member)
                            <option value="{{ $member->id }}" @selected(old('membership_id', $employee?->membership_id) == $member->id)>{{ $member->name }} ({{ $member->email }})</option>
                        @endforeach
                        @if($employee?->membership_id && !$members->contains('id', $employee->membership_id))
                            <option value="{{ $employee->membership_id }}" selected>Current member (unavailable in this branch)</option>
                        @endif
                    </select>
                </label>
            </fieldset>
            @foreach([
                'personal' => ['Personal information', ['email' => ['Personal email', 'email'], 'phone' => ['Phone', 'tel'], 'birth_date' => ['Date of birth', 'date'],
                    'address' => ['Address', 'text'], 'emergency_name' => ['Emergency contact name', 'text'], 'emergency_phone' => ['Emergency phone', 'tel']]],
                'bank' => ['Bank details', ['holder' => ['Account holder', 'text'], 'bank_name' => ['Bank name', 'text'], 'account' => ['Account number', 'text'], 'ifsc' => ['IFSC', 'text']]],
                'statutory' => ['Statutory identifiers', ['pan' => ['PAN', 'text'], 'uan' => ['UAN', 'text'], 'esi' => ['ESI number', 'text'], 'other' => ['Other identifier', 'text']]],
            ] as $group => [$heading, $fields])
                <details class="mt-3 border-top pt-3">
                    <summary class="fw-medium">{{ $heading }}</summary>
                    <div class="row g-2 mt-2">
                        @foreach($fields as $key => [$label, $type])
                            <label class="col-md-4">{{ $label }} <input class="form-control" type="{{ $type }}" autocomplete="off" name="hr_{{ $group }}[{{ $key }}]" value="{{ $employee?->{$group}[$key] ?? '' }}"></label>
                        @endforeach
                    </div>
                </details>
            @endforeach
        @endif
        @if($editable)<div class="mt-3"><button class="btn btn-primary">Save employee</button></div>@endif
    </form>
    @if($employee && $admin)
        <section class="card content-card p-3 mb-4">
            <h2 class="h5">Private files and photos</h2>
            <form method="POST" enctype="multipart/form-data" class="row g-2 align-items-end mb-3" action="{{ route('admin.business.hr.employees.upload', [$tenant, $employee->id]) }}">
                @csrf
                <label class="col-md-2">File type <select class="form-select" name="kind"><option value="document">Document</option><option value="photo">Photo</option></select></label>
                <label class="col-md-4">Label <input class="form-control" name="label" required maxlength="120"></label>
                <label class="col-md-4">File (up to 4 MB) <input class="form-control" type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf" required></label>
                <div class="col-auto"><button class="btn btn-outline-primary">Upload privately</button></div>
            </form>
            <ul class="mb-0">
                @forelse($documents as $document)
                    <li>{{ ucfirst($document->kind) }} · <a href="{{ route('admin.business.hr.employees.download', [$tenant, $employee->id, $document->id]) }}">{{ $document->label }}</a></li>
                @empty
                    <li>No private files uploaded.</li>
                @endforelse
            </ul>
            {{ $documents->links() }}
        </section>
    @endif
    @if($history)
        <section class="card content-card p-3">
            <h2 class="h5">Employment history</h2>
            <div class="table-responsive"><table class="table">
                <thead><tr><th scope="col">Effective on</th><th scope="col">Branch</th><th scope="col">Department</th><th scope="col">Designation</th><th scope="col">Manager</th><th scope="col">Status</th><th scope="col">Type</th><th scope="col">Reason</th></tr></thead>
                <tbody>@forelse($history as $event)
                    <tr><td>{{ $event->effective_on }}</td><td>{{ $event->branch }}</td><td>{{ $event->department ?: '—' }}</td><td>{{ $event->designation ?: '—' }}</td><td>{{ $event->manager ?: '—' }}</td><td>{{ ucfirst($event->status) }}</td><td>{{ ucfirst(str_replace('_', ' ', $event->employment_type)) }}</td><td>{{ $event->reason ?: '—' }}</td></tr>
                @empty <tr><td colspan="8">No employment history in the selected scope.</td></tr>
                @endforelse</tbody>
            </table></div>
            {{ $history->links() }}
        </section>
    @endif
@endsection
