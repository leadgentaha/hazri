@extends('layouts.app')

@section('title', 'Shifts and attendance policy')
@section('heading', 'Shifts and attendance policy')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    @if ($canManageShifts)
        <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="text-base font-semibold">Create a shift</h2>
            <p class="mt-1 text-sm text-slate-600">Weekly days, grace and break values are optional and are only applied when explicitly configured. Attendance results are not calculated automatically.</p>
            <form method="POST" action="{{ route('shifts.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @csrf
                <label class="text-sm font-medium text-slate-700">Branch
                    <select name="branch_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                        @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm font-medium text-slate-700">Department <span class="font-normal text-slate-500">(optional)</span>
                    <select name="department_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                        <option value="">All departments in branch</option>
                        @foreach ($departments as $department)<option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm font-medium text-slate-700">Shift code
                    <input name="code" maxlength="64" required value="{{ old('code') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Shift name
                    <input name="name" maxlength="255" required value="{{ old('name') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Start time
                    <input name="starts_at" type="time" required value="{{ old('starts_at') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">End time
                    <input name="ends_at" type="time" required value="{{ old('ends_at') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Grace period in minutes <span class="font-normal text-slate-500">(optional)</span>
                    <input name="grace_period_minutes" type="number" min="0" max="1440" value="{{ old('grace_period_minutes') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="text-sm font-medium text-slate-700">Break duration in minutes <span class="font-normal text-slate-500">(optional)</span>
                    <input name="break_duration_minutes" type="number" min="0" max="1440" value="{{ old('break_duration_minutes') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">
                </label>
                <label class="flex items-center gap-2 self-end pb-3 text-sm text-slate-700">
                    <input type="hidden" name="ends_next_day" value="0">
                    <input type="checkbox" name="ends_next_day" value="1" @checked(old('ends_next_day')) class="rounded border-slate-300 text-hazri-700">
                    Ends on the following day
                </label>
                <fieldset class="sm:col-span-2 lg:col-span-3">
                    <legend class="text-sm font-medium text-slate-700">Scheduled weekdays <span class="font-normal text-slate-500">(leave blank until confirmed)</span></legend>
                    <div class="mt-2 flex flex-wrap gap-4">
                        @foreach ([1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'] as $day => $label)
                            <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="scheduled_weekdays[]" value="{{ $day }}" @checked(in_array($day, old('scheduled_weekdays', []))) class="rounded border-slate-300 text-hazri-700">{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="sm:col-span-2 lg:col-span-3">
                    <button class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-hazri-800">Create shift</button>
                </div>
            </form>
        </section>
    @endif

    <section class="mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="font-semibold">Configured shifts</h2>
            <p class="mt-1 text-sm text-slate-600">No defaults are supplied for working days, lateness or breaks.</p>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse ($shifts as $shift)
                <div class="p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-medium">{{ $shift->name }} <span class="text-sm text-slate-500">({{ $shift->code }})</span></h3>
                            <p class="mt-1 text-sm text-slate-600">{{ $shift->branch->name }} · {{ $shift->department?->name ?? 'All departments' }} · {{ substr($shift->starts_at, 0, 5) }}–{{ substr($shift->ends_at, 0, 5) }}{{ $shift->ends_next_day ? ' (+1 day)' : '' }}</p>
                            <p class="mt-1 text-xs text-slate-500">Days: {{ $shift->scheduled_weekdays ? collect($shift->scheduled_weekdays)->map(fn ($day) => [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'][$day])->join(', ') : 'Not configured' }} · Grace: {{ $shift->grace_period_minutes === null ? 'not configured' : $shift->grace_period_minutes.' min' }} · Break: {{ $shift->break_duration_minutes === null ? 'not configured' : $shift->break_duration_minutes.' min' }}</p>
                            <p class="mt-1 text-xs {{ $shift->is_active ? 'text-emerald-700' : 'text-slate-500' }}">{{ $shift->is_active ? 'Active' : 'Inactive' }}</p>
                        </div>
                        @if ($canManageShifts)
                            <form method="POST" action="{{ route('shifts.status', $shift) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $shift->is_active ? 0 : 1 }}">
                                <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ $shift->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                            </form>
                        @endif
                    </div>
                    @if ($canManageShifts)
                        <details class="mt-4">
                            <summary class="cursor-pointer text-sm font-medium text-hazri-800">Edit shift details</summary>
                            <form method="POST" action="{{ route('shifts.update', $shift) }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                @csrf @method('PUT')
                                <input type="hidden" name="branch_id" value="{{ $shift->branch_id }}">
                                <label class="text-sm">Department
                                    <select name="department_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                                        <option value="">All departments</option>
                                        @foreach ($departments->where('branch_id', $shift->branch_id) as $department)<option value="{{ $department->id }}" @selected($shift->department_id === $department->id)>{{ $department->name }}</option>@endforeach
                                    </select>
                                </label>
                                <label class="text-sm">Code<input name="code" required maxlength="64" value="{{ $shift->code }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="text-sm">Name<input name="name" required maxlength="255" value="{{ $shift->name }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="text-sm">Start<input name="starts_at" type="time" required value="{{ substr($shift->starts_at, 0, 5) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="text-sm">End<input name="ends_at" type="time" required value="{{ substr($shift->ends_at, 0, 5) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="text-sm">Grace minutes<input name="grace_period_minutes" type="number" min="0" max="1440" value="{{ $shift->grace_period_minutes }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="text-sm">Break minutes<input name="break_duration_minutes" type="number" min="0" max="1440" value="{{ $shift->break_duration_minutes }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="ends_next_day" value="0"><input type="checkbox" name="ends_next_day" value="1" @checked($shift->ends_next_day)> Ends next day</label>
                                <fieldset class="sm:col-span-2 lg:col-span-3">
                                    <legend class="text-sm">Scheduled weekdays</legend>
                                    <div class="mt-2 flex flex-wrap gap-4">
                                        @foreach ([1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'] as $day => $label)
                                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="scheduled_weekdays[]" value="{{ $day }}" @checked(in_array($day, $shift->scheduled_weekdays ?? []))>{{ $label }}</label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                <div class="sm:col-span-2 lg:col-span-3"><button class="rounded-lg bg-hazri-700 px-4 py-2 text-sm font-semibold text-white">Save shift</button></div>
                            </form>
                        </details>
                    @endif
                </div>
            @empty
                <p class="p-5 text-sm text-slate-600">No shifts have been configured for your branches.</p>
            @endforelse
        </div>
        <div class="px-5 py-4">{{ $shifts->links() }}</div>
    </section>

    @if ($canManageShifts)
        <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="text-base font-semibold">Assign a shift</h2>
            <p class="mt-1 text-sm text-slate-600">Assignments are effective-dated and retained. An employee cannot have overlapping assignments.</p>
            <form method="POST" action="{{ route('shifts.assignments.store') }}" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @csrf
                <label class="text-sm font-medium text-slate-700">Employee ID<input name="employee_code" required maxlength="64" value="{{ old('employee_code') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <label class="text-sm font-medium text-slate-700">Shift
                    <select name="shift_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">
                        @foreach ($activeShifts as $shift)<option value="{{ $shift->id }}">{{ $shift->code }} · {{ $shift->branch->name }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm font-medium text-slate-700">Effective from<input name="effective_from" type="date" required value="{{ old('effective_from', today()->format('Y-m-d')) }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <label class="text-sm font-medium text-slate-700">Effective until <span class="font-normal text-slate-500">(optional)</span><input name="effective_until" type="date" value="{{ old('effective_until') }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <div class="sm:col-span-2 lg:col-span-4"><button class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Add assignment</button></div>
            </form>
        </section>
    @endif

    <section class="mb-8 overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 px-5 py-4 font-semibold">Shift assignment history</h2>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Employee</th><th class="px-5 py-3">Shift</th><th class="px-5 py-3">Effective dates</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($assignments as $assignment)
                        <tr>
                            <td class="px-5 py-3">{{ $assignment->employee->employee_code }} · {{ $assignment->employee->full_name }}</td>
                            <td class="px-5 py-3">{{ $assignment->shift->name }} · {{ $assignment->shift->branch->name }}</td>
                            <td class="px-5 py-3">
                                {{ $assignment->effective_from->format('Y-m-d') }} – {{ $assignment->effective_until?->format('Y-m-d') ?? ($assignment->cancelled_at ? 'Cancelled' : 'Ongoing') }}
                                @if ($canManageShifts && $assignment->effective_until === null && $assignment->cancelled_at === null)
                                    <form method="POST" action="{{ route('shifts.assignments.end', $assignment) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                        @csrf @method('PATCH')
                                        <label class="text-xs">End on <input type="date" name="effective_until" required min="{{ $assignment->effective_from->format('Y-m-d') }}" value="{{ today()->format('Y-m-d') }}" class="rounded border border-slate-300 px-2 py-1"></label>
                                        <button class="rounded border border-slate-300 px-2 py-1 text-xs">Save end date</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-5 py-4 text-slate-600">No shift assignments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4">{{ $assignments->links() }}</div>
    </section>

    @if ($canManagePolicy)
        <section class="mb-8 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="text-base font-semibold">Configure attendance status options</h2>
            <p class="mt-1 text-sm text-slate-600">No attendance categories are preselected. Configure labels approved for each branch; no late/absence calculation is performed.</p>
            <form method="POST" action="{{ route('attendance.status-options.store') }}" class="mt-5 grid gap-4 sm:grid-cols-3">
                @csrf
                <label class="text-sm font-medium text-slate-700">Branch<select name="branch_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">@foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></label>
                <label class="text-sm font-medium text-slate-700">Option code<input name="code" maxlength="32" required placeholder="e.g. PRESENT" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <label class="text-sm font-medium text-slate-700">Display label<input name="label" maxlength="64" required placeholder="Owner-defined category" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <div class="sm:col-span-3"><button class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Add status option</button></div>
            </form>
        </section>
    @endif

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 px-5 py-4 font-semibold">Attendance status options</h2>
        <div class="divide-y divide-slate-100">
            @forelse ($statusOptions as $option)
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                    <p class="text-sm"><span class="font-medium">{{ $option->label }}</span> <span class="text-slate-500">({{ $option->code }}) · {{ $option->branch->name }} · {{ $option->is_active ? 'Active' : 'Inactive' }}</span></p>
                    @if ($canManagePolicy)
                        <form method="POST" action="{{ route('attendance.status-options.update', $option) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $option->is_active ? 0 : 1 }}">
                            <button class="rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ $option->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="px-5 py-4 text-sm text-slate-600">No attendance status categories are configured. Authorized staff cannot record attendance until categories are configured for their branch.</p>
            @endforelse
        </div>
        <div class="px-5 py-4">{{ $statusOptions->links() }}</div>
    </section>
@endsection
