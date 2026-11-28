<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Payslip</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; color: #182333; font-size: 10pt; }
    h1 { margin: 0 0 10pt; font-size: 16pt; } h2 { font-size: 12pt; margin-top: 13pt; }
    table { border-collapse: collapse; width: 100%; } th, td { border-bottom: 1px solid #ddd; padding: 5pt; text-align: left; }
    .amount { text-align: right; } .reversed { font-weight: bold; color: #8d2020; }
</style></head><body>
<h1>{{ $inputs['business'] }}</h1>
<p>Payslip · {{ substr($record->period, 0, 7) }} · {{ ucfirst($record->kind) }}</p>
<p>{{ $record->employee_code }} · {{ $record->employee_name }}<br>{{ $record->department }} · {{ $record->designation }}</p>
@if($reversed)<p class="reversed">Reversed statement</p>@endif
@if(!empty($inputs['days']))
    @php($days = collect($inputs['days']))
    <p>Payroll day units {{ $days->sum('eligible_units') / 2 }} · Unpaid day units {{ $days->sum('unpaid_units') / 2 }}
        · Approved overtime {{ $days->sum('approved_overtime_minutes') }} minutes</p>
@endif
@foreach(['earning' => 'Earnings', 'deduction' => 'Employee Deductions', 'employer' => 'Employer Contributions'] as $kind => $title)
    @if($lines->contains('kind', $kind))
        <h2>{{ $title }}</h2>
        <table><thead><tr><th>Component</th><th class="amount">INR</th></tr></thead>
            <tbody>@foreach($lines->where('kind', $kind) as $line)
                <tr><td>{{ $line->name }}</td><td class="amount">{{ number_format($line->amount_minor / 100, 2) }}</td></tr>
            @endforeach</tbody></table>
    @endif
@endforeach
<h2>Salary totals</h2>
<table><tbody>
    @foreach(['Gross earnings' => $record->gross_minor, 'Employee deductions' => $record->deductions_minor, 'Net payable' => $record->net_minor,
        'Employer contributions' => $record->employer_minor,
        'Employer cost' => $record->gross_minor + $record->employer_minor - $lines->where('category', 'unpaid_leave')->sum('amount_minor'),
        'Outstanding salary' => $outstanding] as $label => $amount)
        <tr><th>{{ $label }}</th><td class="amount">INR {{ number_format($amount / 100, 2) }}</td></tr>
    @endforeach
</tbody></table>
@if($payments->isNotEmpty())
    <h2>Operator-recorded payments</h2>
    <table><thead><tr><th>Date</th><th>Movement</th><th>Method</th><th class="amount">INR</th></tr></thead>
        <tbody>@foreach($payments as $payment)
            <tr><td>{{ $payment->event_on }}</td><td>{{ ucfirst(str_replace('_', ' ', $payment->kind)) }}</td><td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td><td class="amount">{{ number_format($payment->amount_minor / 100, 2) }}</td></tr>
        @endforeach</tbody></table>
@endif
</body></html>
