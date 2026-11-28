<label class="col-md-3">Status <select class="form-select" name="status" required>
    @foreach(\App\Services\Hr\Attendance::STATUSES as $option)
        <option value="{{ $option }}" @selected(($row->status ?? '') === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>
    @endforeach
</select></label>
@foreach(['check_in' => ['Check-in (IST)', 'checked_in_at'], 'check_out' => ['Check-out (IST)', 'checked_out_at']] as $field => [$label, $property])
    <label class="col-md-3">{{ $label }} <input class="form-control" type="datetime-local" name="{{ $field }}"
        value="{{ isset($row->{$property}) ? \Carbon\CarbonImmutable::parse($row->{$property}, 'UTC')->setTimezone(\App\Services\Billing\Gst::TIMEZONE)->format('Y-m-d\TH:i') : '' }}"></label>
@endforeach
@unless($personal)
    <label class="col-md-3">Approved overtime (min) <input class="form-control" type="number" name="overtime_minutes" min="0" max="480" value="{{ $row->overtime_minutes ?? 0 }}"></label>
@endunless
