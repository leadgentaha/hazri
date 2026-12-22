@extends('layouts.print', [
    'title' => 'Daily Attendance Register',
    'subtitle' => \Carbon\CarbonImmutable::parse($date)->format('l, j F Y'),
    'orientation' => 'portrait',
])

@section('content')
    <div class="kpi-grid">
        <div class="kpi-card">
            <p class="kpi-label">Records shown</p>
            <p class="kpi-val">{{ number_format($kpis['total']) }}</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Present</p>
            <p class="kpi-val">{{ number_format($kpis['present']) }}</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Late</p>
            <p class="kpi-val">{{ number_format($kpis['late']) }}</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Total hours worked</p>
            <p class="kpi-val">{{ $kpis['worked_label'] }}</p>
        </div>
    </div>

    @if ($truncated)
        <p class="trunc-note">Showing the first 500 of {{ number_format($totalMatching) }} matching records. Narrow your filters to print a smaller set.</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Employee</th>
                <th>Branch / Dept</th>
                <th>Shift</th>
                <th>Status</th>
                <th>Check-in</th>
                <th>Check-out</th>
                <th>Worked</th>
                <th>Note</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $record)
                <tr>
                    <td class="mono">{{ $record->employee->employee_code }}</td>
                    <td><strong>{{ $record->employee->full_name }}</strong></td>
                    <td>{{ $record->employee->branch->name }}{{ $record->employee->department ? ' · '.$record->employee->department->name : '' }}</td>
                    <td>{{ $record->shift->name }}</td>
                    <td>{{ $record->statusOption->label }}</td>
                    <td class="num">{{ $record->check_in ? substr($record->check_in, 0, 5) : '—' }}</td>
                    <td class="num">{{ $record->check_out ? substr($record->check_out, 0, 5) : '—' }}</td>
                    <td class="num"><strong>{{ $record->workedDurationLabel() ?? '—' }}</strong></td>
                    <td class="muted">{{ $record->note ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted" style="text-align:center;padding:16px;">No attendance records match the selected filters.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
