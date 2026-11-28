<div class="table-responsive"><table class="table">
    <thead><tr><th>Employee</th><th>Type</th><th>Status</th><th>Requested principal</th><th>Outstanding principal</th></tr></thead>
    <tbody>@forelse($rows as $row)
        <tr><td>@if($personal){{ $row->employee_name }}@else<a href="{{ route('admin.business.payroll.financing', [$tenant, $row->id]) }}">{{ $row->employee_name }}</a>@endif</td>
            <td>{{ ucfirst($row->kind) }}</td><td>{{ ucfirst($row->status) }}</td><td>₹{{ number_format($row->principal_minor / 100, 2) }}</td>
            <td>₹{{ number_format($row->balance_minor / 100, 2) }}</td></tr>
    @empty<tr><td colspan="5">No advances or loans.</td></tr>@endforelse</tbody>
</table></div>
{{ $rows->withQueryString()->links() }}
