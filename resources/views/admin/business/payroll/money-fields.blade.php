<label class="col-md-3">Date <input name="event_on" type="date" class="form-control" required></label>
<label class="col-md-3">Unique reference <input name="reference" class="form-control" maxlength="96" required></label>
@if($money ?? true)
    @if($showAmount ?? true)
        <label class="col-md-3">Amount in paise <input type="number" min="1" name="amount_minor" class="form-control" required></label>
    @endif
    <label class="col-md-3">Recorded method <select name="method" class="form-select">
        @foreach(\App\Services\Payroll\PayrollLedger::METHODS as $method => $label)<option value="{{ $method }}">{{ $label }}</option>@endforeach
    </select></label>
    <label class="col-md-3">Override payment account ID <input name="account_id" type="number" min="1" class="form-control" placeholder="Use mapped account"></label>
@endif
<label class="col-md-{{ ($money ?? true) ? 9 : 6 }}">Reason or evidence <input name="reason" class="form-control" maxlength="500" @required(!($money ?? true))></label>
