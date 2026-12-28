@extends('layouts.app')

@section('title', 'Shift assignments')
@section('heading', 'Shifts & schedules')

@section('content')
    @php
        $activeFilters = collect($filters)->except('sort')->filter(fn ($value) => $value !== null && $value !== '');
        $branchNames = $branches->pluck('name', 'id');
        $departmentNames = $departments->pluck('name', 'id');
        $shiftNames = $activeShifts->pluck('name', 'id');
        $failedDrawer = $errors->any() ? old('_drawer') : null;
        $today = today()->format('Y-m-d');
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('shifts.partials.tabs', ['current' => 'assignments'])
            <div class="flex flex-wrap gap-2">
                @if ($assignments->total() > 0)
                    <a href="{{ route('shifts.assignments.export', request()->except('page')) }}" class="btn btn-quiet">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                        Export CSV
                    </a>
                @endif
                @if ($canManageShifts && $activeShifts->isNotEmpty())
                    <button type="button" data-dialog-open="assign-single" class="btn btn-quiet">Assign by code</button>
                    <button type="button" data-dialog-open="bulk-assign" class="btn btn-primary">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        Bulk assign
                    </button>
                @endif
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                ['label' => 'Active today', 'value' => $counts['active'], 'href' => route('shifts.assignments', ['state' => 'active'])],
                ['label' => 'Upcoming', 'value' => $counts['upcoming'], 'href' => route('shifts.assignments', ['state' => 'upcoming'])],
                ['label' => 'Ended', 'value' => $counts['ended'], 'href' => route('shifts.assignments', ['state' => 'ended'])],
                ['label' => 'Unassigned today', 'value' => $counts['unassigned'], 'href' => null],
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

        <form method="GET" action="{{ route('shifts.assignments') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <div class="min-w-48 flex-1">
                <label for="filter-search" class="sr-only">Search assignments</label>
                <input id="filter-search" type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search employee name, code or shift" maxlength="100" class="w-full text-sm">
            </div>
            <div>
                <label for="filter-branch" class="sr-only">Branch</label>
                <select id="filter-branch" name="branch_id" class="text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            @if ($departments->isNotEmpty())
                <div>
                    <label for="filter-department" class="sr-only">Department</label>
                    <select id="filter-department" name="department_id" class="max-w-48 text-sm">
                        <option value="">All departments</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected($filters['department_id'] === $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="filter-shift" class="sr-only">Shift</label>
                <select id="filter-shift" name="shift_id" class="max-w-48 text-sm">
                    <option value="">All shifts</option>
                    @foreach ($activeShifts as $shift)
                        <option value="{{ $shift->id }}" @selected($filters['shift_id'] === $shift->id)>{{ $shift->name }} ({{ $shift->code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-state" class="sr-only">Status</label>
                <select id="filter-state" name="state" class="text-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected($filters['state'] === 'active')>Active today</option>
                    <option value="upcoming" @selected($filters['state'] === 'upcoming')>Upcoming</option>
                    <option value="ended" @selected($filters['state'] === 'ended')>Ended</option>
                    <option value="cancelled" @selected($filters['state'] === 'cancelled')>Cancelled</option>
                </select>
            </div>
            <div>
                <label for="filter-sort" class="sr-only">Sort</label>
                <select id="filter-sort" name="sort" class="text-sm">
                    <option value="newest" @selected($filters['sort'] === 'newest')>Newest effective date</option>
                    <option value="oldest" @selected($filters['sort'] === 'oldest')>Oldest effective date</option>
                    <option value="employee" @selected($filters['sort'] === 'employee')>Employee A–Z</option>
                    <option value="shift" @selected($filters['sort'] === 'shift')>Shift A–Z</option>
                </select>
            </div>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                <span class="text-ink-soft">{{ $assignments->total() }} {{ $assignments->total() === 1 ? 'assignment' : 'assignments' }} match</span>
                @foreach ($activeFilters as $key => $value)
                    @php
                        $chip = match ($key) {
                            'branch_id' => $branchNames[(int) $value] ?? 'Branch',
                            'department_id' => $departmentNames[(int) $value] ?? 'Department',
                            'shift_id' => $shiftNames[(int) $value] ?? 'Shift',
                            'state' => ucfirst($value),
                            'search' => '“'.$value.'”',
                            default => $value,
                        };
                    @endphp
                    <a href="{{ route('shifts.assignments', array_filter([...request()->except('page'), $key => null])) }}"
                        class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                        aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                @endforeach
                <a href="{{ route('shifts.assignments') }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
            </div>
        @endif

        @if ($assignments->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                @if ($activeFilters->isNotEmpty())
                    <p class="font-semibold">No assignments match these filters.</p>
                    <a href="{{ route('shifts.assignments') }}" class="mt-3 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
                @else
                    <p class="font-semibold">No shift assignments yet.</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Assign employees to shifts with effective dates to track history and weekly coverage.</p>
                    @if ($canManageShifts && $activeShifts->isNotEmpty())
                        <button type="button" data-dialog-open="bulk-assign" class="btn btn-primary mt-4">Bulk assign employees</button>
                    @endif
                @endif
            </div>
        @else
            <div class="overflow-visible rounded-xl border border-rule bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Employee</th>
                            <th scope="col" class="px-4 py-2.5">Shift</th>
                            <th scope="col" class="px-4 py-2.5">Effective dates</th>
                            <th scope="col" class="px-4 py-2.5">Status</th>
                            @if ($canManageShifts)
                                <th scope="col" class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($assignments as $assignment)
                            @php
                                $status = $assignment->statusLabel();
                                $canModify = $canManageShifts && $assignment->cancelled_at === null && $assignment->effective_until === null;
                            @endphp
                            <tr class="hover:bg-hazri-50/50 max-md:grid max-md:grid-cols-[1fr_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 max-md:p-0">
                                    <p class="font-medium text-ink">{{ $assignment->employee->full_name }}</p>
                                    <p class="text-xs text-ink-soft">
                                        <span class="tabular">{{ $assignment->employee->employee_code }}</span>
                                        @if ($assignment->employee->department) · {{ $assignment->employee->department->name }}@endif
                                    </p>
                                </td>
                                <td class="px-4 py-3 max-md:col-span-2 max-md:p-0">
                                    <p class="font-medium text-ink">{{ $assignment->shift->name }} <span class="text-xs font-normal text-ink-soft">({{ $assignment->shift->code }})</span></p>
                                    <p class="text-xs text-ink-soft">{{ $assignment->shift->branchLabel() }} · <span class="tabular">{{ $assignment->shift->timingLabel() }}</span></p>
                                </td>
                                <td class="px-4 py-3 tabular max-md:col-start-1 max-md:p-0">
                                    {{ $assignment->effective_from->format('Y-m-d') }} – {{ $assignment->effective_until?->format('Y-m-d') ?? ($assignment->cancelled_at ? 'Cancelled' : 'Ongoing') }}
                                </td>
                                <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                    <x-stamp :status="$status" />
                                </td>
                                @if ($canManageShifts)
                                    <td class="px-4 py-3 text-right max-md:col-start-2 max-md:p-0">
                                        @if ($canModify)
                                            <details data-menu class="relative inline-block text-left">
                                                <summary class="btn btn-quiet list-none px-2.5 py-1.5 text-xs">
                                                    Actions
                                                    <svg aria-hidden="true" class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6l4 4 4-4"/></svg>
                                                </summary>
                                                <div class="absolute right-0 z-20 mt-1 w-44 rounded-xl border border-rule bg-white py-1 text-sm shadow-lg">
                                                    <button type="button" data-dialog-open="reassign-assignment-{{ $assignment->id }}" class="block w-full px-3.5 py-2 text-left hover:bg-hazri-50">
                                                        Reassign shift
                                                    </button>
                                                    <button type="button" data-dialog-open="end-assignment-{{ $assignment->id }}" class="block w-full px-3.5 py-2 text-left text-red-700 hover:bg-red-50">
                                                        End assignment
                                                    </button>
                                                </div>
                                            </details>
                                        @else
                                            <span class="text-xs text-ink-soft">—</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $assignments->links() }}
        @endif
    </div>

    @if ($canManageShifts && $activeShifts->isNotEmpty())
        {{-- Assign single employee by code --}}
        <dialog id="assign-single" data-dialog @if ($failedDrawer === 'assign-single') data-open-on-load @endif aria-labelledby="assign-single-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('shifts.assignments.store') }}" class="flex h-full flex-col">
                @csrf
                <input type="hidden" name="_drawer" value="assign-single">
                <input type="hidden" name="return_to" value="assignments">
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="assign-single-title" class="text-base font-semibold">Assign by employee code</h2>
                        <p class="text-xs text-ink-soft">Overlapping assignments are prevented automatically.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    <div>
                        <label for="single-employee-code" class="block text-sm font-medium text-ink">Employee code</label>
                        <input id="single-employee-code" name="employee_code" maxlength="64" required value="{{ $failedDrawer === 'assign-single' ? old('employee_code') : '' }}" placeholder="e.g. NORTH-001" class="mt-1 block w-full uppercase">
                        @if ($failedDrawer === 'assign-single')<x-field-error name="employee_code" />@endif
                    </div>
                    <div>
                        <label for="single-shift-id" class="block text-sm font-medium text-ink">Shift</label>
                        <select id="single-shift-id" name="shift_id" required class="mt-1 block w-full">
                            @foreach ($activeShifts as $shift)
                                <option value="{{ $shift->id }}" @selected((int) old('shift_id') === $shift->id)>{{ $shift->name }} ({{ $shift->code }}) · {{ $shift->branchLabel() }}</option>
                            @endforeach
                        </select>
                        @if ($failedDrawer === 'assign-single')<x-field-error name="shift_id" />@endif
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="single-effective-from" class="block text-sm font-medium text-ink">Effective from</label>
                            <input id="single-effective-from" name="effective_from" type="date" required value="{{ $failedDrawer === 'assign-single' ? old('effective_from', $today) : $today }}" class="mt-1 block w-full">
                            @if ($failedDrawer === 'assign-single')<x-field-error name="effective_from" />@endif
                        </div>
                        <div>
                            <label for="single-effective-until" class="block text-sm font-medium text-ink">Until <span class="font-normal text-ink-soft">(optional)</span></label>
                            <input id="single-effective-until" name="effective_until" type="date" value="{{ $failedDrawer === 'assign-single' ? old('effective_until') : '' }}" class="mt-1 block w-full">
                            @if ($failedDrawer === 'assign-single')<x-field-error name="effective_until" />@endif
                        </div>
                    </div>
                </div>
                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Add assignment</button>
                </footer>
            </form>
        </dialog>

        {{-- End & Reassign drawers for ongoing assignments --}}
        @foreach ($assignments as $assignment)
            @if ($assignment->cancelled_at === null && $assignment->effective_until === null)
                <dialog id="end-assignment-{{ $assignment->id }}" data-dialog @if ($failedDrawer === 'end-assignment-'.$assignment->id) data-open-on-load @endif aria-labelledby="end-assignment-title-{{ $assignment->id }}"
                    class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
                    <form method="POST" action="{{ route('shifts.assignments.end', $assignment) }}" class="flex h-full flex-col">
                        @csrf @method('PATCH')
                        <input type="hidden" name="_drawer" value="end-assignment-{{ $assignment->id }}">
                        <input type="hidden" name="return_to" value="assignments">
                        <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                            <div>
                                <h2 id="end-assignment-title-{{ $assignment->id }}" class="text-base font-semibold">End shift assignment</h2>
                                <p class="text-xs text-ink-soft">{{ $assignment->employee->full_name }} · {{ $assignment->shift->name }}</p>
                            </div>
                            <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                                <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                            </button>
                        </header>
                        <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <p class="text-sm text-ink-soft">Started on <strong class="text-ink tabular">{{ $assignment->effective_from->format('Y-m-d') }}</strong>. Set the final day this assignment applies.</p>
                            <div>
                                <label for="end-date-{{ $assignment->id }}" class="block text-sm font-medium text-ink">Effective until</label>
                                <input id="end-date-{{ $assignment->id }}" type="date" name="effective_until" required
                                    min="{{ $assignment->effective_from->format('Y-m-d') }}"
                                    value="{{ $failedDrawer === 'end-assignment-'.$assignment->id ? old('effective_until', $today) : max($today, $assignment->effective_from->format('Y-m-d')) }}"
                                    class="mt-1 block w-full">
                                @if ($failedDrawer === 'end-assignment-'.$assignment->id)<x-field-error name="effective_until" />@endif
                            </div>
                        </div>
                        <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                            <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                            <button class="btn btn-danger">End assignment</button>
                        </footer>
                    </form>
                </dialog>

                <dialog id="reassign-assignment-{{ $assignment->id }}" data-dialog @if ($failedDrawer === 'reassign-assignment-'.$assignment->id) data-open-on-load @endif aria-labelledby="reassign-assignment-title-{{ $assignment->id }}"
                    class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
                    <form method="POST" action="{{ route('shifts.assignments.reassign', $assignment) }}" class="flex h-full flex-col">
                        @csrf @method('PATCH')
                        <input type="hidden" name="_drawer" value="reassign-assignment-{{ $assignment->id }}">
                        <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                            <div>
                                <h2 id="reassign-assignment-title-{{ $assignment->id }}" class="text-base font-semibold">Reassign {{ $assignment->employee->full_name }}</h2>
                                <p class="text-xs text-ink-soft">Currently on {{ $assignment->shift->name }} since {{ $assignment->effective_from->format('Y-m-d') }}</p>
                            </div>
                            <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                                <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                            </button>
                        </header>
                        <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                            <p class="rounded-lg border border-rule bg-slate-50 px-3 py-2 text-xs text-ink-soft">
                                The current assignment will automatically end the day before the new shift starts.
                            </p>
                            <div>
                                <label for="reassign-shift-{{ $assignment->id }}" class="block text-sm font-medium text-ink">New shift</label>
                                <select id="reassign-shift-{{ $assignment->id }}" name="shift_id" required class="mt-1 block w-full">
                                    @foreach ($activeShifts->where('branch_id', $assignment->employee->branch_id) as $shift)
                                        @if ($shift->id !== $assignment->shift_id && ($shift->department_id === null || $shift->department_id === $assignment->employee->department_id))
                                            <option value="{{ $shift->id }}" @selected($failedDrawer === 'reassign-assignment-'.$assignment->id && (int) old('shift_id') === $shift->id)>
                                                {{ $shift->name }} ({{ $shift->code }}) · {{ $shift->timingLabel() }}
                                            </option>
                                        @endif
                                    @endforeach
                                </select>
                                @if ($failedDrawer === 'reassign-assignment-'.$assignment->id)<x-field-error name="shift_id" />@endif
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="reassign-from-{{ $assignment->id }}" class="block text-sm font-medium text-ink">New start date</label>
                                    <input id="reassign-from-{{ $assignment->id }}" type="date" name="effective_from" required
                                        min="{{ $assignment->effective_from->addDay()->format('Y-m-d') }}"
                                        value="{{ $failedDrawer === 'reassign-assignment-'.$assignment->id ? old('effective_from') : max($today, $assignment->effective_from->addDay()->format('Y-m-d')) }}"
                                        class="mt-1 block w-full">
                                    @if ($failedDrawer === 'reassign-assignment-'.$assignment->id)<x-field-error name="effective_from" />@endif
                                </div>
                                <div>
                                    <label for="reassign-until-{{ $assignment->id }}" class="block text-sm font-medium text-ink">Until <span class="font-normal text-ink-soft">(optional)</span></label>
                                    <input id="reassign-until-{{ $assignment->id }}" type="date" name="effective_until"
                                        value="{{ $failedDrawer === 'reassign-assignment-'.$assignment->id ? old('effective_until') : '' }}"
                                        class="mt-1 block w-full">
                                    @if ($failedDrawer === 'reassign-assignment-'.$assignment->id)<x-field-error name="effective_until" />@endif
                                </div>
                            </div>
                        </div>
                        <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                            <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                            <button class="btn btn-primary">Reassign</button>
                        </footer>
                    </form>
                </dialog>
            @endif
        @endforeach

        @include('shifts.partials.bulk-assign-drawer', [
            'activeShifts' => $activeShifts,
            'eligibleEmployees' => $eligibleEmployees,
            'branches' => $branches,
            'departments' => $departments,
            'returnTo' => 'assignments',
        ])
    @endif
@endsection
