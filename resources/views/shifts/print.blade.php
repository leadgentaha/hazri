@extends('layouts.print', [
    'title' => 'Shifts & Roster Assignments',
    'subtitle' => $shifts->count().' shift(s)',
    'orientation' => 'portrait',
])

@section('content')
    <h2>Shift Definitions</h2>
    <table>
        <thead><tr><th>Code</th><th>Shift</th><th>Branch / Dept</th><th>Timings</th><th class="num">Grace</th><th>Status</th><th class="num">Assigned</th></tr></thead>
        <tbody>
            @forelse ($shifts as $shift)
                <tr>
                    <td class="mono">{{ $shift->code }}</td>
                    <td><strong>{{ $shift->name }}</strong></td>
                    <td>{{ $shift->branch?->name ?? '—' }}{{ $shift->department ? ' · '.$shift->department->name : '' }}</td>
                    <td class="mono">{{ substr($shift->starts_at, 0, 5) }} – {{ substr($shift->ends_at, 0, 5) }}</td>
                    <td class="num">{{ $shift->grace_period_minutes }}m</td>
                    <td>{{ $shift->is_active ? 'Active' : 'Inactive' }}</td>
                    <td class="num">{{ $shift->assignments->count() }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted" style="text-align:center;padding:14px;">No shifts match these filters.</td></tr>
            @endforelse
        </tbody>
    </table>

    @foreach ($shifts as $shift)
        @if ($shift->assignments->isNotEmpty())
            <div class="card-block">
                <h2 style="margin-top:0;">{{ $shift->code }} · {{ $shift->name }} ({{ $shift->assignments->count() }} assigned)</h2>
                <table>
                    <thead><tr><th>Code</th><th>Employee</th><th>Effective from</th></tr></thead>
                    <tbody>
                        @foreach ($shift->assignments as $assignment)
                            <tr>
                                <td class="mono">{{ $assignment->employee?->employee_code ?? '—' }}</td>
                                <td>{{ $assignment->employee?->full_name ?? '—' }}</td>
                                <td class="mono">{{ $assignment->effective_from->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endforeach
@endsection
