@extends('layouts.admin')
@section('title', 'Fixed Assets')
@section('page-title', 'Fixed Assets')
@section('content')
@include('admin.business.erp.feedback')
@if($asset)
    <a href="{{ route('admin.business.erp.assets', $tenant) }}">Asset register</a>
    <h2 class="h4 mt-2">{{ $asset->code }} · {{ $asset->name }}</h2>
    <p>{{ $asset->description }}</p>
    <dl class="row">
        @php($details = [
            'Category' => $categories[$asset->category_id] ?? null, 'Branch ID' => $asset->branch_id, 'Location' => $asset->location,
            'Status' => str($asset->status)->headline(), 'Condition' => ucfirst($asset->condition), 'Acquired' => $asset->acquired_on,
            'Serial number' => $asset->serial_number, 'Warranty expiry' => $asset->warranty_until, 'Next maintenance' => $asset->maintenance_on,
            'Employee ID' => $assignedEmployee, ...($sources['purchases'] ? ['Supplier ID' => $asset->supplier_id] : []),
            'Purchase invoice ID' => $purchaseInvoice,
            'Acquisition journal ID' => $acquisitionJournal,
            ...($canFinance ? ['Acquisition cost (paise)' => $asset->cost_minor, 'Residual value (paise)' => $asset->residual_minor,
                'Disposed on' => $asset->disposed_on, 'Disposal proceeds (paise)' => $asset->proceeds_minor, 'Disposal book value (paise)' => $asset->disposal_book_minor] : []),
        ])
        @foreach($details as $label => $value)
            @if($value !== null)<dt class="col-sm-5">{{ $label }}</dt><dd class="col-sm-7">{{ $value }}</dd>@endif
        @endforeach
    </dl>
    @if($asset->status !== 'disposed')
        @php($actions = [
            'transfer' => ['Branch or location transfer', ['branch_id' => ['Destination branch ID', 'number', $asset->branch_id], 'location' => ['Location', 'text', $asset->location]]],
            'condition' => ['Condition change', ['condition' => ['Condition', ['new'=>'New','good'=>'Good','fair'=>'Fair','poor'=>'Poor','unusable'=>'Unusable'], $asset->condition]]],
            'maintenance' => ['Record maintenance', ['maintenance_on' => ['Next maintenance date', 'date']]],
            'warranty' => ['Update warranty', ['warranty_until' => ['Warranty expiry', 'date', $asset->warranty_until]]],
            'status' => ['Change asset status', ['status' => ['Status', ['active'=>'Active','maintenance'=>'Under maintenance','inactive'=>'Inactive'], $asset->status]]],
            ...($sources['hr'] ? ['assignment' => ['Employee assignment', ['employee_id' => ['Active employee ID (blank clears assignment)', 'number', $assignedEmployee]]]] : []),
            ...($canFinance ? ['disposal' => ['Record disposal', ['proceeds_minor' => ['Proceeds in paise', 'number', 0]]]] : []),
        ])
        @foreach($actions as $action => [$name, $extra])
            <details class="mb-2"><summary>{{ $name }}</summary>
                <form method="post" class="row g-2 my-2" action="{{ route('admin.business.erp.assets.change', [$tenant, $asset->id, $action]) }}">
                    @include('admin.business.erp.scope')
                    @include('admin.business.erp.fields', ['fields' => ['event_on' => ['Event date', 'date', today()->toDateString()], 'reason' => ['Reason', 'text'], ...$extra]])
                    <div><button class="btn btn-outline-primary">Save event</button></div>
                </form>
            </details>
        @endforeach
    @endif
    <h2 class="h5 mt-3">Lifecycle history</h2>
    <ul>
        @forelse($events as $event)
            @php($data = json_decode($event->details, true))
            <li>{{ $event->event_on }} · {{ str($event->action)->headline() }} · {{ $data['reason'] ?? 'Asset registered' }}
                @if($event->action === 'transfer') · {{ $data['before']['location'] }} (branch {{ $data['before']['branch_id'] }}) to {{ $data['after']['location'] }} (branch {{ $data['after']['branch_id'] }}) @endif
            </li>
        @empty<li>No events.</li>@endforelse
    </ul>
    {{ $events->links() }}
    @include('admin.business.erp.documents', ['attachmentUrl' => route('admin.business.erp.assets.change', [$tenant, $asset->id, 'attach'])])
    @if($canFinance)
        <h2 class="h5">Depreciation</h2>
        @php($last = end($schedule))
        <p>Calculated accumulated depreciation {{ $last['accumulated_minor'] ?? 0 }} paise · Calculated book value {{ $last['book_minor'] ?? $asset->cost_minor }} paise.</p>
        <details class="mb-2"><summary>Calculated monthly schedule</summary>
            <div class="table-responsive">
                <table class="table"><thead><tr><th>Month</th><th>Charge in paise</th><th>Accumulated in paise</th><th>Book value in paise</th></tr></thead><tbody>
                    @forelse($schedule as $month => $value)<tr><th scope="row">{{ substr($month, 0, 7) }}</th><td>{{ $value['amount_minor'] }}</td><td>{{ $value['accumulated_minor'] }}</td><td>{{ $value['book_minor'] }}</td></tr>
                    @empty<tr><td colspan="4">No completed depreciation months.</td></tr>@endforelse
                </tbody></table>
            </div>
        </details>
        <form method="post" class="d-flex flex-wrap gap-2 align-items-end mb-3" action="{{ route('admin.business.erp.assets.change', [$tenant, $asset->id, 'review']) }}">
            @include('admin.business.erp.scope')
            <label>Completed month <input class="form-control" name="period_on" type="month" required></label>
            <button class="btn btn-outline-primary">Record review</button>
        </form>
        <h3 class="h6">Reviewed periods</h3>
        <ul>
            @forelse($reviews as $review)
                <li class="mb-2">{{ $review->period_on }} · {{ $review->amount_minor }} paise @if($sources['accounting'] && $review->journal_id) · Journal #{{ $review->journal_id }} @elseif($sources['accounting']) · Awaiting posting @endif
                @if($sources['accounting'] && !$review->journal_id && (int) $review->reviewed_by !== $context->membership->user_id)
                    · <a href="{{ route('admin.business.erp.depreciation.show', [$tenant, $review->id]) }}">Review posting</a>
                @endif</li>
            @empty<li>No periods reviewed.</li>@endforelse
        </ul>
        {{ $reviews->links() }}
    @endif
