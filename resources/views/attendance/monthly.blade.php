@extends('layouts.app')

@section('title', 'Attendance analytics & reports')
@section('heading', 'Attendance')

@section('content')
    @php
        $me = auth()->user();
        $canUpdate = $me->can('attendance.update');
        $days = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        $currentMonth = now()->format('Y-m');
        $lastMonth = now()->subMonth()->format('Y-m');
        $twoMonthsAgo = now()->subMonths(2)->format('Y-m');
        $totalSummary = max(1, (int) $summary->sum('record_count'));
        $cardQuery = http_build_query(array_filter([
            'month' => $usingCustomRange ? null : $month,
            'date_from' => $usingCustomRange ? $start->toDateString() : null,
            'date_to' => $usingCustomRange ? $end->toDateString() : null,
        ]));
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('attendance.partials.tabs', ['current' => 'reports.monthly'])
            <div class="flex flex-wrap gap-2">
                @can('attendance.export')
                    <a href="{{ route('attendance.reports.monthly.export', request()->query()) }}" class="btn btn-quiet">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                        Export CSV
                    </a>
                @endcan
                @can('attendance.print')
                    <a href="{{ route('attendance.reports.monthly.print', request()->query()) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print report</a>
                @endcan
            </div>
        </div>

        {{-- Period shortcuts + date/scope filter bar --}}
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="font-semibold text-ink-soft">Quick period:</span>
            @foreach ([
                ['label' => 'This month ('.now()->format('M').')', 'month' => $currentMonth],
                ['label' => 'Last month ('.now()->subMonth()->format('M').')', 'month' => $lastMonth],
                ['label' => now()->subMonths(2)->format('M Y'), 'month' => $twoMonthsAgo],
            ] as $preset)
                <a href="{{ route('attendance.reports.monthly', array_filter([...request()->except('date_from', 'date_to', 'page', 'employees_page'), 'month' => $preset['month']])) }}"
                    class="rounded-full border px-3 py-1 font-medium {{ ! $usingCustomRange && $month === $preset['month'] ? 'border-hazri-700 bg-hazri-50 text-hazri-900' : 'border-rule bg-white text-ink hover:border-slate-300' }}">
                    {{ $preset['label'] }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('attendance.reports.monthly') }}" data-auto-submit class="grid gap-3 rounded-xl border border-rule bg-white p-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <label for="rep-month" class="text-xs font-medium text-ink-soft">Month</label>
                <input id="rep-month" type="month" name="month" value="{{ $month }}" class="mt-1 block w-full text-sm">
            </div>
            <div>
                <label for="rep-from" class="text-xs font-medium text-ink-soft">From date <span class="font-normal">(optional)</span></label>
                <input id="rep-from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="mt-1 block w-full text-sm">
            </div>
            <div>
                <label for="rep-to" class="text-xs font-medium text-ink-soft">To date <span class="font-normal">(optional)</span></label>
                <input id="rep-to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="mt-1 block w-full text-sm">
            </div>
            <div>
                <label for="rep-search" class="text-xs font-medium text-ink-soft">Search employee</label>
                <input id="rep-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" data-search-enter placeholder="Name or ID (press Enter)" maxlength="100" class="mt-1 block w-full text-sm">
            </div>
            <div>
                <label for="rep-branch" class="text-xs font-medium text-ink-soft">Branch</label>
                <select id="rep-branch" name="branch_id" class="mt-1 block w-full text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="rep-dept" class="text-xs font-medium text-ink-soft">Department</label>
                <select id="rep-dept" name="department_id" class="mt-1 block w-full text-sm">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)<option value="{{ $department->id }}" @selected(($filters['department_id'] ?? '') == $department->id)>{{ $department->branch->name }} · {{ $department->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="rep-workflow" class="text-xs font-medium text-ink-soft">Workflow state</label>
                <select id="rep-workflow" name="workflow_state" class="mt-1 block w-full text-sm">
                    <option value="">All states</option>
                    @foreach (\App\Http\Controllers\AttendanceController::WORKFLOW_STATES as $state)<option value="{{ $state }}" @selected(($filters['workflow_state'] ?? '') === $state)>{{ ucfirst($state) }}</option>@endforeach
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button class="btn btn-primary flex-1 justify-center">Run report</button>
                <a href="{{ route('attendance.reports.monthly') }}" class="btn btn-quiet">Reset</a>
            </div>
        </form>

        {{-- Analytics KPIs --}}
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Attendance rate</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ $analytics['attendance_rate'] }}%</dd>
                <p class="mt-0.5 text-xs text-ink-soft">{{ number_format($analytics['present_count'] + $analytics['late_count']) }} attended of {{ number_format($analytics['total_records']) }} marked</p>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">On-time punctuality</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ $analytics['punctuality_rate'] }}%</dd>
                <p class="mt-0.5 text-xs text-ink-soft">{{ number_format($analytics['late_count']) }} late arrival(s)</p>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Leave &amp; absent</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($analytics['leave_count'] + $analytics['absent_count']) }}</dd>
                <p class="mt-0.5 text-xs text-ink-soft">{{ $analytics['leave_count'] }} leave · {{ $analytics['absent_count'] }} absent/off</p>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Review status</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($analytics['reviewed_count']) }}</dd>
                <p class="mt-0.5 text-xs {{ $analytics['pending_review_count'] > 0 ? 'text-amber-700 font-medium' : 'text-ink-soft' }}">
                    {{ $analytics['pending_review_count'] }} pending review
                </p>
            </div>
        </dl>

        {{-- Status breakdown + Branch analytics --}}
        <div class="grid gap-4 lg:grid-cols-2">
            <section class="rounded-xl border border-rule bg-white p-5">
                <h2 class="text-sm font-semibold">Status distribution · {{ $start->format('j M') }} – {{ $end->format('j M Y') }}</h2>
                @if ($summary->isEmpty())
                    <p class="mt-3 text-sm text-ink-soft">No attendance records for this period and scope.</p>
                @else
                    <div class="mt-3 flex h-3 overflow-hidden rounded-full bg-slate-100" aria-hidden="true">
                        @foreach ($summary as $item)
                            @php
                                $code = strtolower($item->code);
                                $bg = str_contains($code, 'leave') ? 'bg-tile-leave' : (str_contains($code, 'absent') || str_contains($code, 'off') ? 'bg-tile-absent' : (str_contains($code, 'late') ? 'bg-tile-late' : ($code === 'present' ? 'bg-tile-present' : 'bg-hazri-600')));
                                $pct = round(($item->record_count / $totalSummary) * 100, 1);
                            @endphp
                            <div class="{{ $bg }}" style="width: {{ $pct }}%" title="{{ $item->label }}: {{ $item->record_count }} ({{ $pct }}%)"></div>
                        @endforeach
                    </div>
                    <dl class="mt-4 grid grid-cols-2 gap-2.5">
                        @foreach ($summary as $item)
                            @php $code = strtolower($item->code); @endphp
                            <div class="flex items-center justify-between rounded-lg border border-rule px-3 py-2 text-xs">
                                <dt class="flex items-center gap-2 font-medium text-ink">
                                    <span class="tile size-3 {{ str_contains($code, 'leave') ? 'tile-leave' : (str_contains($code, 'absent') || str_contains($code, 'off') ? 'tile-absent' : (str_contains($code, 'late') ? 'tile-late' : ($code === 'present' ? 'tile-present' : 'tile-other'))) }}" aria-hidden="true"></span>
                                    {{ $item->label }}
                                </dt>
                                <dd class="font-bold tabular">{{ $item->record_count }} <span class="font-normal text-ink-soft">({{ round(($item->record_count / $totalSummary) * 100) }}%)</span></dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </section>

            <section class="rounded-xl border border-rule bg-white p-5">
                <h2 class="text-sm font-semibold">Branch breakdown</h2>
                @if ($branchBreakdown->isEmpty())
                    <p class="mt-3 text-sm text-ink-soft">No branch data in this period.</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="border-b border-rule font-semibold uppercase tracking-wide text-ink-soft">
                                <tr>
                                    <th class="py-2 pr-3">Branch</th>
                                    <th class="py-2 px-2 text-right">Present</th>
                                    <th class="py-2 px-2 text-right">Late</th>
                                    <th class="py-2 px-2 text-right">Leave</th>
                                    <th class="py-2 px-2 text-right">Absent</th>
                                    <th class="py-2 pl-2 text-right">Rate</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-rule">
                                @foreach ($branchBreakdown as $row)
                                    @php $rate = $row->total > 0 ? round((($row->present_count + $row->late_count) / $row->total) * 100, 1) : 0; @endphp
                                    <tr>
                                        <td class="py-2 pr-3 font-medium text-ink">{{ $row->branch_name }}</td>
                                        <td class="py-2 px-2 text-right tabular">{{ $row->present_count }}</td>
                                        <td class="py-2 px-2 text-right tabular">{{ $row->late_count }}</td>
                                        <td class="py-2 px-2 text-right tabular">{{ $row->leave_count }}</td>
                                        <td class="py-2 px-2 text-right tabular">{{ $row->absent_count }}</td>
                                        <td class="py-2 pl-2 text-right font-semibold tabular">{{ $rate }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        {{-- Employee period summary (click row to open Employee Attendance Card) --}}
        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <div class="border-b border-rule px-5 py-4">
                <h2 class="font-semibold">Off days and late arrivals</h2>
                <p class="mt-0.5 text-xs text-ink-soft">Click any employee row to view their ongoing month stats, past 6-month trend, and daily log in the same tab.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <tr>
                            <th class="px-4 py-2.5">Employee</th>
                            <th class="px-4 py-2.5">Branch</th>
                            <th class="px-4 py-2.5 text-right">Worked</th>
                            <th class="px-4 py-2.5 text-right">Off days</th>
                            <th class="px-4 py-2.5 text-right">Beyond allowance</th>
                            <th class="px-4 py-2.5 text-right">Late</th>
                            <th class="px-4 py-2.5 text-right">Late deducted</th>
                            <th class="px-4 py-2.5">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @forelse ($employees as $employee)
                            @php $o = $outcomes[$employee->id]; @endphp
                            <tr class="cursor-pointer hover:bg-hazri-50/60" data-emp-card-url="{{ route('attendance.employee-card', $employee).($cardQuery ? '?'.$cardQuery : '') }}">
                                <td class="px-4 py-3">
                                    <span class="font-semibold text-hazri-800">{{ $employee->employee_code }} · {{ $employee->full_name }}</span>
                                </td>
                                <td class="px-4 py-3 text-ink-soft">{{ $employee->branch->name }}</td>
                                <td class="px-4 py-3 text-right tabular">{{ $o['worked_days'] }}</td>
                                <td class="px-4 py-3 text-right tabular" title="Absent/off {{ $o['marked_off_days'] }}, leave {{ $o['leave_days'] }}, weekly off {{ $o['weekly_off_days'] }}, no entry {{ $o['unmarked_off_days'] }}">
                                    {{ $o['off_days'] }} <span class="text-xs text-ink-soft">of {{ $days($o['allowed_off_days']) }} allowed</span>
                                </td>
                                <td class="px-4 py-3 text-right tabular {{ $o['extra_off_days'] > 0 ? 'font-semibold text-red-700' : '' }}">{{ $days($o['extra_off_days']) }}</td>
                                <td class="px-4 py-3 text-right tabular">{{ $o['late_count'] }}@if ($o['late_minutes'] > 0) <span class="text-xs text-ink-soft">({{ $o['late_minutes'] }} min)</span>@endif</td>
                                <td class="px-4 py-3 text-right tabular {{ $o['late_deducted_days'] > 0 ? 'font-semibold text-red-700' : '' }}">{{ $o['late_deduction_enabled'] ? $o['late_deducted_days'] : 'Off' }}</td>
                                <td class="px-4 py-3 text-xs text-ink-soft">
                                    @if ($o['unreviewed_records'] > 0)<span class="font-medium text-amber-700">{{ $o['unreviewed_records'] }} unreviewed</span>@endif
                                    @if ($o['holiday_days'] > 0)<span class="block">{{ $o['holiday_days'] }} holiday(s)</span>@endif
                                    @if ($o['pre_joining_days'] > 0)<span class="block">{{ $o['pre_joining_days'] }} pre-joining</span>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-5 py-8 text-center text-ink-soft">No employees in this scope for the period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($employees->hasPages())
                <div class="border-t border-rule px-5 py-3">{{ $employees->links() }}</div>
            @endif
        </section>

        {{-- Detailed records with manual adjustment --}}
        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <div class="border-b border-rule px-5 py-4">
                <h2 class="font-semibold">Period attendance log ({{ number_format($records->total()) }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <tr>
                            <th class="px-4 py-2.5">Date</th>
                            <th class="px-4 py-2.5">Employee</th>
                            <th class="px-4 py-2.5">Branch / Shift</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5">Times</th>
                            <th class="px-4 py-2.5">Worked</th>
                            <th class="px-4 py-2.5">Workflow</th>
                            <th class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @forelse ($records as $record)
                            @php $editable = $canUpdate && in_array($record->workflow_state, ['entered', 'returned'], true); @endphp
                            <tr class="hover:bg-hazri-50/40">
                                <td class="whitespace-nowrap px-4 py-3 font-medium">{{ $record->work_date->format('j M Y') }}</td>
                                <td class="px-4 py-3">{{ $record->employee->employee_code }} · {{ $record->employee->full_name }}</td>
                                <td class="px-4 py-3 text-ink-soft">{{ $record->employee->branch->name }} · {{ $record->shift->name }}</td>
                                <td class="px-4 py-3">{{ $record->statusOption->label }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular text-ink-soft">{{ $record->check_in ? substr($record->check_in, 0, 5) : '—' }} / {{ $record->check_out ? substr($record->check_out, 0, 5) : '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular font-medium text-ink">{{ $record->workedDurationLabel() ?? '—' }}</td>
                                <td class="px-4 py-3"><x-stamp :status="$record->workflow_state" /></td>
                                <td class="whitespace-nowrap px-4 py-3 text-right">
                                    @if ($editable)
                                        <button type="button" class="btn btn-quiet px-2.5 py-1 text-xs"
                                            data-adjust-open
                                            data-action="{{ route('attendance.update', $record) }}"
                                            data-subtitle="{{ $record->employee->full_name }} · {{ $record->work_date->format('j M Y') }}"
                                            data-branch="{{ $record->employee->branch_id }}"
                                            data-status="{{ $record->status_option_id }}"
                                            data-in="{{ $record->check_in ? substr($record->check_in, 0, 5) : '' }}"
                                            data-out="{{ $record->check_out ? substr($record->check_out, 0, 5) : '' }}"
                                            data-note="{{ $record->note ?? '' }}">Adjust</button>
                                    @endif
                                    <a href="{{ route('attendance.show', $record) }}" class="btn btn-quiet px-2.5 py-1 text-xs">Open</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-5 py-8 text-center text-ink-soft">No attendance records match this report.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($records->hasPages())
                <div class="border-t border-rule px-5 py-3">{{ $records->links() }}</div>
            @endif
        </section>
    </div>

    {{-- In-tab Employee Attendance Card Drawer --}}
    <dialog id="employee-attendance-drawer" data-dialog aria-labelledby="emp-att-drawer-title"
        class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-2xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <div class="flex h-full flex-col">
            <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                <h2 id="emp-att-drawer-title" class="text-base font-semibold">Employee attendance card</h2>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                </button>
            </header>
            <div class="flex-1 overflow-y-auto px-5 py-5" data-emp-card-body>
                <p class="py-12 text-center text-sm text-ink-soft">Loading…</p>
            </div>
        </div>
    </dialog>

    @include('attendance.partials.adjust-drawer')
@endsection
