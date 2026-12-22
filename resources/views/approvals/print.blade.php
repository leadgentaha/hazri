@extends('layouts.print', [
    'title' => 'Approvals Queue Summary',
    'subtitle' => number_format($total).' pending item(s)',
    'orientation' => 'portrait',
])

@section('content')
    <div class="kpi-grid">
        <div class="kpi-card"><p class="kpi-label">Total waiting</p><p class="kpi-val">{{ $total }}</p></div>
        <div class="kpi-card"><p class="kpi-label">Attendance days</p><p class="kpi-val">{{ $counts['attendance'] }}</p></div>
        <div class="kpi-card"><p class="kpi-label">Leaves &amp; advances</p><p class="kpi-val">{{ $counts['leaves'] + $counts['advances'] }}</p></div>
        <div class="kpi-card"><p class="kpi-label">Payroll &amp; budgets</p><p class="kpi-val">{{ $counts['payroll'] + $counts['budgets'] }}</p></div>
    </div>

    @foreach ([
        'leaves' => 'Leave Requests Waiting Approval',
        'advances' => 'Salary Advances Waiting Approval',
        'payroll' => 'Payroll Runs Waiting Action',
        'budgets' => 'Hiring Budgets Waiting Approval',
    ] as $key => $heading)
        @if (($sections[$key] ?? collect())->isNotEmpty())
            <h2>{{ $heading }} ({{ $sections[$key]->count() }})</h2>
            <table>
                <thead><tr><th>Branch</th><th>Subject</th><th>Detail</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($sections[$key] as $row)
                        <tr>
                            <td>{{ $row->branch?->name ?? '—' }}</td>
                            <td>{{ $row->employee?->full_name ?? ($row->period_starts_on?->format('F Y') ?? ($row->designation?->name ?? '—')) }}</td>
                            <td>
                                @if ($key === 'leaves') {{ $row->leaveType?->name }} ({{ $row->starts_on->format('j M') }}–{{ $row->ends_on->format('j M Y') }})
                                @elseif ($key === 'advances') {{ $row->currency_code }} {{ number_format((float) $row->requested_amount, 2) }}
                                @elseif ($key === 'payroll') {{ $row->items_count ?? '' }} item(s)
                                @else Headcount: {{ $row->headcount_limit ?? '—' }}
                                @endif
                            </td>
                            <td>{{ ucfirst($row->status ?? 'pending') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @endforeach
@endsection
