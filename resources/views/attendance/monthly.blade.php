@extends('layouts.app')

@section('title', 'Monthly attendance report')
@section('heading', 'Monthly attendance report')

@section('content')
    <div class="mb-6"><a href="{{ route('attendance.index') }}" class="text-sm font-medium text-hazri-800 underline">← Daily attendance</a></div>
    <form method="GET" action="{{ route('attendance.reports.monthly') }}" class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-5">
        <label class="text-sm font-medium">Month<input type="month" name="month" value="{{ $month }}" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
        <label class="text-sm font-medium">Branch<select name="branch_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">All assigned branches</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
        <label class="text-sm font-medium">Department<select name="department_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">All departments</option>@foreach ($departments as $department)<option value="{{ $department->id }}" @selected(($filters['department_id'] ?? '') == $department->id)>{{ $department->branch->name }} · {{ $department->name }}</option>@endforeach</select></label>
        <label class="text-sm font-medium">Employee ID<input name="employee_id" type="number" min="1" value="{{ $filters['employee_id'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
        <div class="flex items-end"><button class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Run report</button></div>
    </form>

    <div class="mb-5 flex flex-wrap gap-2">
        @can('attendance.export')<a href="{{ route('attendance.reports.monthly.export', request()->query()) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Export CSV</a>@endcan
        @can('attendance.print')<a href="{{ route('attendance.reports.monthly.print', request()->query()) }}" target="_blank" rel="noopener" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Print report</a>@endcan
    </div>

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5">
        <h2 class="font-semibold">Recorded status counts</h2>
        <p class="mt-1 text-sm text-slate-600">Counts of entered records, grouped by the configured category.</p>
        @if ($summary->isEmpty())
            <p class="mt-3 text-sm text-slate-600">No attendance records for this period and scope.</p>
        @else
            <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($summary as $item)<div class="rounded-lg bg-slate-50 p-3"><dt class="text-sm text-slate-600">{{ $item->label }} <span class="text-xs">({{ $item->code }})</span></dt><dd class="mt-1 text-xl font-semibold">{{ $item->record_count }}</dd></div>@endforeach
            </dl>
        @endif
    </section>

    @php($days = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'))
    <section class="mb-6 overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="p-5">
            <h2 class="font-semibold">Off days and late arrivals</h2>
            <p class="mt-1 text-sm text-slate-600">Worked out with each branch's payroll rules, the same way payroll Calculate does. Off days are absent/off/leave statuses, approved leave, weekly-off entries and, where the branch counts them, days with no entry. Paid holidays are not off days. Late means check-in after shift start plus grace minutes. The shift filter does not apply here.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Employee</th><th class="px-5 py-3">Branch</th><th class="px-5 py-3 text-right">Worked</th><th class="px-5 py-3 text-right">Off days</th><th class="px-5 py-3 text-right">Beyond allowance</th><th class="px-5 py-3 text-right">Late</th><th class="px-5 py-3 text-right">Late days deducted</th><th class="px-5 py-3">Notes</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $employee)
                        @php($o = $outcomes[$employee->id])
                        <tr>
                            <td class="px-5 py-3">{{ $employee->employee_code }} · {{ $employee->full_name }}</td>
                            <td class="px-5 py-3">{{ $employee->branch->name }}</td>
                            <td class="px-5 py-3 text-right">{{ $o['worked_days'] }}</td>
                            <td class="px-5 py-3 text-right" title="Absent/off {{ $o['marked_off_days'] }}, leave {{ $o['leave_days'] }}, weekly off {{ $o['weekly_off_days'] }}, no entry {{ $o['unmarked_off_days'] }}">{{ $o['off_days'] }} <span class="text-xs text-slate-500">of {{ $days($o['allowed_off_days']) }} allowed</span></td>
                            <td class="px-5 py-3 text-right {{ $o['extra_off_days'] > 0 ? 'font-semibold text-red-700' : '' }}">{{ $days($o['extra_off_days']) }}</td>
                            <td class="px-5 py-3 text-right">{{ $o['late_count'] }}@if ($o['late_minutes'] > 0) <span class="text-xs text-slate-500">({{ $o['late_minutes'] }} min)</span>@endif</td>
                            <td class="px-5 py-3 text-right {{ $o['late_deducted_days'] > 0 ? 'font-semibold text-red-700' : '' }}">{{ $o['late_deduction_enabled'] ? $o['late_deducted_days'] : 'Off' }}</td>
                            <td class="px-5 py-3 text-xs text-slate-600">
                                @if ($o['pre_joining_days'] > 0)<div>{{ $o['pre_joining_days'] }} day(s) before joining</div>@endif
                                @if ($o['holiday_days'] > 0)<div>{{ $o['holiday_days'] }} paid holiday(s)</div>@endif
                                @if ($o['unmarked_days'] > 0)<div>{{ $o['unmarked_days'] }} day(s) with no entry (not counted)</div>@endif
                                @if ($o['future_days'] > 0)<div>{{ $o['future_days'] }} day(s) still to come (not counted)</div>@endif
                                @if ($o['unreviewed_records'] > 0)<div class="text-amber-700">{{ $o['unreviewed_records'] }} record(s) not yet reviewed</div>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-5 text-slate-600">No employees in this scope for the month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4">{{ $employees->links() }}</div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Date</th><th class="px-5 py-3">Employee</th><th class="px-5 py-3">Branch / department</th><th class="px-5 py-3">Shift</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Workflow</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($records as $record)
                        <tr><td class="px-5 py-3">{{ $record->work_date->format('Y-m-d') }}</td><td class="px-5 py-3">{{ $record->employee->employee_code }} · {{ $record->employee->full_name }}</td><td class="px-5 py-3">{{ $record->employee->branch->name }} / {{ $record->employee->department?->name ?? '—' }}</td><td class="px-5 py-3">{{ $record->shift->name }}</td><td class="px-5 py-3">{{ $record->statusOption->label }}</td><td class="px-5 py-3">{{ ucfirst($record->workflow_state) }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="px-5 py-5 text-slate-600">No attendance records match this report.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4">{{ $records->links() }}</div>
    </section>
@endsection
