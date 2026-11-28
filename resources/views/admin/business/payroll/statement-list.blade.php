<div class="table-responsive"><table class="table">
    <thead><tr><th>Period</th><th>Employee</th><th>Type</th><th>Net salary</th><th>Paid</th><th>Outstanding</th><th>Status</th></tr></thead>
    <tbody>@forelse($statements as $row)
        <tr><td>{{ substr($row->period, 0, 7) }}</td>
            <td><a href="{{ route('admin.business.payroll.'.($personal ? 'me.statement' : (($download ?? false) ? 'download' : 'obligation')), [$tenant, $row->id]) }}">
                {{ $row->employee_code }} · {{ $row->employee_name }}{{ ($download ?? false) ? ' · Download PDF' : '' }}
            </a></td>
            <td>{{ ucfirst($row->kind) }}</td>
            @foreach(['net_minor', 'paid_minor', 'outstanding_minor'] as $field)<td>₹{{ number_format($row->{$field} / 100, 2) }}</td>@endforeach
            <td>{{ ucfirst(str_replace('_', ' ', $row->payment_status)) }}</td></tr>
        @empty<tr><td colspan="7">No finalized statements.</td></tr>@endforelse</tbody>
</table></div>
{{ $statements->links() }}
