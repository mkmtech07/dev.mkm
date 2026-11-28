@extends('layouts.admin')
@section('page-title', 'Leave types')
@section('content')
    @include('admin.business.billing.errors')
    @foreach(collect([null])->concat($rows) as $type)
        <form method="POST" class="card content-card p-3 mb-3" action="{{ route('admin.business.hr.leave.type.save', [$tenant, $type?->id]) }}">
            @csrf
            <div class="row g-2 align-items-end">
                <label class="col-md-2">Code <input class="form-control" name="code" maxlength="24" required value="{{ $type?->code }}"></label>
                <label class="col-md-3">Name <input class="form-control" name="name" maxlength="100" required value="{{ $type?->name }}"></label>
                <label class="col-md-3">Annual allocation (half-days) <input class="form-control" type="number" name="annual_units" required min="0" max="732" value="{{ $type?->annual_units ?? 0 }}"></label>
                <label class="col-md-3">Carry limit (half-days) <input class="form-control" type="number" name="carry_units" required min="0" max="732" value="{{ $type?->carry_units ?? 0 }}"></label>
                @foreach(['paid' => 'Paid', 'allow_overdraw' => 'Allow overdraw', 'active' => 'Active'] as $field => $label)
                    <label class="col-auto"><input type="hidden" name="{{ $field }}" value="0"><input class="form-check-input" name="{{ $field }}" type="checkbox" value="1" @checked($type?->{$field} ?? ($field === 'active'))> {{ $label }}</label>
                @endforeach
                <div class="col-auto"><button class="btn btn-outline-primary">{{ $type ? 'Save type' : 'Add type' }}</button></div>
            </div>
        </form>
    @endforeach
    {{ $rows->links() }}
@endsection
