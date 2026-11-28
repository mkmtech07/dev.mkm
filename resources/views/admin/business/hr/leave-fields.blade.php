<label class="col-md-4">Leave type <select class="form-select" name="leave_type_id" required><option value="">Select type</option>
    @foreach($types as $type)<option value="{{ $type->id }}">{{ $type->name }} ({{ $type->paid ? 'paid' : 'unpaid' }})</option>@endforeach
</select></label>
<label class="col-md-3">From <input class="form-control" type="date" name="starts_on" required></label>
<label class="col-md-3">Through <input class="form-control" type="date" name="ends_on" required></label>
<label class="col-md-2"><input type="hidden" name="half_day" value="0"><input class="form-check-input" name="half_day" type="checkbox" value="1"> Half-day</label>
<label class="col-md-8">Reason <input class="form-control" name="reason" maxlength="500" required></label>
<div class="col-auto"><button class="btn btn-primary">Request leave</button></div>
