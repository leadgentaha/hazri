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
        @foreach ($employees->chunk(4) as $pageChunk)
            <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-bottom:8px;" class="@unless ($loop->last) page-break @endunless">
                @foreach ($pageChunk as $employee)
                    <article class="card-block" style="margin-bottom:0;padding:10px 12px;">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:1px solid #dde2ea;padding-bottom:6px;margin-bottom:7px;">
                            <div>
                                <p class="mono muted" style="margin:0;font-size:10px;">{{ $employee->employee_code }}</p>
                                <h2 style="margin:1px 0 0;font-size:13.5px;">{{ $employee->full_name }}</h2>
                                <p class="muted" style="margin:1px 0 0;font-size:10px;">{{ $employee->designation?->name ?? '—' }} · {{ $employee->branch?->name ?? '—' }}</p>
                            </div>
                            <span class="badge">{{ ucfirst($employee->status) }}</span>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:3px;">
                            <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Branch</span><span>{{ $employee->branch?->name ?? '—' }}</span></div>
                            <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Department</span><span>{{ $employee->department?->name ?? '—' }}</span></div>
                            <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Type</span><span>{{ $employee->employment_type }}</span></div>
                            <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Joined</span><span>{{ $employee->joining_date?->format('j M Y') ?? '—' }}</span></div>
                            <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Manager</span><span>{{ $employee->reportingManager?->full_name ?? '—' }}</span></div>
                            @if ($canPrintSalary && $employee->compensationRecords->isNotEmpty())
                                @php($comp = $employee->compensationRecords->first())
                                <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Salary</span><span><strong>{{ $comp->currency_code }} {{ number_format((float) $comp->basic_salary, 2) }}</strong></span></div>
                            @endif
                            @if ($canPrintSensitive)
                                <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Email</span><span>{{ $employee->email ?? '—' }}</span></div>
                                <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Phone</span><span>{{ $employee->phone ?? '—' }}</span></div>
                                <div class="dl-row" style="font-size:10.5px;padding:2px 0;"><span class="muted">Emergency</span><span>{{ $employee->emergency_contact_name ?? '—' }}{{ $employee->emergency_contact_phone ? ' ('.$employee->emergency_contact_phone.')' : '' }}</span></div>
                                <div class="dl-row" style="font-size:10.5px;padding:2px 0;border-bottom:0;"><span class="muted">Address</span><span>{{ $employee->address ?? '—' }}</span></div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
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
                        <td class="mono" style="padding:4px 6px;font-size:10.5px;">{{ $employee->employee_code }}</td>
                        <td style="padding:4px 6px;font-size:10.5px;"><strong>{{ $employee->full_name }}</strong></td>
                        <td style="padding:4px 6px;font-size:10.5px;">{{ $employee->branch?->name ?? '—' }}</td>
                        <td style="padding:4px 6px;font-size:10.5px;">{{ $employee->department?->name ?? '—' }}</td>
                        <td style="padding:4px 6px;font-size:10.5px;">{{ $employee->designation?->name ?? '—' }}</td>
                        <td style="padding:4px 6px;font-size:10.5px;">{{ $employee->employment_type }}</td>
                        <td class="mono" style="padding:4px 6px;font-size:10.5px;">{{ $employee->joining_date?->format('Y-m-d') ?? '—' }}</td>
                        <td style="padding:4px 6px;font-size:10.5px;">{{ ucfirst($employee->status) }}{{ $employee->archived_at ? ' (Archived)' : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="muted" style="text-align:center;padding:16px;">No employees match the selected filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif
@endsection
