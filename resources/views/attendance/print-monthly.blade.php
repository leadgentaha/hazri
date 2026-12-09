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
    <p>Only recorded manual attendance is shown. No missing or late statuses are inferred.</p>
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
