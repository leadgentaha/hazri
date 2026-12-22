@extends('layouts.print', [
    'title' => 'Payroll Register · '.$run->branch->name,
    'subtitle' => $run->period_starts_on->format('j M Y').' – '.$run->period_ends_on->format('j M Y').' · '.ucfirst($run->status),
    'orientation' => 'landscape',
])

@section('content')
    @php
        $totalEarnings = $items->sum('earnings_total');
        $totalDeductions = $items->sum('deductions_total');
        $totalNet = $items->sum('net_total');
        $currency = $items->pluck('currency_code')->filter()->unique()->count() === 1 ? $items->first()?->currency_code : '';
    @endphp

    <div class="kpi-grid">
        <div class="kpi-card">
            <p class="kpi-label">Employees</p>
            <p class="kpi-val">{{ number_format($items->count()) }}</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Total earnings</p>
            <p class="kpi-val">{{ $currency }} {{ number_format((float) $totalEarnings, 2) }}</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Total deductions</p>
            <p class="kpi-val">{{ $currency }} {{ number_format((float) $totalDeductions, 2) }}</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Net payable</p>
            <p class="kpi-val">{{ $currency }} {{ number_format((float) $totalNet, 2) }}</p>
        </div>
    </div>

    @if ($truncated)
        <p class="trunc-note">Showing the first 500 of {{ number_format($totalMatching) }} payroll items.</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Employee</th>
                <th>Department</th>
                <th>Currency</th>
                <th class="num">Earnings</th>
                <th class="num">Deductions</th>
                <th class="num">Net payable</th>
                <th>Details</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($items as $item)
                @php($snap = $item->employee_snapshot ?? [])
                <tr>
                    <td class="mono">{{ $snap['employee_code'] ?? $item->employee?->employee_code ?? '—' }}</td>
                    <td><strong>{{ $snap['full_name'] ?? $item->employee?->full_name ?? 'Employee #'.$item->employee_id }}</strong></td>
                    <td>{{ $snap['department_name'] ?? $item->employee?->department?->name ?? '—' }}</td>
                    <td class="mono">{{ $item->currency_code }}</td>
                    <td class="num">{{ number_format((float) $item->earnings_total, 2) }}</td>
                    <td class="num">{{ number_format((float) $item->deductions_total, 2) }}</td>
                    <td class="num"><strong>{{ number_format((float) $item->net_total, 2) }}</strong></td>
                    <td class="muted">{{ $item->components->count() }} line(s){{ $item->adjustments->isNotEmpty() ? ', '.$item->adjustments->count().' adj.' : '' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted" style="text-align:center;padding:16px;">No payroll items match the current filters.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
