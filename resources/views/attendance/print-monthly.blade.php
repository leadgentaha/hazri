<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Attendance report · {{ $month }}</title>
    <style>
        body { color: #0f172a; font: 13px/1.45 system-ui, sans-serif; margin: 2rem auto; max-width: 1200px; padding: 0 1rem; }
        h1 { margin: 0 0 1rem; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #cbd5e1; padding: .4rem; text-align: left; }
        th { background: #f1f5f9; }
        .toolbar { margin-bottom: 1rem; }
        @media print { body { margin: 0; max-width: none; padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print</button></div>
    <h1>Attendance report · {{ $month }}</h1>
    @php($days = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'))
    <h2>Off days and late arrivals</h2>
    <p>Worked out with each branch's payroll rules, as payroll Calculate does. Late means check-in after shift start plus grace minutes.</p>
    <table style="margin-bottom: 1.5rem">
        <thead><tr><th>Employee ID</th><th>Name</th><th>Branch</th><th>Worked</th><th>Off days</th><th>Allowed</th><th>Beyond allowance</th><th>Late</th><th>Late minutes</th><th>Late days deducted</th><th>Not reviewed</th></tr></thead>
        <tbody>
            @forelse ($employees as $employee)
                @php($o = $outcomes[$employee->id])
                <tr><td>{{ $employee->employee_code }}</td><td>{{ $employee->full_name }}</td><td>{{ $employee->branch->name }}</td><td>{{ $o['worked_days'] }}</td><td>{{ $o['off_days'] }}</td><td>{{ $days($o['allowed_off_days']) }}</td><td>{{ $days($o['extra_off_days']) }}</td><td>{{ $o['late_count'] }}</td><td>{{ $o['late_minutes'] }}</td><td>{{ $o['late_deduction_enabled'] ? $o['late_deducted_days'] : 'Off' }}</td><td>{{ $o['unreviewed_records'] }}</td></tr>
            @empty
                <tr><td colspan="11">No employees in this scope for the month.</td></tr>
            @endforelse
        </tbody>
    </table>
    <h2>Recorded attendance</h2>
    <table>
        <thead><tr><th>Date</th><th>Employee ID</th><th>Name</th><th>Branch</th><th>Department</th><th>Shift</th><th>Status</th><th>Workflow</th></tr></thead>
        <tbody>
            @foreach ($records as $record)
                <tr><td>{{ $record->work_date->format('Y-m-d') }}</td><td>{{ $record->employee->employee_code }}</td><td>{{ $record->employee->full_name }}</td><td>{{ $record->employee->branch->name }}</td><td>{{ $record->employee->department?->name ?? '—' }}</td><td>{{ $record->shift->name }}</td><td>{{ $record->statusOption->label }}</td><td>{{ ucfirst($record->workflow_state) }}</td></tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
