<div class="table-responsive"><table class="table align-middle">
    <thead><tr><th scope="col">Work date</th>@unless($personal)<th scope="col">Employee</th>@endunless
        <th scope="col">Status</th><th scope="col">Check-in / out (IST)</th><th scope="col">Worked (min)</th>
        <th scope="col">Late / early (min)</th><th scope="col">Overtime (min)</th><th scope="col">Leave</th><th scope="col">Action</th>
    </tr></thead>
    <tbody>@forelse($rows as $row)
        <tr><td>{{ $row->work_date }}</td>@unless($personal)<td>{{ $row->employee_name }} · {{ $row->branch_name }}</td>@endunless
            <td>{{ ucfirst(str_replace('_', ' ', $row->status)) }}</td>
            <td>@foreach([$row->checked_in_at, $row->checked_out_at] as $value)
                <span class="d-block">{{ $value ? \Carbon\CarbonImmutable::parse($value, 'UTC')->setTimezone(\App\Services\Billing\Gst::TIMEZONE)->format('d M H:i') : '—' }}</span>
            @endforeach</td><td>{{ $row->worked_minutes ?? '—' }}</td><td>{{ $row->late_minutes }} / {{ $row->early_minutes }}</td><td>{{ $row->overtime_minutes }}</td>
            <td>{{ $row->leave_units ? ($row->leave_units / 2).' day · '.($row->paid ? 'Paid' : 'Unpaid') : '—' }}</td>
            <td>@if($row->attendance_id && $row->status !== 'approved_leave')
                <details><summary>Request correction</summary>
                    <form method="POST" class="row g-2 my-2" action="{{ route('admin.business.hr.'.($personal ? 'me.' : '').'attendance.correct', [$tenant, $row->attendance_id]) }}">
                        @csrf
                        @include('admin.business.hr.attendance-fields')
                        <label class="col-12">Reason <input class="form-control" name="reason" required maxlength="500"></label>
                        <div class="col-auto"><button class="btn btn-outline-primary btn-sm">Submit for review</button></div>
                    </form>
                </details>
            @endif</td>
        </tr>
    @empty <tr><td colspan="{{ $personal ? 8 : 9 }}">No attendance or approved leave in this period.</td></tr>
    @endforelse</tbody>
</table></div>
{{ $rows->links() }}
