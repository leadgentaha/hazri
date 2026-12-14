@extends('layouts.app')

@section('title', 'Attendance')
@section('heading', 'Attendance')

@section('content')
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p class="max-w-3xl text-sm text-slate-600">Pick a date to see who is scheduled. Use <strong>Mark all present</strong>, then change the few who were absent, late or on leave.</p>
        <a href="{{ route('attendance.reports.monthly') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-white">Monthly report</a>
    </div>

    <form method="GET" action="{{ route('attendance.index') }}" class="mb-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-6">
        <label class="text-sm font-medium text-slate-700">Work date<input type="date" name="date" value="{{ $date }}" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
        <label class="text-sm font-medium text-slate-700">Branch<select name="branch_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">All assigned branches</option>@foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
        <label class="text-sm font-medium text-slate-700">Department<select name="department_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">All departments</option>@foreach ($departments as $department)<option value="{{ $department->id }}" @selected(($filters['department_id'] ?? '') == $department->id)>{{ $department->branch->name }} · {{ $department->name }}</option>@endforeach</select></label>
        <label class="text-sm font-medium text-slate-700">Shift<select name="shift_id" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="">All shifts</option>@foreach ($shifts as $shift)<option value="{{ $shift->id }}" @selected(($filters['shift_id'] ?? '') == $shift->id)>{{ $shift->branch->name }} · {{ $shift->code }} · {{ $shift->name }}</option>@endforeach</select></label>
        <label class="text-sm font-medium text-slate-700">Employee record ID<input name="employee_id" type="number" min="1" value="{{ $filters['employee_id'] ?? '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
        <div class="flex items-end"><button class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Filter</button></div>
    </form>

    <section class="mb-7 overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <h2 class="font-semibold">Attendance records · {{ \Illuminate\Support\Carbon::parse($date)->format('M j, Y') }}</h2>
            <div class="flex flex-wrap gap-2">
                @if ($enteredCount > 0 && auth()->user()->can('attendance.submit'))
                    <form method="POST" action="{{ route('attendance.bulk', 'submit') }}" data-confirm="Submit all {{ $enteredCount }} entered record(s) shown for review?">@csrf<input type="hidden" name="date" value="{{ $date }}">@foreach (['branch_id', 'department_id', 'employee_id', 'shift_id'] as $key)@if (! empty($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif @endforeach<button class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium">Submit all {{ $enteredCount }} entered</button></form>
                @endif
                @if ($submittedCount > 0 && auth()->user()->can('attendance.review'))
                    <form method="POST" action="{{ route('attendance.bulk', 'review') }}" data-confirm="Mark all {{ $submittedCount }} submitted record(s) shown as reviewed? Check them first; reviewed records need a reopen to change.">@csrf<input type="hidden" name="date" value="{{ $date }}">@foreach (['branch_id', 'department_id', 'employee_id', 'shift_id'] as $key)@if (! empty($filters[$key]))<input type="hidden" name="{{ $key }}" value="{{ $filters[$key] }}">@endif @endforeach<button class="rounded-lg bg-hazri-700 px-3 py-2 text-sm font-semibold text-white">Mark all {{ $submittedCount }} submitted as reviewed</button></form>
                @endif
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-5 py-3">Employee</th><th class="px-5 py-3">Branch</th><th class="px-5 py-3">Shift</th><th class="px-5 py-3">Manual status</th><th class="px-5 py-3">Times</th><th class="px-5 py-3">Workflow</th><th class="px-5 py-3">Record</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($records as $record)
                        <tr>
                            <td class="px-5 py-3"><span class="font-medium">{{ $record->employee->employee_code }}</span><br>{{ $record->employee->full_name }}</td>
                            <td class="px-5 py-3">{{ $record->employee->branch->name }}</td>
                            <td class="px-5 py-3">{{ $record->shift->name }}</td>
                            @php
                                $statusCode = strtolower((string) $record->statusOption->code);
                            @endphp
                            <td class="px-5 py-3"><span class="inline-flex items-center gap-2"><span class="tile size-3.5 {{ str_contains($statusCode, 'leave') ? 'tile-leave' : (str_contains($statusCode, 'absent') ? 'tile-absent' : ($statusCode === 'present' ? 'tile-present' : 'tile-other')) }}" aria-hidden="true"></span>{{ $record->statusOption->label }}</span></td>
                            <td class="px-5 py-3">{{ $record->check_in ? substr($record->check_in, 0, 5) : '—' }} / {{ $record->check_out ? substr($record->check_out, 0, 5) : '—' }}</td>
                            <td class="px-5 py-3"><x-stamp :status="$record->workflow_state" /></td>
                            <td class="px-5 py-3"><a class="font-medium text-hazri-800 underline" href="{{ route('attendance.show', $record) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-5 text-slate-600">No manual attendance records for these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-4">{{ $records->links() }}</div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        @php
            $unmarkedOnPage = $unmarkedAssignments->getCollection()->filter(
                fn ($assignment) => ! $assignment->employee->attendanceRecords->contains(fn ($item) => $item->shift_id == $assignment->shift_id)
            );
        @endphp
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="font-semibold">Not marked yet</h2>
                <p class="mt-1 max-w-2xl text-sm text-slate-600">Employees scheduled on this date with no entry. Payroll counts a day left unmarked as an off day, so mark everyone who came in.</p>
            </div>
            @if ($canCreate && $unmarkedOnPage->isNotEmpty())
                <form method="POST" action="{{ route('attendance.present.store') }}" data-confirm="Mark {{ $unmarkedOnPage->count() }} employee(s) present for {{ \Illuminate\Support\Carbon::parse($date)->format('j M Y') }}?">
                    @csrf
                    <input type="hidden" name="work_date" value="{{ $date }}">
                    @foreach ($unmarkedOnPage as $assignment)
                        <input type="hidden" name="entries[]" value="{{ $assignment->employee_id }}:{{ $assignment->shift_id }}">
                    @endforeach
                    <button class="btn btn-primary">Mark all {{ $unmarkedOnPage->count() }} present</button>
                </form>
            @endif
        </div>
        <div class="divide-y divide-slate-100">
            @forelse ($unmarkedAssignments as $assignment)
                @php
                    $existingRecord = $assignment->employee->attendanceRecords->first(fn ($item) => $item->shift_id == $assignment->shift_id);
                    $branchStatuses = $statusOptions->where('branch_id', $assignment->employee->branch_id);
                @endphp
                <div class="p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-medium">{{ $assignment->employee->employee_code }} · {{ $assignment->employee->full_name }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ $assignment->shift->code }} · {{ $assignment->shift->name }}</p>
                        </div>
                        @if ($existingRecord)
                            <a href="{{ route('attendance.show', $existingRecord) }}" class="text-sm font-medium text-hazri-800 underline">Attendance already recorded</a>
                        @else
                            <span class="rounded-full bg-saffron-50 px-3 py-1 text-xs font-medium text-saffron-800">Not marked</span>
                        @endif
                    </div>
                    @if (! $existingRecord && $canCreate)
                        @if ($branchStatuses->isNotEmpty())
                            <form method="POST" action="{{ route('attendance.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                                @csrf
                                <input type="hidden" name="employee_id" value="{{ $assignment->employee_id }}">
                                <input type="hidden" name="shift_id" value="{{ $assignment->shift_id }}">
                                <input type="hidden" name="work_date" value="{{ $date }}">
                                <label class="text-sm font-medium text-slate-700">Attendance status
                                    <select name="status_option_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">@foreach ($branchStatuses as $option)<option value="{{ $option->id }}" @selected(strtolower($option->code) === 'present')>{{ $option->label }}</option>@endforeach</select>
                                </label>
                                <label class="text-sm font-medium text-slate-700">Check-in <span class="font-normal text-slate-500">(optional)</span><input name="check_in" type="time" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="text-sm font-medium text-slate-700">Check-out <span class="font-normal text-slate-500">(optional)</span><input name="check_out" type="time" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <label class="text-sm font-medium text-slate-700">Note <span class="font-normal text-slate-500">(optional)</span><input name="note" maxlength="5000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                                <div class="flex items-end"><button class="w-full rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Record attendance</button></div>
                            </form>
                        @else
                            <p class="mt-3 text-sm text-amber-800">No attendance categories are configured for this branch. Ask an authorized administrator to configure them.</p>
                        @endif
                    @endif
                </div>
            @empty
                <p class="px-5 py-5 text-sm text-slate-600">Nobody is scheduled on this date. Assign shifts under Shifts to build the daily roster.</p>
            @endforelse
        </div>
        <div class="px-5 py-4">{{ $unmarkedAssignments->links() }}</div>
    </section>
@endsection
