@extends('layouts.app')

@section('title', 'Attendance record')
@section('heading', 'Attendance record')

@section('content')
    <div class="mb-6">
        <a href="{{ route('attendance.index', ['date' => $record->work_date->format('Y-m-d')]) }}" class="text-sm font-medium text-hazri-800 hover:text-ink">← Back to daily attendance</a>
    </div>
    @if (session('status'))
        <div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">{{ $record->employee->employee_code }} · {{ $record->employee->full_name }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $record->employee->branch->name }} · {{ $record->employee->department?->name ?? 'No department' }} · {{ $record->shift->name }} · {{ $record->work_date->format('M j, Y') }}</p>
            </div>
            <span class="rounded-full bg-hazri-50 px-3 py-1.5 text-sm font-medium text-hazri-800">{{ ucfirst($record->workflow_state) }}</span>
        </div>
        <dl class="mt-5 grid gap-4 sm:grid-cols-2">
            <div><dt class="text-xs uppercase tracking-wide text-slate-500">Manual status</dt><dd class="mt-1 font-medium">{{ $record->statusOption->label }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-slate-500">Entered by</dt><dd class="mt-1">{{ $record->enteredBy?->name ?? 'Former user' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-slate-500">Check-in / check-out</dt><dd class="mt-1">{{ $record->check_in ? substr($record->check_in, 0, 5) : 'Not entered' }} / {{ $record->check_out ? substr($record->check_out, 0, 5) : 'Not entered' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-slate-500">Last reviewed</dt><dd class="mt-1">{{ $record->reviewedBy?->name ?? 'Not reviewed' }}{{ $record->reviewed_at ? ' · '.$record->reviewed_at->format('M j, Y H:i') : '' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-xs uppercase tracking-wide text-slate-500">Note</dt><dd class="mt-1 whitespace-pre-wrap">{{ $record->note ?: 'No note' }}</dd></div>
        </dl>
    </section>

    @if ($canUpdate)
        <section class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
            <h2 class="font-semibold">Correct manual entry</h2>
            <p class="mt-1 text-sm text-slate-600">A correction reason is required and the previous values are retained in encrypted history.</p>
            <form method="POST" action="{{ route('attendance.update', $record) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf @method('PUT')
                <label class="text-sm font-medium text-slate-700">Attendance status<select name="status_option_id" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5">@foreach ($statuses as $option)<option value="{{ $option->id }}" @selected($record->status_option_id === $option->id)>{{ $option->label }}{{ $option->is_active ? '' : ' (inactive)' }}</option>@endforeach</select></label>
                <label class="text-sm font-medium text-slate-700">Correction reason<input name="correction_reason" required maxlength="2000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <label class="text-sm font-medium text-slate-700">Check-in<input name="check_in" type="time" value="{{ $record->check_in ? substr($record->check_in, 0, 5) : '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <label class="text-sm font-medium text-slate-700">Check-out<input name="check_out" type="time" value="{{ $record->check_out ? substr($record->check_out, 0, 5) : '' }}" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <label class="text-sm font-medium text-slate-700 sm:col-span-2">Note<textarea name="note" rows="2" maxlength="5000" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2.5">{{ $record->note }}</textarea></label>
                <div class="sm:col-span-2"><button class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Save correction</button></div>
            </form>
        </section>
    @endif

    <div class="mb-6 flex flex-wrap gap-3">
        @if ($canSubmit)
            <form method="POST" action="{{ route('attendance.submit', $record) }}">@csrf<button class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Submit for review</button></form>
        @endif
        @if ($canReview && $record->workflow_state === 'submitted')
            <form method="POST" action="{{ route('attendance.review', $record) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
                @csrf
                <label class="text-sm font-medium">Decision<select name="decision" class="mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2.5"><option value="reviewed">Approve / mark reviewed</option><option value="returned">Return for correction</option></select></label>
                <label class="text-sm font-medium">Reason <span class="font-normal text-slate-500">(required when returning)</span><input name="reason" maxlength="2000" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <button class="rounded-lg bg-hazri-700 px-4 py-2.5 text-sm font-semibold text-white">Save review</button>
            </form>
        @elseif ($canReview && $record->workflow_state === 'reviewed')
            <form method="POST" action="{{ route('attendance.reopen', $record) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
                @csrf
                <label class="text-sm font-medium">Reopen reason<input name="reason" required maxlength="2000" class="mt-1 block rounded-lg border border-slate-300 px-3 py-2.5"></label>
                <button class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-2.5 text-sm font-semibold text-amber-900">Reopen for recheck</button>
            </form>
        @endif
    </div>

    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
        <h2 class="border-b border-slate-100 px-5 py-4 font-semibold">Review and correction history</h2>
        <ol class="divide-y divide-slate-100">
            @foreach ($record->versions as $version)
                <li class="p-5">
                    <div class="flex flex-wrap justify-between gap-2"><p class="font-medium">{{ ucfirst($version->action) }}</p><time class="text-sm text-slate-500">{{ $version->created_at->format('M j, Y H:i') }}</time></div>
                    <p class="mt-1 text-sm text-slate-600">By {{ $version->actor?->name ?? 'Former user' }} · workflow state before action: {{ ucfirst($version->snapshot['workflow_state']) }}</p>
                    <p class="mt-1 text-sm text-slate-600">Status option ID: {{ $version->snapshot['status_option_id'] }} · Check-in/out: {{ $version->snapshot['check_in'] ?: '—' }} / {{ $version->snapshot['check_out'] ?: '—' }}</p>
                    @if (! empty($version->snapshot['reason']))<p class="mt-1 text-sm text-slate-700">Reason: {{ $version->snapshot['reason'] }}</p>@endif
                </li>
            @endforeach
        </ol>
    </section>
@endsection
