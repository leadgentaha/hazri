@extends('layouts.print', [
    'title' => 'Executive Dashboard Summary',
    'subtitle' => 'Workforce, attendance & pending approvals overview',
    'orientation' => 'portrait',
])

@section('content')
    <div class="kpi-grid">
        @if (isset($employeeCounts))
            <div class="kpi-card">
                <p class="kpi-label">Active employees</p>
                <p class="kpi-val">{{ number_format($employeeCounts['active']) }}</p>
                <p class="kpi-sub">{{ number_format($employeeCounts['former']) }} former</p>
            </div>
        @endif
        @if (isset($attendanceSummary))
            <div class="kpi-card">
                <p class="kpi-label">Today's attendance</p>
                <p class="kpi-val">{{ number_format($attendanceSummary['marked'] ?? 0) }}</p>
                <p class="kpi-sub">{{ number_format($attendanceSummary['present'] ?? 0) }} present · {{ number_format($attendanceSummary['late'] ?? 0) }} late</p>
            </div>
        @endif
        <div class="kpi-card">
            <p class="kpi-label">Pending approvals</p>
            <p class="kpi-val">{{ number_format(collect($pending ?? [])->sum(fn ($c) => $c->count())) }}</p>
        </div>
        <div class="kpi-card">
            <p class="kpi-label">Visible branches</p>
            <p class="kpi-val">{{ number_format($branches->count()) }}</p>
        </div>
    </div>

    @if (!empty($branchDistribution) && $branchDistribution->isNotEmpty())
        <h2>Active Headcount by Branch</h2>
        <table>
            <thead><tr><th>Branch</th><th class="num">Active employees</th></tr></thead>
            <tbody>
                @foreach ($branchDistribution as $row)
                    <tr><td>{{ $row->label }}</td><td class="num"><strong>{{ number_format($row->total) }}</strong></td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (!empty($departmentDistribution) && $departmentDistribution->isNotEmpty())
        <h2>Top Departments</h2>
        <table>
            <thead><tr><th>Department</th><th class="num">Active employees</th></tr></thead>
            <tbody>
                @foreach ($departmentDistribution as $row)
                    <tr><td>{{ $row->label }}</td><td class="num">{{ number_format($row->total) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
