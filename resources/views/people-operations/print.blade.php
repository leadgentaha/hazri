@extends('layouts.print', [
    'title' => 'Leave & Salary Advances Report',
    'subtitle' => 'Branch leave requests and salary advances',
    'orientation' => 'portrait',
])

@section('content')
    <div class="kpi-grid">
        <div class="kpi-card"><p class="kpi-label">Leave requests</p><p class="kpi-val">{{ $leaves->count() }}</p></div>
        <div class="kpi-card"><p class="kpi-label">Approved leaves</p><p class="kpi-val">{{ $leaves->where('status', 'approved')->count() }}</p></div>
        <div class="kpi-card"><p class="kpi-label">Salary advances</p><p class="kpi-val">{{ $advances->count() }}</p></div>
        <div class="kpi-card"><p class="kpi-label">Disbursed advances</p><p class="kpi-val">{{ $advances->where('status', 'disbursed')->count() }}</p></div>
    </div>

    @can('leaves.view')
        <h2>Leave Requests ({{ $leaves->count() }})</h2>
        <table>
            <thead><tr><th>Code</th><th>Employee</th><th>Branch</th><th>Leave type</th><th>Dates</th><th class="num">Days</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($leaves as $leave)
                    <tr>
                        <td class="mono">{{ $leave->employee->employee_code }}</td>
                        <td><strong>{{ $leave->employee->full_name }}</strong></td>
                        <td>{{ $leave->branch->name }}</td>
                        <td>{{ $leave->leaveType->name }} ({{ $leave->leaveType->is_paid ? 'Paid' : 'Unpaid' }})</td>
                        <td class="mono">{{ $leave->starts_on->format('j M Y') }} – {{ $leave->ends_on->format('j M Y') }}</td>
                        <td class="num">{{ $leave->starts_on->diffInDays($leave->ends_on) + 1 }}</td>
                        <td>{{ ucfirst($leave->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted" style="text-align:center;padding:14px;">No leave requests match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endcan

    @can('advances.view')
        <h2>Salary Advances ({{ $advances->count() }})</h2>
        <table>
            <thead><tr><th>Code</th><th>Employee</th><th>Branch</th><th class="num">Requested</th><th class="num">Approved</th><th class="num">Repaid</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($advances as $adv)
                    <tr>
                        <td class="mono">{{ $adv->employee->employee_code }}</td>
                        <td><strong>{{ $adv->employee->full_name }}</strong></td>
                        <td>{{ $adv->branch->name }}</td>
                        <td class="num">{{ $adv->currency_code }} {{ number_format((float) $adv->requested_amount, 2) }}</td>
                        <td class="num">{{ $adv->approved_amount ? $adv->currency_code.' '.number_format((float) $adv->approved_amount, 2) : '—' }}</td>
                        <td class="num">{{ $adv->currency_code }} {{ number_format((float) $adv->repayments->sum('amount'), 2) }}</td>
                        <td>{{ ucfirst($adv->status) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted" style="text-align:center;padding:14px;">No salary advances match these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endcan
@endsection
