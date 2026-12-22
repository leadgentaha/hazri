@extends('layouts.print', [
    'title' => 'Attendance report · '.$month,
    'subtitle' => $start->format('j M Y').' – '.$end->format('j M Y'),
    'orientation' => 'landscape',
])

@section('content')
    @php($days = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'))

    @if ($truncated)
        <p class="trunc-note">Showing the first 500 of {{ number_format($totalMatching) }} attendance log entries. Filter by branch or employee for a narrower printout.</p>
    @endif

    <h2>Employee Summary &amp; Payroll Outcomes ({{ $employees->count() }})</h2>
    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Employee</th>
                <th>Branch</th>
                <th class="num">Worked days</th>
                <th class="num">Off days</th>
                <th class="num">Allowed</th>
                <th class="num">Extra off</th>
                <th class="num">Late</th>
                <th class="num">Late min</th>
                <th class="num">Late deducted</th>
                <th class="num">Not reviewed</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($employees as $employee)
                @php($o = $outcomes[$employee->id])
                <tr>
                    <td class="mono">{{ $employee->employee_code }}</td>
                    <td><strong>{{ $employee->full_name }}</strong></td>
                    <td>{{ $employee->branch->name }}</td>
                    <td class="num">{{ $o['worked_days'] }}</td>
                    <td class="num">{{ $o['off_days'] }}</td>
                    <td class="num">{{ $days($o['allowed_off_days']) }}</td>
                    <td class="num">{{ $days($o['extra_off_days']) }}</td>
                    <td class="num">{{ $o['late_count'] }}</td>
                    <td class="num">{{ $o['late_minutes'] }}</td>
                    <td class="num">{{ $o['late_deduction_enabled'] ? $o['late_deducted_days'] : 'Off' }}</td>
                    <td class="num">{{ $o['unreviewed_records'] }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="muted" style="text-align:center;padding:14px;">No employees in this scope for the period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Daily Attendance Logs ({{ $records->count() }})</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Code</th>
                <th>Employee</th>
                <th>Branch / Dept</th>
                <th>Shift</th>
                <th>Status</th>
                <th class="num">Check-in</th>
                <th class="num">Check-out</th>
                <th class="num">Worked</th>
                <th>State</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $record)
                <tr>
                    <td class="mono">{{ $record->work_date->format('Y-m-d') }}</td>
                    <td class="mono">{{ $record->employee->employee_code }}</td>
                    <td>{{ $record->employee->full_name }}</td>
                    <td>{{ $record->employee->branch->name }}{{ $record->employee->department ? ' · '.$record->employee->department->name : '' }}</td>
                    <td>{{ $record->shift->name }}</td>
                    <td>{{ $record->statusOption->label }}</td>
                    <td class="num">{{ $record->check_in ? substr($record->check_in, 0, 5) : '—' }}</td>
                    <td class="num">{{ $record->check_out ? substr($record->check_out, 0, 5) : '—' }}</td>
                    <td class="num"><strong>{{ $record->workedDurationLabel() ?? '—' }}</strong></td>
                    <td>{{ ucfirst($record->workflow_state) }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="muted" style="text-align:center;padding:14px;">No recorded attendance for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
