@extends('layouts.app')

@section('title', 'Attendance')
@section('heading', 'Attendance')

@section('content')
    @php
        $me = auth()->user();
        $canSubmit = $me->can('attendance.submit');
        $canReview = $me->can('attendance.review');
        $canUpdate = $me->can('attendance.update');
        $parsedDate = \Carbon\CarbonImmutable::parse($date);
        $prevDate = $parsedDate->subDay()->format('Y-m-d');
        $nextDate = $parsedDate->addDay()->format('Y-m-d');
        $todayDate = today()->format('Y-m-d');
        $activeFilters = collect($filters)->except(['date', 'sort'])->filter(fn ($v) => $v !== null && $v !== '');
        $uniqueStatusCodes = $statusOptions->unique(fn ($o) => strtolower($o->code))->values();
        $bulkAdjustFailed = $errors->getBag('bulkAdjust')->any();
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('attendance.partials.tabs', ['current' => 'index'])
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('attendance.index', [...request()->except('page', 'unmarked'), 'date' => $prevDate]) }}" class="btn btn-quiet px-2.5 py-1.5 text-xs">← {{ $parsedDate->subDay()->format('j M') }}</a>
                <a href="{{ route('attendance.index', [...request()->except('page', 'unmarked'), 'date' => $todayDate]) }}" class="btn {{ $date === $todayDate ? 'btn-primary' : 'btn-quiet' }} px-3 py-1.5 text-xs">Today</a>
                <a href="{{ route('attendance.index', [...request()->except('page', 'unmarked'), 'date' => $nextDate]) }}" class="btn btn-quiet px-2.5 py-1.5 text-xs">{{ $parsedDate->addDay()->format('j M') }} →</a>
                @can('attendance.print')
                    <a href="{{ route('attendance.print', request()->except('page', 'unmarked')) }}" target="_blank" rel="noopener"
                        data-print-selected data-print-selector="input[data-att-check]:checked" data-print-param="record_ids[]" data-print-allow-all
                        data-print-url="{{ route('attendance.print', request()->except('page', 'unmarked')) }}"
                        class="btn btn-quiet px-3 py-1.5 text-xs">Print A4</a>
                @endcan
            </div>
        </div>

        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        {{-- Day summary stats --}}
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ([
                ['label' => 'Marked', 'value' => $markedTotal, 'href' => null],
                ['label' => 'Not marked', 'value' => $unmarkedTotal, 'href' => '#not-marked'],
                ['label' => 'Entered', 'value' => $enteredCount, 'href' => route('attendance.index', [...request()->except('page', 'unmarked'), 'date' => $date, 'workflow_state' => 'entered'])],
                ['label' => 'Submitted', 'value' => $submittedCount, 'href' => route('attendance.index', [...request()->except('page', 'unmarked'), 'date' => $date, 'workflow_state' => 'submitted'])],
                ['label' => 'Reviewed', 'value' => $reviewedCount, 'href' => route('attendance.index', [...request()->except('page', 'unmarked'), 'date' => $date, 'workflow_state' => 'reviewed'])],
            ] as $stat)
                <div class="relative rounded-xl border border-rule bg-white px-4 py-3 {{ $stat['href'] ? 'hover:border-slate-300' : '' }}">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        @if ($stat['href'])
                            <a href="{{ $stat['href'] }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $stat['label'] }}</a>
                        @else
                            {{ $stat['label'] }}
                        @endif
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($stat['value']) }}</dd>
                </div>
            @endforeach
        </dl>

        {{-- Live status tile strip for the day --}}
        @if ($statusBreakdown->isNotEmpty())
            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-rule bg-white px-4 py-2.5 text-xs">
                <span class="font-semibold uppercase tracking-wide text-ink-soft">{{ $parsedDate->format('D, j M Y') }}:</span>
                @foreach ($statusBreakdown as $item)
                    @php $code = strtolower($item->code); @endphp
                    <a href="{{ route('attendance.index', [...request()->except('page', 'unmarked'), 'date' => $date, 'status_code' => $code]) }}"
                        class="inline-flex items-center gap-1.5 rounded-md px-1.5 py-0.5 hover:bg-slate-50">
                        <span class="tile size-3 {{ str_contains($code, 'leave') ? 'tile-leave' : (str_contains($code, 'absent') || str_contains($code, 'off') ? 'tile-absent' : (str_contains($code, 'late') ? 'tile-late' : ($code === 'present' ? 'tile-present' : 'tile-other'))) }}" aria-hidden="true"></span>
                        <span class="font-medium text-ink">{{ $item->label }}</span>
                        <span class="font-semibold tabular text-ink-soft">{{ $item->total }}</span>
                    </a>
                @endforeach
            </div>
        @endif

        {{-- Filter bar --}}
        <form method="GET" action="{{ route('attendance.index') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <div>
                <label for="att-date" class="sr-only">Work date</label>
                <input id="att-date" type="date" name="date" value="{{ $date }}" required class="rounded-lg border-slate-300 text-sm">
            </div>
            <div class="min-w-48 flex-1">
                <label for="att-search" class="sr-only">Search employee</label>
                <input id="att-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" data-search-enter placeholder="Search employee name or ID (press Enter)" maxlength="100" class="w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label for="att-branch" class="sr-only">Branch</label>
                <select id="att-branch" name="branch_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="att-dept" class="sr-only">Department</label>
                <select id="att-dept" name="department_id" class="max-w-48 rounded-lg border-slate-300 text-sm">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)<option value="{{ $department->id }}" @selected(($filters['department_id'] ?? '') == $department->id)>{{ $department->branch->name }} · {{ $department->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="att-shift" class="sr-only">Shift</label>
                <select id="att-shift" name="shift_id" class="max-w-48 rounded-lg border-slate-300 text-sm">
                    <option value="">All shifts</option>
                    @foreach ($shifts as $shift)<option value="{{ $shift->id }}" @selected(($filters['shift_id'] ?? '') == $shift->id)>{{ $shift->branch->name }} · {{ $shift->code }} · {{ $shift->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="att-status" class="sr-only">Status</label>
                <select id="att-status" name="status_code" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    @foreach ($uniqueStatusCodes as $opt)<option value="{{ strtolower($opt->code) }}" @selected(strtolower((string) ($filters['status_code'] ?? '')) === strtolower($opt->code))>{{ $opt->label }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="att-workflow" class="sr-only">Workflow state</label>
                <select id="att-workflow" name="workflow_state" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All states</option>
                    @foreach (\App\Http\Controllers\AttendanceController::WORKFLOW_STATES as $state)<option value="{{ $state }}" @selected(($filters['workflow_state'] ?? '') === $state)>{{ ucfirst($state) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="att-sort" class="sr-only">Sort</label>
                <select id="att-sort" name="sort" class="rounded-lg border-slate-300 text-sm">
                    <option value="shift" @selected($sort === 'shift')>By shift</option>
                    <option value="check_in_asc" @selected($sort === 'check_in_asc')>Check-in: Earliest first</option>
                    <option value="check_in_desc" @selected($sort === 'check_in_desc')>Check-in: Latest first</option>
                    <option value="check_out_asc" @selected($sort === 'check_out_asc')>Check-out: Earliest first</option>
                    <option value="check_out_desc" @selected($sort === 'check_out_desc')>Check-out: Latest first</option>
                    <option value="recent" @selected($sort === 'recent')>Recently updated</option>
                    <option value="name" @selected($sort === 'name')>Employee A–Z</option>
                    <option value="code" @selected($sort === 'code')>Employee code</option>
                    <option value="status" @selected($sort === 'status')>Status</option>
                    <option value="workflow" @selected($sort === 'workflow')>Workflow state</option>
                </select>
            </div>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                <span class="text-ink-soft">{{ $records->total() }} {{ $records->total() === 1 ? 'record' : 'records' }} match</span>
                @foreach ($activeFilters as $key => $value)
                    @php
                        $chip = match ($key) {
                            'branch_id' => $branches->firstWhere('id', (int) $value)?->name ?? 'Branch',
                            'department_id' => $departments->firstWhere('id', (int) $value)?->name ?? 'Department',
                            'shift_id' => $shifts->firstWhere('id', (int) $value)?->name ?? 'Shift',
                            'workflow_state' => ucfirst((string) $value),
                            'status_code' => ucfirst((string) $value),
                            'search' => '“'.$value.'”',
                            default => $key.': '.$value,
                        };
                    @endphp
                    <a href="{{ route('attendance.index', array_filter([...request()->except('page', 'unmarked'), $key => null])) }}"
                        class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                @endforeach
                <a href="{{ route('attendance.index', ['date' => $date]) }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
            </div>
        @endif

        {{-- Recorded attendance --}}
        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4">
                <div>
                    <h2 class="font-semibold">Attendance records · {{ $parsedDate->format('M j, Y') }}</h2>
                    <p class="text-xs text-ink-soft">Select rows for bulk actions, or click Adjust on any entered/returned row to make manual changes.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($enteredCount > 0 && $canSubmit)
                        <form method="POST" action="{{ route('attendance.bulk', 'submit') }}" data-confirm="Submit all {{ $enteredCount }} entered record(s) shown for review?">@csrf<input type="hidden" name="date" value="{{ $date }}">@foreach (['branch_id', 'department_id', 'employee_id', 'shift_id'] as $key)@if (! empty($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif @endforeach<button class="btn btn-quiet text-xs">Submit all {{ $enteredCount }} entered</button></form>
                    @endif
                    @if ($submittedCount > 0 && $canReview)
                        <form method="POST" action="{{ route('attendance.bulk', 'review') }}" data-confirm="Mark all {{ $submittedCount }} submitted record(s) shown as reviewed? Check them first; reviewed records need a reopen to change.">@csrf<input type="hidden" name="date" value="{{ $date }}">@foreach (['branch_id', 'department_id', 'employee_id', 'shift_id'] as $key)@if (! empty($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif @endforeach<button class="btn btn-primary text-xs">Mark all {{ $submittedCount }} submitted as reviewed</button></form>
                    @endif
                </div>
            </div>

            {{-- Sticky selection bar --}}
            <div data-att-bulk-bar hidden class="flex flex-wrap items-center justify-between gap-3 border-b border-rule bg-hazri-50 px-5 py-2.5 text-sm">
                <span class="font-semibold text-hazri-900"><span data-att-bulk-count>0</span> selected</span>
                <div class="flex flex-wrap items-center gap-2">
                    @can('attendance.print')
                        <button type="button" data-print-selected data-print-selector="input[data-att-check]:checked" data-print-param="record_ids[]"
                            data-print-url="{{ route('attendance.print', request()->except('page', 'unmarked')) }}" class="btn btn-quiet px-3 py-1.5 text-xs">Print selected</button>
                    @endcan
                    @if ($canUpdate)
                        <button type="button" data-dialog-open="bulk-adjust-drawer" class="btn btn-quiet px-3 py-1.5 text-xs">Manual adjust selected</button>
                    @endif
                    @if ($canSubmit)
                        <form method="POST" action="{{ route('attendance.bulk', 'submit') }}" data-att-bulk-form data-confirm="Submit selected entered records for review?">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date }}">
                            @foreach (['branch_id', 'department_id', 'employee_id', 'shift_id'] as $key)@if (! empty($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif @endforeach
                            <div data-att-bulk-inputs></div>
                            <button class="btn btn-quiet px-3 py-1.5 text-xs">Submit selected</button>
                        </form>
                    @endif
                    @if ($canReview)
                        <form method="POST" action="{{ route('attendance.bulk', 'review') }}" data-att-bulk-form data-confirm="Mark selected submitted records as reviewed?">
                            @csrf
                            <input type="hidden" name="date" value="{{ $date }}">
                            @foreach (['branch_id', 'department_id', 'employee_id', 'shift_id'] as $key)@if (! empty($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif @endforeach
                            <div data-att-bulk-inputs></div>
                            <button class="btn btn-primary px-3 py-1.5 text-xs">Review selected</button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th class="w-10 px-4 py-2.5"><input type="checkbox" data-att-select-all aria-label="Select all records on page"></th>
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
                            @php
                                $statusCode = strtolower((string) $record->statusOption->code);
                                $statusLabelLower = strtolower((string) $record->statusOption->label);
                                $editable = $canUpdate && in_array($record->workflow_state, ['entered', 'returned'], true);
                            @endphp
                            <tr class="hover:bg-hazri-50/40 max-md:grid max-md:grid-cols-[auto_1fr_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 max-md:p-0 max-md:pt-1">
                                    <input type="checkbox" value="{{ $record->id }}" data-att-check aria-label="Select {{ $record->employee->full_name }}">
                                </td>
                                <td class="px-4 py-3 max-md:p-0">
                                    <span class="font-semibold text-ink">{{ $record->employee->full_name }}</span>
                                    <span class="block text-xs text-ink-soft">{{ $record->employee->employee_code }}{{ $record->employee->department ? ' · '.$record->employee->department->name : '' }}</span>
                                </td>
                                <td class="px-4 py-3 max-md:col-span-2 max-md:col-start-2 max-md:p-0 max-md:text-xs max-md:text-ink-soft">
                                    <span class="font-medium text-ink max-md:font-normal">{{ $record->shift->name }}</span>
                                    <span class="block text-xs text-ink-soft max-md:inline"> · {{ $record->employee->branch->name }}</span>
                                </td>
                                <td class="px-4 py-3 max-md:col-start-2 max-md:p-0">
                                    <span class="inline-flex items-center gap-2">
                                        <span class="tile size-3.5 {{ str_contains($statusCode, 'leave') || str_contains($statusLabelLower, 'leave') ? 'tile-leave' : (str_contains($statusCode, 'absent') || str_contains($statusCode, 'off') || str_contains($statusLabelLower, 'absent') ? 'tile-absent' : (str_contains($statusCode, 'late') || str_contains($statusLabelLower, 'late') ? 'tile-late' : ($statusCode === 'present' || $statusLabelLower === 'present' ? 'tile-present' : 'tile-other'))) }}" aria-hidden="true"></span>
                                        <span>{{ $record->statusOption->label }}</span>
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 tabular max-md:col-start-3 max-md:p-0 max-md:text-right max-md:text-xs">
                                    {{ $record->check_in ? substr($record->check_in, 0, 5) : '—' }} / {{ $record->check_out ? substr($record->check_out, 0, 5) : '—' }}
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 tabular text-ink-soft max-md:col-start-3 max-md:p-0 max-md:text-right max-md:text-xs">
                                    {{ $record->workedDurationLabel() ?? '—' }}
                                </td>
                                <td class="px-4 py-3 max-md:col-start-3 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                    <x-stamp :status="$record->workflow_state" />
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right max-md:col-span-2 max-md:col-start-2 max-md:p-0 max-md:pt-1 max-md:text-left">
                                    <div class="inline-flex items-center gap-1.5">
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
                                        <a class="btn btn-quiet px-2.5 py-1 text-xs" href="{{ route('attendance.show', $record) }}">Open</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-5 py-8 text-center text-ink-soft">No manual attendance records for these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($records->hasPages())
                <div class="border-t border-rule px-5 py-3">{{ $records->links() }}</div>
            @endif
        </section>

        {{-- Not marked yet --}}
        <section id="not-marked" class="overflow-hidden rounded-xl border border-rule bg-white">
            @php
                $unmarkedOnPage = $unmarkedAssignments->getCollection()->filter(
                    fn ($assignment) => ! $assignment->employee->attendanceRecords->contains(fn ($item) => $item->shift_id == $assignment->shift_id)
                );
            @endphp
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-rule px-5 py-4">
                <div>
                    <h2 class="font-semibold">Scheduled roster · {{ $unmarkedTotal }} not marked</h2>
                    <p class="mt-0.5 max-w-2xl text-xs text-ink-soft">Employees scheduled on this date. Payroll counts a day left unmarked as an off day, so mark everyone who came in.</p>
                </div>
                @if ($canCreate && $unmarkedOnPage->isNotEmpty())
                    <form method="POST" action="{{ route('attendance.present.store') }}" data-confirm="Mark {{ $unmarkedOnPage->count() }} employee(s) present for {{ $parsedDate->format('j M Y') }}?">
                        @csrf
                        <input type="hidden" name="work_date" value="{{ $date }}">
                        @foreach ($unmarkedOnPage as $assignment)
                            <input type="hidden" name="entries[]" value="{{ $assignment->employee_id }}:{{ $assignment->shift_id }}">
                        @endforeach
                        <button class="btn btn-primary">Mark all {{ $unmarkedOnPage->count() }} present</button>
                    </form>
                @endif
            </div>
            <div class="divide-y divide-rule">
                @forelse ($unmarkedAssignments as $assignment)
                    @php
                        $existingRecord = $assignment->employee->attendanceRecords->first(fn ($item) => $item->shift_id == $assignment->shift_id);
                        $branchStatuses = $statusOptions->where('branch_id', $assignment->employee->branch_id);
                    @endphp
                    <div class="p-4 sm:px-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-semibold text-ink">{{ $assignment->employee->employee_code }} · {{ $assignment->employee->full_name }}</p>
                                <p class="text-xs text-ink-soft">{{ $assignment->shift->code }} · {{ $assignment->shift->name }}</p>
                            </div>
                            @if ($existingRecord)
                                <a href="{{ route('attendance.show', $existingRecord) }}" class="text-xs font-semibold text-hazri-800 underline">Attendance already recorded</a>
                            @else
                                <x-stamp status="pending">Not marked</x-stamp>
                            @endif
                        </div>
                        @if (! $existingRecord && $canCreate)
                            @if ($branchStatuses->isNotEmpty())
                                <form method="POST" action="{{ route('attendance.store') }}" class="mt-3 grid gap-2.5 sm:grid-cols-2 lg:grid-cols-5">
                                    @csrf
                                    <input type="hidden" name="employee_id" value="{{ $assignment->employee_id }}">
                                    <input type="hidden" name="shift_id" value="{{ $assignment->shift_id }}">
                                    <input type="hidden" name="work_date" value="{{ $date }}">
                                    <label class="text-xs font-medium text-ink-soft">Status
                                        <select name="status_option_id" required class="mt-1 block w-full text-sm">@foreach ($branchStatuses as $option)<option value="{{ $option->id }}" @selected(strtolower($option->code) === 'present')>{{ $option->label }}</option>@endforeach</select>
                                    </label>
                                    <label class="text-xs font-medium text-ink-soft">Check-in<input name="check_in" type="time" class="mt-1 block w-full text-sm"></label>
                                    <label class="text-xs font-medium text-ink-soft">Check-out<input name="check_out" type="time" class="mt-1 block w-full text-sm"></label>
                                    <label class="text-xs font-medium text-ink-soft">Note<input name="note" maxlength="5000" placeholder="Optional" class="mt-1 block w-full text-sm"></label>
                                    <div class="flex items-end"><button class="btn btn-quiet w-full justify-center text-xs">Record attendance</button></div>
                                </form>
                            @else
                                <p class="mt-2 text-xs text-amber-800">
                                    No attendance categories are configured for this branch.
                                    @can('attendance.policy.manage')
                                        <a href="{{ route('shifts.policy') }}" class="font-semibold underline underline-offset-2 hover:text-amber-950">Configure status categories →</a>
                                    @else
                                        Ask an authorized administrator to configure them under Shifts → Attendance policy.
                                    @endcan
                                </p>
                            @endif
                        @endif
                    </div>
                @empty
                    <div class="px-5 py-8 text-center">
                        <p class="font-semibold text-ink">Nobody is scheduled on {{ $parsedDate->format('l, j M Y') }}.</p>
                        @if ($activeEmployeesCount === 0)
                            <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">There are no active employees in your visible branches yet.</p>
                            @can('employees.create')
                                <a href="{{ route('employees.index') }}" class="btn btn-primary mt-4">Open employees</a>
                            @endcan
                        @elseif ($shiftsCount === 0 || $unassignedActiveCount > 0 || $statusOptionsCount === 0)
                            <p class="mx-auto mt-1 max-w-lg text-sm text-ink-soft">
                                Attendance lists active employees who have a shift assigned for this day of the week.
                                @if ($shiftsCount === 0) No active shifts have been created yet. @endif
                                @if ($unassignedActiveCount > 0) {{ $unassignedActiveCount }} active {{ str('employee')->plural($unassignedActiveCount) }} {{ $unassignedActiveCount === 1 ? 'has' : 'have' }} no shift assigned for this date. @endif
                                @if ($statusOptionsCount === 0) No attendance status categories (such as Present, Late, Absent) are configured yet. @endif
                            </p>
                            <div class="mt-4 flex flex-wrap justify-center gap-2">
                                @can('shifts.view')
                                    @if ($shiftsCount === 0)
                                        <a href="{{ route('shifts.index') }}" class="btn btn-primary">Create a shift</a>
                                    @else
                                        <a href="{{ route('shifts.assignments') }}" class="btn btn-primary">Assign employees to a shift</a>
                                    @endif
                                @endcan
                                @can('attendance.policy.manage')
                                    @if ($statusOptionsCount === 0)
                                        <a href="{{ route('shifts.policy') }}" class="btn btn-quiet">Configure status categories</a>
                                    @endif
                                @endcan
                            </div>
                        @else
                            <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">All {{ $activeEmployeesCount }} active employees' shifts have {{ $parsedDate->format('l') }} marked as a non-working day, or their attendance is already recorded above.</p>
                        @endif
                    </div>
                @endforelse
            </div>
            @if ($unmarkedAssignments->hasPages())
                <div class="border-t border-rule px-5 py-3">{{ $unmarkedAssignments->links() }}</div>
            @endif
        </section>
    </div>

    @include('attendance.partials.adjust-drawer')

    {{-- Bulk manual adjustment drawer --}}
    @if ($canUpdate)
        <dialog id="bulk-adjust-drawer" data-dialog @if ($bulkAdjustFailed) data-open-on-load @endif aria-labelledby="bulk-adj-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('attendance.bulk-adjust') }}" class="flex h-full flex-col" data-att-bulk-form>
                @csrf
                <input type="hidden" name="redirect_to" value="{{ url()->full() }}">
                <div data-att-bulk-inputs></div>
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="bulk-adj-title" class="text-base font-semibold">Bulk manual adjustment</h2>
                        <p class="text-xs text-ink-soft">Applies to selected entered or returned records.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-5">
                    <div>
                        <label for="bulk-adj-status" class="text-sm font-medium">Change status <span class="font-normal text-ink-soft">(optional)</span></label>
                        <select id="bulk-adj-status" name="status_code" class="mt-1 w-full text-sm">
                            <option value="">Keep current status</option>
                            @foreach ($uniqueStatusCodes as $opt)<option value="{{ strtolower($opt->code) }}">{{ $opt->label }}</option>@endforeach
                        </select>
                        <x-field-error name="status_code" bag="bulkAdjust" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="bulk-adj-in" class="text-sm font-medium">Check-in</label>
                            <input id="bulk-adj-in" type="time" name="check_in" class="mt-1 w-full text-sm">
                        </div>
                        <div>
                            <label for="bulk-adj-out" class="text-sm font-medium">Check-out</label>
                            <input id="bulk-adj-out" type="time" name="check_out" class="mt-1 w-full text-sm">
                        </div>
                    </div>
                    <div>
                        <label for="bulk-adj-note" class="text-sm font-medium">Note <span class="font-normal text-ink-soft">(optional)</span></label>
                        <textarea id="bulk-adj-note" name="note" rows="2" maxlength="5000" class="mt-1 w-full text-sm"></textarea>
                    </div>
                    <div>
                        <label for="bulk-adj-reason" class="text-sm font-medium">Adjustment reason</label>
                        <textarea id="bulk-adj-reason" name="correction_reason" rows="2" maxlength="2000" required class="mt-1 w-full text-sm" placeholder="Required for audit history"></textarea>
                        <x-field-error name="correction_reason" bag="bulkAdjust" />
                    </div>
                </div>
                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Apply adjustment</button>
                </footer>
            </form>
        </dialog>
    @endif
@endsection
