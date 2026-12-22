@extends('layouts.print', [
    'title' => $mode === 'pack' ? 'Employee Profiles' : 'Employee Directory',
    'subtitle' => $employees->count().' '.($employees->count() === 1 ? 'employee' : 'employees'),
    'orientation' => 'portrait',
])

@section('content')
    @if ($truncated)
        <p class="trunc-note">Showing the first 500 of {{ number_format($totalMatching) }} matching employees. Narrow your filters to print a smaller set.</p>
    @endif

    @if ($mode === 'pack')
        @foreach ($employees as $employee)
            <article class="card-block @unless ($loop->last) page-break @endunless">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:1px solid #dde2ea;padding-bottom:8px;margin-bottom:10px;">
                    <div>
                        <p class="mono muted" style="margin:0;font-size:11px;">{{ $employee->employee_code }}</p>
                        <h2 style="margin:2px 0 0;font-size:16px;">{{ $employee->full_name }}</h2>
                        <p class="muted" style="margin:2px 0 0;font-size:11px;">{{ $employee->designation?->name ?? '—' }} · {{ $employee->branch?->name ?? '—' }}</p>
                    </div>
                    <span class="badge">{{ ucfirst($employee->status) }}</span>
                </div>
                <div class="dl-grid">
                    <div class="dl-row"><span class="muted">Branch</span><span>{{ $employee->branch?->name ?? '—' }}</span></div>
                    <div class="dl-row"><span class="muted">Department</span><span>{{ $employee->department?->name ?? '—' }}</span></div>
                    <div class="dl-row"><span class="muted">Employment type</span><span>{{ $employee->employment_type }}</span></div>
                    <div class="dl-row"><span class="muted">Joining date</span><span>{{ $employee->joining_date?->format('j M Y') ?? '—' }}</span></div>
                    <div class="dl-row"><span class="muted">Reporting manager</span><span>{{ $employee->reportingManager?->full_name ?? '—' }}</span></div>
                    @if ($canPrintSalary && $employee->compensationRecords->isNotEmpty())
                        @php($comp = $employee->compensationRecords->first())
                        <div class="dl-row"><span class="muted">Basic salary</span><span><strong>{{ $comp->currency_code }} {{ number_format((float) $comp->basic_salary, 2) }}</strong></span></div>
                    @endif
                    @if ($canPrintSensitive)
                        <div class="dl-row"><span class="muted">Email</span><span>{{ $employee->email ?? '—' }}</span></div>
                        <div class="dl-row"><span class="muted">Phone</span><span>{{ $employee->phone ?? '—' }}</span></div>
                        <div class="dl-row"><span class="muted">Emergency contact</span><span>{{ $employee->emergency_contact_name ?? '—' }}{{ $employee->emergency_contact_phone ? ' ('.$employee->emergency_contact_phone.')' : '' }}</span></div>
                        <div class="dl-row"><span class="muted">Address</span><span>{{ $employee->address ?? '—' }}</span></div>
                    @endif
                </div>
            </article>
        @endforeach
    @else
        <div class="kpi-grid">
            <div class="kpi-card">
                <p class="kpi-label">Employees shown</p>
                <p class="kpi-val">{{ number_format($employees->count()) }}</p>
            </div>
            <div class="kpi-card">
                <p class="kpi-label">Active</p>
                <p class="kpi-val">{{ number_format($employees->where('status', 'active')->whereNull('archived_at')->count()) }}</p>
            </div>
            <div class="kpi-card">
                <p class="kpi-label">Inactive / Offboarded</p>
                <p class="kpi-val">{{ number_format($employees->where('status', 'inactive')->count()) }}</p>
            </div>
            <div class="kpi-card">
                <p class="kpi-label">Branches</p>
                <p class="kpi-val">{{ number_format($employees->pluck('branch_id')->unique()->count()) }}</p>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Full name</th>
                    <th>Branch</th>
                    <th>Department</th>
                    <th>Designation</th>
                    <th>Type</th>
                    <th>Joined</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($employees as $employee)
                    <tr>
                        <td class="mono">{{ $employee->employee_code }}</td>
                        <td><strong>{{ $employee->full_name }}</strong></td>
                        <td>{{ $employee->branch?->name ?? '—' }}</td>
                        <td>{{ $employee->department?->name ?? '—' }}</td>
                        <td>{{ $employee->designation?->name ?? '—' }}</td>
                        <td>{{ $employee->employment_type }}</td>
                        <td class="mono">{{ $employee->joining_date?->format('Y-m-d') ?? '—' }}</td>
                        <td>{{ ucfirst($employee->status) }}{{ $employee->archived_at ? ' (Archived)' : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted" style="text-align:center;padding:16px;">No employees match the selected filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif
@endsection
