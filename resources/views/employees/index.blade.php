@extends('layouts.app')

@section('title', 'Employees')
@section('heading', 'Employees')

@section('content')
    @php
        $me = auth()->user();
        $canCreate = $me->can('employees.create');
        $canExport = $me->can('employees.export');
        $canUpdate = $me->can('employees.update');
        $canArchive = $me->can('employees.archive');
        $canBulk = $canExport || $canUpdate || $canArchive;

        $field = fn (string $name) => \App\Support\FieldState::attributes($errors, $name);
        $createFailed = $canCreate && $errors->hasAny([
            'employee_code', 'full_name', 'email', 'phone', 'address',
            'emergency_contact_name', 'emergency_contact_phone',
            'joining_date', 'employment_type', 'branch_id', 'department_id',
            'designation_id', 'reporting_manager_id', 'user_id',
        ]);

        $activeFilters = collect($filters)->except('sort')->filter(fn ($value) => $value !== null && $value !== '' && $value !== false && $value !== '0');
        $branchNames = $branches->pluck('name', 'id');
        $departmentNames = $departments->pluck('name', 'id');
        $designationNames = $designations->pluck('name', 'id');

        $currentSort = $filters['sort'] ?? 'code_asc';
        $sortUrl = function (string $asc, string $desc) use ($currentSort): string {
            $next = $currentSort === $asc ? $desc : $asc;

            return route('employees.index', [...request()->except('page'), 'sort' => $next]);
        };
    @endphp

    <div class="space-y-5">
        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif
        @if ($errors->has('employee'))
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ $errors->first('employee') }}
            </div>
        @endif

        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('employees.partials.tabs', ['current' => 'index'])
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" data-dialog-open="csv-guide" class="btn btn-quiet">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="8" cy="8" r="6"/><path d="M8 7.5v3.5M8 5.2h.01"/></svg>
                    CSV guide
                </button>
                @if ($canExport)
                    <a href="{{ route('employees.export', request()->except('page')) }}" class="btn btn-quiet">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                        Export CSV
                    </a>
                @endif
                @can('employees.print')
                    <a href="{{ route('employees.directory.print', request()->except('page')) }}" target="_blank" rel="noopener"
                        data-print-selected data-print-selector="input[data-bulk-checkbox]:checked" data-print-param="employee_ids[]" data-print-allow-all
                        data-print-url="{{ route('employees.directory.print', request()->except('page')) }}"
                        class="btn btn-quiet">Print A4</a>
                @endcan
                @if ($canCreate)
                    <button type="button" data-dialog-open="new-employee" class="btn btn-primary">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        Add employee
                    </button>
                @endif
            </div>
        </div>

        {{-- Summary counts; clicking filters the register. --}}
        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                ['label' => 'Active staff', 'value' => $counts['active'], 'href' => route('employees.index', ['status' => 'active'])],
                ['label' => 'Inactive', 'value' => $counts['inactive'], 'href' => route('employees.index', ['status' => 'inactive'])],
                ['label' => 'Archived', 'value' => $counts['archived'], 'href' => route('employees.index', ['include_archived' => 1])],
                ['label' => 'All records', 'value' => $counts['total'], 'href' => route('employees.index')],
            ] as $stat)
                <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <a href="{{ $stat['href'] }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $stat['label'] }}</a>
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($stat['value']) }}</dd>
                </div>
            @endforeach
        </dl>

        <form method="GET" action="{{ route('employees.index') }}" data-auto-submit class="flex flex-wrap items-end gap-2.5 rounded-xl border border-rule bg-white p-3">
            <div class="min-w-52 flex-1">
                <label for="filter-search" class="sr-only">Search by employee ID or name</label>
                <input id="filter-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search ID or name" maxlength="100" class="w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label for="filter-branch" class="sr-only">Branch</label>
                <select id="filter-branch" name="branch_id" class="max-w-44 rounded-lg border-slate-300 text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((int) ($filters['branch_id'] ?? 0) === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-department" class="sr-only">Department</label>
                <select id="filter-department" name="department_id" class="max-w-44 rounded-lg border-slate-300 text-sm">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected((int) ($filters['department_id'] ?? 0) === $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-designation" class="sr-only">Designation</label>
                <select id="filter-designation" name="designation_id" class="max-w-44 rounded-lg border-slate-300 text-sm">
                    <option value="">All designations</option>
                    @foreach ($designations as $designation)
                        <option value="{{ $designation->id }}" @selected((int) ($filters['designation_id'] ?? 0) === $designation->id)>{{ $designation->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-type" class="sr-only">Employment type</label>
                <select id="filter-type" name="employment_type" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All types</option>
                    @foreach ($employmentTypes as $type)
                        <option value="{{ $type }}" @selected(($filters['employment_type'] ?? '') === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-status" class="sr-only">Status</label>
                <select id="filter-status" name="status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                </select>
            </div>
            <div>
                <label for="filter-sort" class="sr-only">Sort</label>
                <select id="filter-sort" name="sort" class="rounded-lg border-slate-300 text-sm">
                    <option value="code_asc" @selected($currentSort === 'code_asc')>ID A–Z</option>
                    <option value="code_desc" @selected($currentSort === 'code_desc')>ID Z–A</option>
                    <option value="name_asc" @selected($currentSort === 'name_asc')>Name A–Z</option>
                    <option value="name_desc" @selected($currentSort === 'name_desc')>Name Z–A</option>
                    <option value="joining_desc" @selected($currentSort === 'joining_desc')>Newest joined</option>
                    <option value="joining_asc" @selected($currentSort === 'joining_asc')>Earliest joined</option>
                </select>
            </div>
            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-rule px-3 py-2 text-sm text-ink hover:bg-paper">
                <input type="checkbox" name="include_archived" value="1" data-auto-submit-check @checked(! empty($filters['include_archived']))
                    class="size-4 rounded border-slate-300 text-hazri-700 focus:ring-hazri-600">
                Archived
            </label>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                <span class="text-ink-soft">{{ $employees->total() }} {{ $employees->total() === 1 ? 'employee' : 'employees' }} match</span>
                @foreach ($activeFilters as $key => $value)
                    @php
                        $chip = match ($key) {
                            'branch_id' => $branchNames[(int) $value] ?? 'Branch',
                            'department_id' => $departmentNames[(int) $value] ?? 'Department',
                            'designation_id' => $designationNames[(int) $value] ?? 'Designation',
                            'status' => ucfirst((string) $value),
                            'include_archived' => 'Include archived',
                            'search' => '“'.$value.'”',
                            default => (string) $value,
                        };
                    @endphp
                    <a href="{{ route('employees.index', array_filter([...request()->except('page'), $key => null])) }}"
                        class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                        aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                @endforeach
                <a href="{{ route('employees.index') }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
            </div>
        @endif

        @if ($employees->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                @if ($activeFilters->isNotEmpty())
                    <p class="font-semibold">No employees match these filters.</p>
                    <a href="{{ route('employees.index') }}" class="mt-3 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
                @else
                    <p class="font-semibold">No employees in this register yet.</p>
                    <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Add your first employee directly or import a roster from CSV.</p>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        @if ($canCreate)
                            <button type="button" data-dialog-open="new-employee" class="btn btn-primary">Add employee</button>
                        @endif
                        @can('employees.import')
                            <a href="{{ route('employees.imports.create') }}" class="btn btn-quiet">Import CSV</a>
                        @endcan
                    </div>
                @endif
            </div>
        @else
            <div class="overflow-hidden rounded-xl border border-rule bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            @if ($canBulk)
                                <th scope="col" class="w-10 px-4 py-2.5">
                                    <label class="sr-only" for="select-all-employees">Select all on page</label>
                                    <input id="select-all-employees" type="checkbox" data-bulk-all class="size-4 rounded border-slate-300 text-hazri-700 focus:ring-hazri-600">
                                </th>
                            @endif
                            <th scope="col" class="px-4 py-2.5">
                                <a href="{{ $sortUrl('name_asc', 'name_desc') }}" class="inline-flex items-center gap-1 hover:text-ink">
                                    Employee
                                    @if ($currentSort === 'name_asc') ↑ @elseif ($currentSort === 'name_desc') ↓ @endif
                                </a>
                            </th>
                            <th scope="col" class="px-4 py-2.5">Branch &amp; department</th>
                            <th scope="col" class="px-4 py-2.5">Designation</th>
                            <th scope="col" class="px-4 py-2.5">
                                <a href="{{ $sortUrl('joining_desc', 'joining_asc') }}" class="inline-flex items-center gap-1 hover:text-ink">
                                    Joined
                                    @if ($currentSort === 'joining_desc') ↓ @elseif ($currentSort === 'joining_asc') ↑ @endif
                                </a>
                            </th>
                            <th scope="col" class="px-4 py-2.5">Status</th>
                            <th scope="col" class="px-4 py-2.5 text-right"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($employees as $employee)
                            <tr data-employee-row data-drawer-url="{{ route('employees.drawer', $employee) }}" data-employee-id="{{ $employee->id }}"
                                class="group cursor-pointer hover:bg-hazri-50/50 max-md:grid max-md:grid-cols-[auto_1fr_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3">
                                @if ($canBulk)
                                    <td class="px-4 py-3 max-md:row-span-2 max-md:p-0 max-md:pt-0.5" data-row-ignore>
                                        <label class="sr-only" for="select-emp-{{ $employee->id }}">Select {{ $employee->full_name }}</label>
                                        <input id="select-emp-{{ $employee->id }}" type="checkbox" value="{{ $employee->id }}" data-bulk-checkbox
                                            class="size-4 rounded border-slate-300 text-hazri-700 focus:ring-hazri-600">
                                    </td>
                                @endif
                                <td class="px-4 py-3 max-md:p-0">
                                    <a href="{{ route('employees.show', $employee) }}"
                                        data-employee-open="{{ route('employees.drawer', $employee) }}"
                                        data-employee-id="{{ $employee->id }}"
                                        class="font-semibold text-ink group-hover:text-hazri-800 group-hover:underline">
                                        {{ $employee->full_name }}
                                    </a>
                                    <p class="mt-0.5 font-mono text-xs text-ink-soft">{{ $employee->employee_code }}</p>
                                </td>
                                <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-2 max-md:p-0 max-md:text-xs">
                                    <p class="text-ink">{{ $employee->branch->name }}</p>
                                    <p class="mt-0.5 text-xs text-ink-soft">{{ $employee->department?->name ?? 'No department' }}</p>
                                </td>
                                <td class="px-4 py-3 max-md:hidden">
                                    <p class="text-ink">{{ $employee->designation->name }}</p>
                                    <p class="mt-0.5 text-xs text-ink-soft">{{ $employee->employment_type }}</p>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-ink-soft tabular max-md:hidden">
                                    {{ $employee->joining_date?->format('j M Y') ?? '—' }}
                                </td>
                                <td class="px-4 py-3 max-md:col-start-3 max-md:row-start-1 max-md:p-0 max-md:text-right">
                                    <div class="flex flex-wrap items-center gap-1.5 max-md:justify-end">
                                        <x-stamp :status="$employee->status" />
                                        @if ($employee->archived_at)
                                            <x-stamp status="archived" />
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-right max-md:hidden" data-row-ignore>
                                    <a href="{{ route('employees.show', $employee) }}" class="text-xs font-semibold text-hazri-800 hover:underline">Profile</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $employees->links() }}
        @endif
    </div>

    {{-- Sticky bulk action bar --}}
    @if ($canBulk)
        <div data-bulk-bar hidden class="sticky bottom-4 z-20 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-hazri-700 bg-white px-4 py-3">
            <div class="flex items-center gap-3 text-sm">
                <span class="font-semibold text-ink"><span data-bulk-count>0</span> selected</span>
                <button type="button" data-bulk-clear class="text-xs font-medium text-ink-soft underline underline-offset-2 hover:text-ink">Clear</button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @can('employees.print')
                    <button type="button" data-print-selected data-print-selector="input[data-bulk-checkbox]:checked" data-print-param="employee_ids[]"
                        data-print-url="{{ route('employees.directory.print', request()->except('page')) }}" class="btn btn-quiet text-xs">Print selected A4</button>
                @endcan
                @if ($canExport)
                    <form method="GET" action="{{ route('employees.export') }}" data-bulk-export-form class="inline-flex">
                        <div data-bulk-inputs></div>
                        <button type="submit" class="btn btn-quiet text-xs">Export selected CSV</button>
                    </form>
                @endif
                @if ($canUpdate)
                    <form method="POST" action="{{ route('employees.bulk-action') }}" data-bulk-action-form class="inline-flex gap-2">
                        @csrf
                        <div data-bulk-inputs></div>
                        <button type="submit" name="action" value="activate" class="btn btn-quiet text-xs">Mark active</button>
                        <button type="submit" name="action" value="deactivate" class="btn btn-quiet text-xs">Mark inactive</button>
                    </form>
                @endif
                @if ($canArchive)
                    <form method="POST" action="{{ route('employees.bulk-action') }}" data-bulk-action-form
                        data-confirm="Apply this archive/restore action to the selected employees?"
                        data-confirm-title="Bulk archive update" data-confirm-button="Continue"
                        class="inline-flex gap-2">
                        @csrf
                        <div data-bulk-inputs></div>
                        <button type="submit" name="action" value="archive" class="btn btn-danger text-xs">Archive</button>
                        <button type="submit" name="action" value="restore" class="btn btn-quiet text-xs">Restore</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    {{-- In-page employee detail drawer --}}
    <dialog id="employee-drawer" data-dialog aria-labelledby="employee-drawer-title"
        class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-2xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
        <div data-employee-drawer-body class="h-full"></div>
    </dialog>

    {{-- Quick-create employee drawer --}}
    @if ($canCreate)
        <dialog id="new-employee" data-dialog @if ($createFailed) data-open-on-load @endif aria-labelledby="new-employee-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('employees.store') }}" class="flex h-full flex-col">
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="new-employee-title" class="text-base font-semibold">Add employee</h2>
                        <p class="mt-0.5 text-xs text-ink-soft">Creates an active employee record and logs the hiring event.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>

                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-5 text-sm">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="drawer-emp-code" class="font-medium text-ink">Employee ID</label>
                            <input id="drawer-emp-code" name="employee_code" value="{{ old('employee_code') }}" required maxlength="64" autocomplete="off" placeholder="e.g. LHR-0142"
                                {!! $field('employee_code') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="employee_code" />
                        </div>
                        <div>
                            <label for="drawer-full-name" class="font-medium text-ink">Full name</label>
                            <input id="drawer-full-name" name="full_name" value="{{ old('full_name') }}" required maxlength="255" autocomplete="name"
                                {!! $field('full_name') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="full_name" />
                        </div>
                        <div>
                            <label for="drawer-branch" class="font-medium text-ink">Branch</label>
                            <select id="drawer-branch" name="branch_id" required {!! $field('branch_id') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select branch</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((int) old('branch_id', $filters['branch_id'] ?? 0) === $branch->id)>{{ $branch->name }} ({{ $branch->code }})</option>
                                @endforeach
                            </select>
                            <x-field-error name="branch_id" />
                        </div>
                        <div>
                            <label for="drawer-department" class="font-medium text-ink">Department <span class="font-normal text-ink-soft">(optional)</span></label>
                            <select id="drawer-department" name="department_id" {!! $field('department_id') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <option value="">No department</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}" @selected((int) old('department_id') === $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="department_id" />
                        </div>
                        <div>
                            <label for="drawer-designation" class="font-medium text-ink">Designation</label>
                            <select id="drawer-designation" name="designation_id" required {!! $field('designation_id') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select designation</option>
                                @foreach ($designations as $designation)
                                    <option value="{{ $designation->id }}" @selected((int) old('designation_id') === $designation->id)>{{ $designation->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="designation_id" />
                        </div>
                        <div>
                            <label for="drawer-joining" class="font-medium text-ink">Joining date</label>
                            <input id="drawer-joining" name="joining_date" type="date" value="{{ old('joining_date', today()->format('Y-m-d')) }}" required
                                {!! $field('joining_date') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="joining_date" />
                        </div>
                        <div>
                            <label for="drawer-emp-type" class="font-medium text-ink">Employment type</label>
                            <input id="drawer-emp-type" name="employment_type" list="employment-type-options" value="{{ old('employment_type', 'Full-time') }}" required maxlength="64"
                                {!! $field('employment_type') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <datalist id="employment-type-options">
                                @foreach ($employmentTypes as $type)
                                    <option value="{{ $type }}">
                                @endforeach
                            </datalist>
                            <x-field-error name="employment_type" />
                        </div>
                        <div>
                            <label for="drawer-manager" class="font-medium text-ink">Reporting manager <span class="font-normal text-ink-soft">(optional)</span></label>
                            <select id="drawer-manager" name="reporting_manager_id" {!! $field('reporting_manager_id') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <option value="">No reporting manager</option>
                                @foreach ($managers as $manager)
                                    <option value="{{ $manager->id }}" @selected((int) old('reporting_manager_id') === $manager->id)>{{ $manager->full_name }} · {{ $manager->branch->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="reporting_manager_id" />
                        </div>
                    </div>

                    @if ($canViewSensitive)
                        <div class="border-t border-rule pt-4">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Contact &amp; emergency (optional)</h3>
                            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="drawer-email" class="font-medium text-ink">Personal email</label>
                                    <input id="drawer-email" name="email" type="email" value="{{ old('email') }}" maxlength="255" {!! $field('email') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="email" />
                                </div>
                                <div>
                                    <label for="drawer-phone" class="font-medium text-ink">Phone</label>
                                    <input id="drawer-phone" name="phone" value="{{ old('phone') }}" maxlength="32" {!! $field('phone') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="phone" />
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="drawer-address" class="font-medium text-ink">Address</label>
                                    <textarea id="drawer-address" name="address" rows="2" maxlength="5000" {!! $field('address') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('address') }}</textarea>
                                    <x-field-error name="address" />
                                </div>
                                <div>
                                    <label for="drawer-em-name" class="font-medium text-ink">Emergency contact name</label>
                                    <input id="drawer-em-name" name="emergency_contact_name" value="{{ old('emergency_contact_name') }}" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                </div>
                                <div>
                                    <label for="drawer-em-phone" class="font-medium text-ink">Emergency contact phone</label>
                                    <input id="drawer-em-phone" name="emergency_contact_phone" value="{{ old('emergency_contact_phone') }}" maxlength="32" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                </div>
                            </div>
                        </div>
                    @endif

                    @can('employees.salary.manage')
                        <div class="border-t border-rule pt-4">
                            <p class="text-xs font-semibold uppercase tracking-wider text-ink-soft">Initial salary <span class="font-normal normal-case">(optional)</span></p>
                            <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <div class="sm:col-span-1">
                                    <label for="drawer-basic-salary" class="font-medium text-ink">Basic salary</label>
                                    <input id="drawer-basic-salary" name="basic_salary" type="number" step="0.01" min="0" value="{{ old('basic_salary') }}" placeholder="85000" {!! $field('basic_salary') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="basic_salary" />
                                </div>
                                <div>
                                    <label for="drawer-currency-code" class="font-medium text-ink">Currency</label>
                                    <input id="drawer-currency-code" name="currency_code" type="text" maxlength="3" value="{{ old('currency_code', 'PKR') }}" {!! $field('currency_code') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm uppercase">
                                    <x-field-error name="currency_code" />
                                </div>
                                <div>
                                    <label for="drawer-salary-effective-from" class="font-medium text-ink">Effective from</label>
                                    <input id="drawer-salary-effective-from" name="salary_effective_from" type="date" value="{{ old('salary_effective_from') }}" {!! $field('salary_effective_from') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="salary_effective_from" />
                                </div>
                            </div>
                        </div>
                    @endcan

                    @if ($canManageLinkedAccount)
                        <div class="border-t border-rule pt-4">
                            <label for="drawer-user" class="font-medium text-ink">Linked sign-in account <span class="font-normal text-ink-soft">(optional)</span></label>
                            <select id="drawer-user" name="user_id" {!! $field('user_id') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <option value="">No linked account</option>
                                @foreach ($accounts as $account)
                                    <option value="{{ $account->id }}" @selected((int) old('user_id') === $account->id)>{{ $account->name }} · {{ $account->email }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="user_id" />
                        </div>
                    @endif
                </div>

                <footer class="flex items-center justify-between gap-2 border-t border-rule px-5 py-4">
                    <a href="{{ route('employees.create') }}" class="text-xs font-medium text-ink-soft hover:text-ink">Open full form</a>
                    <div class="flex gap-2">
                        <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                        <button type="submit" class="btn btn-primary">Create employee</button>
                    </div>
                </footer>
            </form>
        </dialog>
    @endif

    @include('employees.partials.csv-guide-dialog')
@endsection
