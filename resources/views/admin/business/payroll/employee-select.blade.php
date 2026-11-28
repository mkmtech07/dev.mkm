<label class="col-md-4">Employee
    <select name="employee_id" class="form-select" required>
        <option value="">Select employee</option>
        @foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->code }} · {{ $employee->name }}</option>@endforeach
    </select>
</label>