@else
    <div class="table-responsive">
        <table class="table"><thead><tr><th scope="col">Asset</th><th scope="col">Category</th><th scope="col">Location</th><th scope="col">Status</th></tr></thead>
            <tbody>@forelse($rows as $row)
                <tr><th scope="row"><a href="{{ route('admin.business.erp.assets.show', [$tenant, $row->id]) }}">{{ $row->code }} · {{ $row->name }}</a></th>
                <td>{{ $categories[$row->category_id] ?? '' }}</td><td>{{ $row->location }}</td><td>{{ str($row->status)->headline() }}</td></tr>
            @empty<tr><td colspan="4">No assets in this scope.</td></tr>@endforelse</tbody>
        </table>
    </div>
    {{ $rows->links() }}
    @if($canOperate)
        <details><summary>Add asset category</summary>
            <form method="post" action="{{ route('admin.business.erp.assets.category', $tenant) }}" class="row g-2 my-2">
                @include('admin.business.erp.scope')
                @include('admin.business.erp.fields', ['fields' => ['name' => ['Category name', 'text']]])
                <div><button class="btn btn-primary">Add category</button></div>
            </form>
        </details>
    @endif
    @if($canFinance && $context->branch && $categories->isNotEmpty())
        <details @if($errors->any()) open @endif><summary>Register asset</summary>
            <form method="post" action="{{ route('admin.business.erp.assets.store', $tenant) }}" class="row g-2 my-2">
                @include('admin.business.erp.scope')
                @include('admin.business.erp.fields', ['fields' => [
                    'name' => ['Asset name', 'text'], 'code' => ['Code (optional)', 'text'], 'description' => ['Description', 'textarea'],
                    'category_id' => ['Category', $categories->all()], 'location' => ['Location', 'text'], 'serial_number' => ['Serial number', 'text'],
                    'condition' => ['Condition', ['new'=>'New','good'=>'Good','fair'=>'Fair','poor'=>'Poor','unusable'=>'Unusable'], 'good'],
                    'acquired_on' => ['Acquisition date', 'date'], 'warranty_until' => ['Warranty expiry', 'date'], 'maintenance_on' => ['Next maintenance date', 'date'],
                    'cost_minor' => ['Acquisition cost in paise', 'number'], 'residual_minor' => ['Residual value in paise', 'number', 0],
                    'depreciates_on' => ['Depreciation start date', 'date'], 'life_months' => ['Useful life (months, optional)', 'number'],
                    ...($sources['hr'] ? ['employee_id' => ['Employee ID (optional)', 'number']] : []),
                    ...($sources['purchases'] ? ['supplier_id' => ['Supplier ID (optional)', 'number']] : []),
                    ...($sources['purchase_costs'] ? ['purchase_invoice_id' => ['Purchase invoice ID (optional)', 'number']] : []),
                    ...($sources['accounting'] ? ['acquisition_journal_id' => ['Acquisition journal ID (optional)', 'number']] : []),
                ]])
                <div><button class="btn btn-primary">Register asset</button></div>
            </form>
        </details>
    @endif
@endif
@endsection
