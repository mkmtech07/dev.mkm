<section class="card content-card p-3 mt-3" aria-labelledby="crm-communication-heading">
    @php($preferences = $communications['preferences'])
    <h2 id="crm-communication-heading" class="h5">Customer tags and marketing consent</h2>
    <p>Tags {{ $communications['tags']->implode(', ') ?: 'None assigned' }}</p>
    @if($preferences)
        <p>Recorded on {{ \Illuminate\Support\Carbon::parse($preferences->updated_at, 'UTC')->timezone(\App\Services\Billing\Gst::TIMEZONE)->format('d M Y, H:i') }} IST from {{ $preferences->source }}.</p>
    @else
        <p>No marketing consent recorded.</p>
    @endif
    @if($communications['manage'])
        <form method="POST" action="{{ route('admin.business.crm.customer.consent', [$tenant, $customer->id]) }}" class="mb-3">
            @csrf
            <fieldset><legend class="h6">Marketing permissions</legend>
                @foreach([...\App\Services\Crm\CrmCustomers::CHANNELS, 'do_not_contact' => 'Do not contact'] as $field => $label)
                    <input type="hidden" name="{{ $field }}" value="0">
                    <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $preferences?->{$field}))> {{ $label }}</label>
                @endforeach
            </fieldset>
            <div class="d-flex flex-wrap gap-2 align-items-end mt-2">
                <label>Consent or withdrawal source <input class="form-control" name="source" maxlength="150" value="{{ old('source') }}" required></label>
                <button class="btn btn-primary">Save consent</button>
            </div>
        </form>
        @if($communications['availableTags']->isNotEmpty())
            <form method="POST" action="{{ route('admin.business.crm.customer.tags', [$tenant, $customer->id]) }}" class="d-flex gap-2 flex-wrap align-items-end">
                @csrf
                <label>Customer tag <select name="tag_id" class="form-select" required>
                    @foreach($communications['availableTags'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select></label>
                <button name="active" value="1" class="btn btn-outline-primary">Assign tag</button>
                <button name="active" value="0" class="btn btn-outline-secondary">Remove tag</button>
            </form>
        @endif
    @elseif($preferences)
        <ul class="mb-0">
            @foreach(\App\Services\Crm\CrmCustomers::CHANNELS as $field => $label)
                <li>{{ $label }} {{ $preferences->{$field} ? 'allowed' : 'opted out' }}</li>
            @endforeach
            @if($preferences->do_not_contact)<li>Do not contact</li>@endif
        </ul>
    @endif
</section>
