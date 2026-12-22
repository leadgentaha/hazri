@extends('layouts.app')

@section('title', 'Shifts')
@section('heading', 'Shifts & schedules')

@section('content')
    @php
        $activeFilters = collect($filters)->except('sort')->filter(fn ($value) => $value !== null && $value !== '');
        $branchNames = $branches->pluck('name', 'id');
        $departmentNames = $departments->pluck('name', 'id');
        $failedDrawer = $errors->any() ? old('_drawer') : null;
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('shifts.partials.tabs', ['current' => 'index'])
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('shifts.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @if ($canManageShifts)
                    @if ($activeShifts->isNotEmpty())
                        <button type="button" data-dialog-open="bulk-assign" class="btn btn-quiet">
                            Bulk assign
                        </button>
                    @endif
                    <button type="button" data-dialog-open="create-shift" class="btn btn-primary">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        New shift
                    </button>
                @endif
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                ['label' => 'Active shifts', 'value' => $counts['active'], 'href' => route('shifts.index', ['status' => 'active'])],
                ['label' => 'Archived shifts', 'value' => $counts['inactive'], 'href' => route('shifts.index', ['status' => 'inactive'])],
                ['label' => 'Assigned today', 'value' => $counts['assigned_today'], 'href' => route('shifts.assignments', ['state' => 'active'])],
                ['label' => 'Overnight shifts', 'value' => $counts['overnight'], 'href' => route('shifts.index', ['overnight' => '1'])],
            ] as $stat)
                <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <a href="{{ $stat['href'] }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $stat['label'] }}</a>
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($stat['value']) }}</dd>
                </div>
            @endforeach
        </dl>

        @if ($counts['status_options'] === 0)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rule bg-white px-4 py-3 text-sm">
                <p class="text-ink-soft">No attendance status categories are configured. Authorized staff cannot record attendance until categories are configured for their branch.</p>
                <a href="{{ route('shifts.policy') }}" class="font-semibold text-hazri-800 underline underline-offset-2">Configure attendance policy</a>
            </div>
        @endif

        <form method="GET" action="{{ route('shifts.index') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <div class="min-w-48 flex-1">
                <label for="filter-search" class="sr-only">Search shifts</label>
                <input id="filter-search" type="search" name="search" value="{{ $filters['search'] }}" placeholder="Search shift name or code" maxlength="100" class="w-full text-sm">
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
                    <select id="filter-department" name="department_id" class="max-w-52 text-sm">
                        <option value="">All departments</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected($filters['department_id'] === $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label for="filter-status" class="sr-only">Status</label>
                <select id="filter-status" name="status" class="text-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="inactive" @selected($filters['status'] === 'inactive')>Archived</option>
                </select>
            </div>
            <div>
                <label for="filter-sort" class="sr-only">Sort</label>
                <select id="filter-sort" name="sort" class="text-sm">
                    <option value="name" @selected($filters['sort'] === 'name')>Name A–Z</option>
                    <option value="code" @selected($filters['sort'] === 'code')>Code A–Z</option>
                    <option value="headcount" @selected($filters['sort'] === 'headcount')>Most assigned</option>
                    <option value="newest" @selected($filters['sort'] === 'newest')>Newest first</option>
                </select>
            </div>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                <span class="text-ink-soft">{{ $shifts->total() }} {{ $shifts->total() === 1 ? 'shift' : 'shifts' }} match</span>
                @foreach ($activeFilters as $key => $value)
                    @php
                        $chip = match ($key) {
                            'branch_id' => $branchNames[(int) $value] ?? 'Branch',
                            'department_id' => $departmentNames[(int) $value] ?? 'Department',
                            'status' => $value === 'active' ? 'Active' : 'Archived',
                            'overnight' => 'Overnight',
                            'search' => '“'.$value.'”',
                            default => $value,
                        };
                    @endphp
                    <a href="{{ route('shifts.index', array_filter([...request()->except('page'), $key => null])) }}"
                        class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                        aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                @endforeach
                <a href="{{ route('shifts.index') }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
            </div>
        @endif

        @if ($shifts->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                @if ($activeFilters->isNotEmpty())
                    <p class="font-semibold">No shifts match these filters.</p>
                    <a href="{{ route('shifts.index') }}" class="mt-3 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
                @else
                    <p class="font-semibold">No shifts configured yet.</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Create your branch's working shifts with start/end times, breaks, grace periods, and working days.</p>
                    @if ($canManageShifts)
                        <button type="button" data-dialog-open="create-shift" class="btn btn-primary mt-4">Create the first shift</button>
                    @endif
                @endif
            </div>
        @else
            <div class="overflow-visible rounded-xl border border-rule bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Shift</th>
                            <th scope="col" class="px-4 py-2.5">Timing &amp; hours</th>
                            <th scope="col" class="px-4 py-2.5">Working days</th>
                            <th scope="col" class="px-4 py-2.5 text-right">Assigned</th>
                            <th scope="col" class="px-4 py-2.5">Status</th>
                            @if ($canManageShifts)
                                <th scope="col" class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($shifts as $shift)
                            @php
                                $days = $shift->weekdayLabels();
                            @endphp
                            <tr class="hover:bg-hazri-50/50 max-md:grid max-md:grid-cols-[1fr_auto] max-md:gap-x-3 max-md:gap-y-1.5 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 max-md:p-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-ink">{{ $shift->name }}</span>
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold tabular text-ink-soft">{{ $shift->code }}</span>
                                        @if ($shift->ends_next_day)
                                            <span class="rounded bg-hazri-50 px-1.5 py-0.5 text-[11px] font-semibold text-hazri-800">Overnight</span>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-ink-soft">{{ $shift->branch->name }} · {{ $shift->department?->name ?? 'All departments' }}</p>
                                </td>
                                <td class="px-4 py-3 max-md:col-span-2 max-md:p-0">
                                    <p class="font-medium tabular text-ink">{{ $shift->timingLabel() }} <span class="font-normal text-ink-soft">· {{ $shift->formattedNetHours() }} net</span></p>
                                    <p class="mt-0.5 text-xs text-ink-soft">
                                        Break: {{ $shift->break_duration_minutes !== null ? $shift->break_duration_minutes.'m' : 'Not set' }}
                                        · Grace: {{ $shift->grace_period_minutes !== null ? $shift->grace_period_minutes.'m' : 'Not set' }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 max-md:col-span-2 max-md:p-0">
                                    @if ($days !== [])
                                        <div class="flex flex-wrap gap-1">
                                            @foreach (\App\Models\Shift::WEEKDAYS as $dayNum => $dayLabel)
                                                @php($on = in_array($dayNum, $shift->scheduled_weekdays ?? [], true))
                                                <span class="rounded px-1.5 py-0.5 text-[11px] font-medium {{ $on ? 'bg-hazri-50 text-hazri-800' : 'text-slate-400' }}">{{ $dayLabel }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-xs text-ink-soft">Not configured</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right tabular max-md:col-start-1 max-md:p-0 max-md:text-left">
                                    <a href="{{ route('shifts.assignments', ['shift_id' => $shift->id, 'state' => 'active']) }}"
                                        class="font-semibold text-hazri-800 hover:underline">
                                        {{ $shift->active_assignments_count }} {{ $shift->active_assignments_count === 1 ? 'person' : 'people' }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                    <x-stamp :status="$shift->is_active ? 'active' : 'inactive'" />
                                </td>
                                @if ($canManageShifts)
                                    <td class="px-4 py-3 text-right max-md:col-start-2 max-md:p-0">
                                        <details data-menu class="relative inline-block text-left">
                                            <summary class="btn btn-quiet list-none px-2.5 py-1.5 text-xs">
                                                Actions
                                                <svg aria-hidden="true" class="size-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6l4 4 4-4"/></svg>
                                            </summary>
                                            <div class="absolute right-0 z-20 mt-1 w-48 rounded-xl border border-rule bg-white py-1 text-sm shadow-lg">
                                                <button type="button" data-dialog-open="edit-shift-{{ $shift->id }}" class="block w-full px-3.5 py-2 text-left hover:bg-hazri-50">
                                                    Edit shift
                                                </button>
                                                <button type="button" data-dialog-open="duplicate-shift-{{ $shift->id }}" class="block w-full px-3.5 py-2 text-left hover:bg-hazri-50">
                                                    Duplicate shift
                                                </button>
                                                @if ($shift->is_active)
                                                    <button type="button" data-dialog-open="bulk-assign" data-bulk-shift-id="{{ $shift->id }}" class="block w-full px-3.5 py-2 text-left hover:bg-hazri-50">
                                                        Assign employees
                                                    </button>
                                                @endif
                                                <form method="POST" action="{{ route('shifts.status', $shift) }}"
                                                    data-confirm="{{ $shift->is_active ? 'Archive this shift? Existing assignments stay in history, but no new employees can be assigned to it.' : 'Reactivate this shift so employees can be assigned to it again?' }}"
                                                    data-confirm-title="{{ $shift->is_active ? 'Archive shift' : 'Reactivate shift' }}"
                                                    data-confirm-button="{{ $shift->is_active ? 'Archive' : 'Reactivate' }}">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="is_active" value="{{ $shift->is_active ? 0 : 1 }}">
                                                    <button class="block w-full px-3.5 py-2 text-left {{ $shift->is_active ? 'text-red-700 hover:bg-red-50' : 'text-ink hover:bg-hazri-50' }}">
                                                        {{ $shift->is_active ? 'Archive shift' : 'Reactivate shift' }}
                                                    </button>
                                                </form>
                                            </div>
                                        </details>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $shifts->links() }}
        @endif
    </div>

    @if ($canManageShifts)
        {{-- Create shift drawer --}}
        <dialog id="create-shift" data-dialog @if ($failedDrawer === 'create-shift') data-open-on-load @endif aria-labelledby="create-shift-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('shifts.store') }}" data-shift-form class="flex h-full flex-col">
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="create-shift-title" class="text-base font-semibold">Create shift</h2>
                        <p class="text-xs text-ink-soft">Define timing, break, grace period and working days.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="flex-1 overflow-y-auto px-5 py-4">
                    @include('shifts.partials.shift-form-fields', [
                        'shift' => null,
                        'branches' => $branches,
                        'departments' => $departments,
                        'isEdit' => false,
                        'isDuplicate' => false,
                        'drawerId' => 'create-shift',
                    ])
                </div>
                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Create shift</button>
                </footer>
            </form>
        </dialog>

        {{-- Edit & Duplicate drawers for shifts on this page --}}
        @foreach ($shifts as $shift)
            <dialog id="edit-shift-{{ $shift->id }}" data-dialog @if ($failedDrawer === 'edit-shift-'.$shift->id) data-open-on-load @endif aria-labelledby="edit-shift-title-{{ $shift->id }}"
                class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
                <form method="POST" action="{{ route('shifts.update', $shift) }}" data-shift-form class="flex h-full flex-col">
                    @csrf @method('PUT')
                    <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                        <div>
                            <h2 id="edit-shift-title-{{ $shift->id }}" class="text-base font-semibold">Edit {{ $shift->name }}</h2>
                            <p class="text-xs text-ink-soft">{{ $shift->code }} · {{ $shift->branch->name }}</p>
                        </div>
                        <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                        </button>
                    </header>
                    <div class="flex-1 overflow-y-auto px-5 py-4">
                        @include('shifts.partials.shift-form-fields', [
                            'shift' => $shift,
                            'branches' => $branches,
                            'departments' => $departments,
                            'isEdit' => true,
                            'isDuplicate' => false,
                            'drawerId' => 'edit-shift-'.$shift->id,
                        ])
                    </div>
                    <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                        <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                        <button class="btn btn-primary">Save changes</button>
                    </footer>
                </form>
            </dialog>

            <dialog id="duplicate-shift-{{ $shift->id }}" data-dialog @if ($failedDrawer === 'duplicate-shift-'.$shift->id) data-open-on-load @endif aria-labelledby="duplicate-shift-title-{{ $shift->id }}"
                class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
                <form method="POST" action="{{ route('shifts.duplicate', $shift) }}" data-shift-form class="flex h-full flex-col">
                    @csrf
                    <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                        <div>
                            <h2 id="duplicate-shift-title-{{ $shift->id }}" class="text-base font-semibold">Duplicate {{ $shift->name }}</h2>
                            <p class="text-xs text-ink-soft">Creates a new shift pre-filled from {{ $shift->code }}.</p>
                        </div>
                        <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                        </button>
                    </header>
                    <div class="flex-1 overflow-y-auto px-5 py-4">
                        @include('shifts.partials.shift-form-fields', [
                            'shift' => $shift,
                            'branches' => $branches,
                            'departments' => $departments,
                            'isEdit' => false,
                            'isDuplicate' => true,
                            'drawerId' => 'duplicate-shift-'.$shift->id,
                        ])
                    </div>
                    <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                        <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                        <button class="btn btn-primary">Create duplicate</button>
                    </footer>
                </form>
            </dialog>
        @endforeach

        @if ($activeShifts->isNotEmpty())
            @include('shifts.partials.bulk-assign-drawer', [
                'activeShifts' => $activeShifts,
                'eligibleEmployees' => $eligibleEmployees,
                'branches' => $branches,
                'departments' => $departments,
                'returnTo' => 'index',
            ])
        @endif
    @endif
@endsection
