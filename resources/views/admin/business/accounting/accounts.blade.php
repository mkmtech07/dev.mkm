@extends('layouts.admin')
@section('page-title', 'Chart of Accounts')
@section('content')
    @include('admin.business.billing.errors')
    <section class="card content-card mb-3"><div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Code</th><th>Name</th><th>Parent</th><th>Class and subtype</th><th>Normal</th><th>Scope</th><th>Status</th></tr></thead>
        <tbody>@forelse($accounts as $account)
            <tr><td>{{ $account->code }}</td>
                <td>@if($canManage && !$account->system_key)<a href="{{ route('admin.business.accounting.accounts', [$tenant, $account->id]) }}">{{ $account->name }}</a>@else{{ $account->name }}@endif
                    @if($account->description)<div class="small text-secondary">{{ $account->description }}</div>@endif</td>
                <td>{{ $accounts->get($account->parent_id)?->name ?? '—' }}</td><td>{{ ucfirst($account->classification) }} · {{ str_replace('_',' ',$account->subtype) }}</td>
                <td>{{ ucfirst($account->normal_side) }}</td><td>{{ $account->branch_id ? ($branches[$account->branch_id] ?? 'Branch #'.$account->branch_id) : 'Shared' }}</td>
                <td>{{ $account->active ? 'Active' : 'Inactive' }} · {{ $account->postable ? 'Posting' : 'Group' }}
                    @if($account->system_key) · System @endif @if($account->controlled) · Controlled @endif</td></tr>
        @empty<tr><td colspan="7">Prepare the chart in Accounting settings.</td></tr>@endforelse</tbody>
    </table></div></section>
    @if($canManage && $accounts->isNotEmpty() && !$selected?->system_key)
        <form class="card content-card mb-3" method="POST" action="{{ route('admin.business.accounting.accounts.store', [$tenant, ...($selected ? [$selected->id] : [])]) }}">
            @include('admin.business.accounting.scope')
            <div class="card-header"><h2 class="h6 mb-0">{{ $selected ? 'Edit '.$selected->code : 'Add account' }}</h2></div>
            <div class="card-body row g-2">
                <label class="col-md-3">Code<input class="form-control" name="code" required maxlength="24" value="{{ old('code', $selected?->code) }}"></label>
                <label class="col-md-5">Name<input class="form-control" name="name" required maxlength="120" value="{{ old('name', $selected?->name) }}"></label>
                <label class="col-md-4">Classification<select class="form-select" name="classification">@foreach(array_keys($types) as $type)<option value="{{ $type }}" @selected(old('classification', $selected?->classification) === $type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
                <label class="col-md-3">Subtype<select class="form-select" name="subtype">
                    @foreach($types as $type => $subtypes)<optgroup label="{{ ucfirst($type) }}">@foreach($subtypes as $subtype)<option value="{{ $subtype }}" @selected(old('subtype', $selected?->subtype) === $subtype)>{{ str_replace('_',' ',$subtype) }}</option>@endforeach</optgroup>@endforeach
                </select></label>
                <label class="col-md-3">Parent group<select class="form-select" name="parent_id"><option value="">None</option>
                    @foreach($accounts->where('postable', false) as $parent)<option value="{{ $parent->id }}" @selected(old('parent_id', $selected?->parent_id) == $parent->id)>{{ $parent->code }} · {{ $parent->name }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Restriction<select class="form-select" name="branch_id"><option value="">Shared</option>
                    @foreach($branches as $id => $name)<option value="{{ $id }}" @selected(old('branch_id', $selected?->branch_id) == $id)>{{ $name }}</option>@endforeach
                </select></label>
                <label class="col-md-3">Posting<select class="form-select" name="postable"><option value="1" @selected(old('postable', $selected?->postable ?? 1))>Posting account</option><option value="0" @selected(!old('postable', $selected?->postable ?? 1))>Group</option></select></label>
                <label class="col-md-3">Status<select class="form-select" name="active"><option value="1" @selected(old('active', $selected?->active ?? 1))>Active</option><option value="0" @selected(!old('active', $selected?->active ?? 1))>Inactive</option></select></label>
                <label class="col-md-9">Description<input class="form-control" name="description" maxlength="500" value="{{ old('description', $selected?->description) }}"></label>
            </div>
            <div class="card-footer"><button class="btn btn-primary">Save account</button>
                @if($selected)<a class="btn btn-light" href="{{ route('admin.business.accounting.accounts', $tenant) }}">Add a different account</a>@endif
            </div>
        </form>
    @endif
    @if($canManage && $accounts->isNotEmpty())
        <section class="card content-card mb-3">
            <div class="card-header"><h2 class="h6 mb-0">Current payment mappings</h2></div>
            <ul class="list-group list-group-flush">@foreach($mappings as $mapping)
                <li class="list-group-item">{{ \App\Models\Billing\SalesPayment::METHODS[$mapping->method] }} · {{ $branches[$mapping->branch_id] ?? ($mapping->branch_id ? 'Branch #'.$mapping->branch_id : 'Business default') }} · {{ $accounts[$mapping->account_id]->name }}</li>
            @endforeach</ul>
        </section>
        <form class="card content-card" method="POST" action="{{ route('admin.business.accounting.mappings.store', $tenant) }}">
            @include('admin.business.accounting.scope')
            <div class="card-header"><h2 class="h6 mb-0">Payment method mapping</h2></div>
            <div class="card-body d-flex flex-wrap gap-2 align-items-end">
                <label class="form-label mb-0">Method<select class="form-select" name="method">
                    @foreach(\App\Models\Billing\SalesPayment::METHODS as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                </select></label>
                <label class="form-label mb-0">Mapping scope<select class="form-select" name="branch_id"><option value="">Business default</option>
                    @foreach($branches as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select></label>
                <label class="form-label mb-0">Posting account<select class="form-select" name="account_id" required>
                    @foreach($accounts->where('active',true)->whereIn('subtype',['cash','bank','clearing'])->where('controlled',false) as $account)<option value="{{ $account->id }}">{{ $account->code }} · {{ $account->name }}</option>@endforeach
                </select></label>
                <button class="btn btn-outline-primary">Save mapping</button>
            </div>
        </form>
    @endif
@endsection
