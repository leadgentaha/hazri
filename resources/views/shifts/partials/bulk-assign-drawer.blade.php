@php
    $bulkDrawerFailed = old('_drawer') === 'bulk-assign' && $errors->any();
@endphp

<dialog id="bulk-assign" data-dialog @if ($bulkDrawerFailed) data-open-on-load @endif aria-labelledby="bulk-assign-title"
    class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-lg border-l border-rule bg-white p-0 text-ink shadow-2xl">
    <form method="POST" action="{{ route('shifts.assignments.bulk') }}" class="flex h-full flex-col" data-picker data-shift-bulk-picker>
        @csrf
        <input type="hidden" name="_drawer" value="bulk-assign">
        <input type="hidden" name="return_to" value="{{ $returnTo }}">

        <header class="space-y-3 border-b border-rule px-5 py-4">
            <div class="flex items-center justify-between">
                <div>
                    <h2 id="bulk-assign-title" class="text-base font-semibold">Bulk assign employees</h2>
                    <p class="text-xs text-ink-soft">Pick a shift, effective dates, and the employees to assign.</p>
                </div>
                <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                    <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                </button>
            </div>

            <div class="space-y-3">
                <div>
                    <label for="bulk-shift-id" class="block text-xs font-semibold uppercase tracking-wide text-ink-soft">Target shift</label>
                    <select id="bulk-shift-id" name="shift_id" required data-shift-picker-target class="mt-1 block w-full text-sm">
                        @foreach ($activeShifts as $shift)
                            <option value="{{ $shift->id }}"
                                data-branch-id="{{ $shift->branch_id }}"
                                data-department-id="{{ $shift->department_id ?? '' }}"
                                @selected((int) old('shift_id') === $shift->id)>
                                {{ $shift->name }} ({{ $shift->code }}) · {{ $shift->branch->name }}@if ($shift->department) · {{ $shift->department->name }}@endif
                            </option>
                        @endforeach
                    </select>
                    @if ($bulkDrawerFailed)<x-field-error name="shift_id" />@endif
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="bulk-effective-from" class="block text-xs font-semibold uppercase tracking-wide text-ink-soft">Effective from</label>
                        <input id="bulk-effective-from" type="date" name="effective_from" required value="{{ $bulkDrawerFailed ? old('effective_from') : today()->format('Y-m-d') }}" class="mt-1 block w-full text-sm">
                        @if ($bulkDrawerFailed)<x-field-error name="effective_from" />@endif
                    </div>
                    <div>
                        <label for="bulk-effective-until" class="block text-xs font-semibold uppercase tracking-wide text-ink-soft">Until <span class="font-normal">(optional)</span></label>
                        <input id="bulk-effective-until" type="date" name="effective_until" value="{{ $bulkDrawerFailed ? old('effective_until') : '' }}" class="mt-1 block w-full text-sm">
                        @if ($bulkDrawerFailed)<x-field-error name="effective_until" />@endif
                    </div>
                </div>

                @if ($eligibleEmployees->isNotEmpty())
                    <div class="grid grid-cols-2 gap-2">
                        <select data-shift-picker-branch aria-label="Filter employees by branch" class="w-full text-xs">
                            <option value="">All branches</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <select data-shift-picker-dept aria-label="Filter employees by department" class="w-full text-xs">
                            <option value="">All departments</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" data-branch-id="{{ $department->branch_id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <input type="search" data-picker-search placeholder="Search employee name, code or department" aria-label="Search employees" class="w-full text-sm">
                    <div class="flex items-center justify-between text-xs text-ink-soft">
                        <label class="flex items-center gap-2 text-sm text-ink-soft">
                            <input type="checkbox" data-picker-all> Select all shown
                        </label>
                        <span data-shift-picker-scope></span>
                    </div>
                @endif
                @if ($bulkDrawerFailed)<x-field-error name="employee_ids" />@endif
            </div>
        </header>

        <div class="flex-1 overflow-y-auto">
            @forelse ($eligibleEmployees as $employee)
                <label data-picker-row
                    data-branch-id="{{ $employee->branch_id }}"
                    data-department-id="{{ $employee->department_id ?? '' }}"
                    data-search="{{ strtolower($employee->employee_code.' '.$employee->full_name.' '.($employee->branch?->name ?? '').' '.($employee->department?->name ?? '')) }}"
                    class="flex cursor-pointer items-center gap-3 border-b border-rule px-5 py-2.5 text-sm hover:bg-hazri-50">
                    <input type="checkbox" name="employee_ids[]" value="{{ $employee->id }}" @checked($bulkDrawerFailed && in_array($employee->id, array_map('intval', old('employee_ids', [])), true))>
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium text-ink">{{ $employee->employee_code }} · {{ $employee->full_name }}</span>
                        <span class="block text-xs text-ink-soft">{{ $employee->branch?->name }}@if ($employee->department) · {{ $employee->department->name }}@endif</span>
                    </span>
                </label>
            @empty
                <p class="px-5 py-8 text-center text-sm text-ink-soft">No active employees are available in your branches.</p>
            @endforelse
            <p data-picker-empty hidden class="px-5 py-8 text-center text-sm text-ink-soft">No employees match the current filters.</p>
        </div>

        <footer class="flex items-center justify-between gap-2 border-t border-rule px-5 py-4">
            <span class="text-sm text-ink-soft" data-picker-count aria-live="polite">None selected</span>
            <div class="flex gap-2">
                <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                <button class="btn btn-primary" data-picker-submit>Assign</button>
            </div>
        </footer>
    </form>
</dialog>
