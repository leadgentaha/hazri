@extends('layouts.print', [
    'title' => 'Synced ZKTeco Device Punches',
    'subtitle' => 'Biometric terminal punch log',
    'orientation' => 'portrait',
])

@section('content')
    @if ($truncated)
        <p class="trunc-note">Showing the first 500 of {{ number_format($totalMatching) }} device punches. Filter by date to print a specific day.</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>Punch time</th>
                <th>Device</th>
                <th>PIN</th>
                <th>Employee</th>
                <th>Type</th>
                <th>Attendance record</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="mono">{{ $log->punched_at->format('j M Y, H:i:s') }}</td>
                    <td>{{ $log->device?->name ?? '—' }}</td>
                    <td class="mono">{{ $log->device_user_id }}</td>
                    <td>{{ $log->employee ? $log->employee->employee_code.' · '.$log->employee->full_name : 'Unmatched PIN' }}</td>
                    <td>{{ $log->punchStateLabel() }}</td>
                    <td>{{ $log->attendanceRecord ? $log->attendanceRecord->work_date->format('j M Y').' ('.$log->attendanceRecord->workflow_state.')' : 'Log only' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted" style="text-align:center;padding:16px;">No device punches match the current filters.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
