<form class="card content-card p-3 my-3" method="post" action="{{ route('admin.business.payroll.'.($personal ? 'me.request' : 'financing.request'), $tenant) }}">
    @include('admin.business.payroll.scope')
    <h2 class="h5">Request an interest-free advance or loan</h2>
    <div class="row g-2">
        @unless($personal)@include('admin.business.payroll.employee-select')@endunless
        <label class="col-md-3">Type <select name="kind" class="form-select"><option value="advance">Salary advance</option><option value="loan">Employee loan</option></select></label>
        <label class="col-md-3">Principal in paise <input type="number" name="principal_minor" class="form-control" min="1" required></label>
        <label class="col-md-3">Monthly installments <input type="number" name="installment_count" class="form-control" min="1" max="60" required></label>
        <label class="col-md-3">First installment month <input type="month" name="first_period" class="form-control" required></label>
        <label class="col-md-6">Reason <input name="reason" class="form-control" maxlength="500" required></label>
    </div>
    <button class="btn btn-primary mt-2 align-self-start">Submit request</button>
</form>
