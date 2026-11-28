<form method="GET" class="row g-2 mb-3 align-items-end">
    <label class="col-md-3">Search <input class="form-control" name="search" value="{{ request('search') }}" maxlength="100"></label>
    <label class="col-md-2">From (IST)<input class="form-control" name="from" type="date" value="{{ request('from') }}"></label>
    @unless($calendar ?? false)
        <label class="col-md-2">Through (IST)<input class="form-control" name="to" type="date" value="{{ request('to') }}"></label>
    @endunless
    @foreach(['branches' => ['branch_id', 'Branch'], 'users' => ['assigned_user_id', 'Assigned user'], 'pipelines' => ['pipeline_id', 'Pipeline'],
        'sources' => ['source_id', 'Lead source']] as $directory => [$field, $label])
        @continue($directory === 'pipelines' && isset($kind) && $kind !== 'opportunities')
        @continue($directory === 'sources' && ($kind ?? '') !== 'leads')
        <label class="col-md-2">{{ $label }}
            <select class="form-select" name="{{ $field }}"><option value="">All</option>
            @foreach($directories[$directory] as $option)
                <option value="{{ $option->id }}" @selected(request($field) == $option->id)>{{ $option->name }}</option>
            @endforeach
            </select>
        </label>
    @endforeach
    @if(isset($kind))
        @php($states = match($kind) {
            'leads' => array_keys(\App\Services\Crm\CrmSales::LEAD_STATES),
            'opportunities' => ['open','won','lost'],
            default => ['open','upcoming','today','overdue','completed','cancelled'],
        })
        <label class="col-md-2">Status
            <select class="form-select" name="status"><option value="">All</option>
                @foreach($states as $state)<option value="{{ $state }}" @selected(request('status') === $state)>{{ ucfirst($state) }}</option>@endforeach
            </select>
        </label>
        @if($kind === 'activities')
            <label class="col-md-2">Activity type
                <select name="activity_kind" class="form-select"><option value="">All</option>
                @foreach(\App\Services\Crm\CrmActivities::KINDS as $key => $label)
                    <option value="{{ $key }}" @selected(request('activity_kind') === $key)>{{ $label }}</option>
                @endforeach
                </select>
            </label>
        @endif
    @endif
    <div class="col-auto"><button class="btn btn-outline-primary">Apply filters</button></div>
</form>
