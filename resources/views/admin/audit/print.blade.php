@extends('layouts.print', [
    'title' => 'Audit Log Report',
    'subtitle' => $logs->count().' event(s)',
    'orientation' => 'portrait',
])

@section('content')
    @if ($truncated)
        <p class="trunc-note">Showing the first 300 of {{ number_format($totalMatching) }} audit log entries.</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>Time</th>
                <th>Actor</th>
                <th>Event</th>
                <th>Subject</th>
                <th>IP</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($logs as $log)
                <tr>
                    <td class="mono">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $actors[$log->actor_id] ?? 'System' }}</td>
                    <td class="mono">{{ $log->event }}</td>
                    <td class="mono">{{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '—' }}</td>
                    <td class="mono">{{ $log->ip_address ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted" style="text-align:center;padding:16px;">No audit logs match the current filters.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
