@extends('layouts.app')

@section('title', 'Attendance record')
@section('heading', 'Attendance record')

@section('content')
    <div class="space-y-5">
        <div>
            <a href="{{ route('attendance.index', ['date' => $record->work_date->format('Y-m-d')]) }}" class="text-sm font-medium text-hazri-800 hover:text-ink">← Back to daily attendance</a>
        </div>

        @if (session('status'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><ul class="list-inside list-disc space-y-1">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <section class="rounded-xl border border-rule bg-white p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold">{{ $record->employee->employee_code }} · {{ $record->employee->full_name }}</h2>
                    <p class="mt-0.5 text-sm text-ink-soft">{{ $record->employee->branch->name }} · {{ $record->employee->department?->name ?? 'No department' }} · {{ $record->shift->name }} · {{ $record->work_date->format('j M Y') }}</p>
                </div>
                <x-stamp :status="$record->workflow_state" />
            </div>
            <dl class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div><dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Status</dt><dd class="mt-1 font-medium">{{ $record->statusOption->label }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Entered by</dt><dd class="mt-1">{{ $record->enteredBy?->name ?? 'Former user' }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Check-in / check-out</dt><dd class="mt-1 tabular">{{ $record->check_in ? substr($record->check_in, 0, 5) : 'Not entered' }} / {{ $record->check_out ? substr($record->check_out, 0, 5) : 'Not entered' }}</dd></div>
                <div><dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Last reviewed</dt><dd class="mt-1">{{ $record->reviewedBy?->name ?? 'Not reviewed' }}{{ $record->reviewed_at ? ' · '.$record->reviewed_at->format('j M Y H:i') : '' }}</dd></div>
                <div class="sm:col-span-2 lg:col-span-4"><dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Note</dt><dd class="mt-1 whitespace-pre-wrap text-sm">{{ $record->note ?: 'No note' }}</dd></div>
            </dl>
        </section>

        @if ($canUpdate)
            <section class="rounded-xl border border-rule bg-white p-5 sm:p-6">
                <h2 class="font-semibold">Manual adjustment</h2>
                <p class="mt-0.5 text-sm text-ink-soft">A reason is required and previous values are retained in encrypted history.</p>
                <form method="POST" action="{{ route('attendance.update', $record) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf @method('PUT')
                    <label class="text-sm font-medium">Attendance status
                        <select name="status_option_id" required class="mt-1 block w-full text-sm">@foreach ($statuses as $option)<option value="{{ $option->id }}" @selected($record->status_option_id === $option->id)>{{ $option->label }}{{ $option->is_active ? '' : ' (inactive)' }}</option>@endforeach</select>
                    </label>
                    <label class="text-sm font-medium">Correction reason
                        <input name="correction_reason" required maxlength="2000" class="mt-1 block w-full text-sm" placeholder="Reason for manual adjustment">
                    </label>
                    <label class="text-sm font-medium">Check-in<input name="check_in" type="time" value="{{ $record->check_in ? substr($record->check_in, 0, 5) : '' }}" class="mt-1 block w-full text-sm"></label>
                    <label class="text-sm font-medium">Check-out<input name="check_out" type="time" value="{{ $record->check_out ? substr($record->check_out, 0, 5) : '' }}" class="mt-1 block w-full text-sm"></label>
                    <label class="text-sm font-medium sm:col-span-2">Note<textarea name="note" rows="2" maxlength="5000" class="mt-1 block w-full text-sm">{{ $record->note }}</textarea></label>
                    <div class="sm:col-span-2"><button class="btn btn-primary">Save correction</button></div>
                </form>
            </section>
        @endif

        <div class="flex flex-wrap gap-3">
            @if ($canSubmit)
                <form method="POST" action="{{ route('attendance.submit', $record) }}">@csrf<button class="btn btn-primary">Submit for review</button></form>
            @endif
            @if ($canReview && $record->workflow_state === 'submitted')
                <form method="POST" action="{{ route('attendance.review', $record) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-4">
                    @csrf
                    <label class="text-sm font-medium">Decision<select name="decision" class="mt-1 block text-sm"><option value="reviewed">Approve / mark reviewed</option><option value="returned">Return for correction</option></select></label>
                    <label class="text-sm font-medium">Reason <span class="font-normal text-ink-soft">(required when returning)</span><input name="reason" maxlength="2000" class="mt-1 block text-sm"></label>
                    <button class="btn btn-primary">Save review</button>
                </form>
            @elseif ($canReview && $record->workflow_state === 'reviewed')
                <form method="POST" action="{{ route('attendance.reopen', $record) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-4">
                    @csrf
                    <label class="text-sm font-medium">Reopen reason<input name="reason" required maxlength="2000" class="mt-1 block text-sm"></label>
                    <button class="btn btn-quiet border-amber-300 bg-amber-50 text-amber-900">Reopen for recheck</button>
                </form>
            @endif
        </div>

        <section class="overflow-hidden rounded-xl border border-rule bg-white">
            <h2 class="border-b border-rule px-5 py-4 font-semibold">Review and correction history</h2>
            <ol class="divide-y divide-rule">
                @foreach ($record->versions as $version)
                    @php($optId = $version->snapshot['status_option_id'] ?? null)
                    <li class="px-5 py-4">
                        <div class="flex flex-wrap justify-between gap-2">
                            <p class="font-semibold">{{ ucfirst($version->action) }}</p>
                            <time class="text-xs text-ink-soft">{{ $version->created_at->format('j M Y H:i') }}</time>
                        </div>
                        <p class="mt-1 text-xs text-ink-soft">By {{ $version->actor?->name ?? 'Former user' }} · workflow before action: {{ ucfirst($version->snapshot['workflow_state']) }}</p>
                        <p class="mt-1 text-sm text-ink">
                            Status: {{ $statusLabels[$optId] ?? ('Option #'.$optId) }}
                            · Times: {{ $version->snapshot['check_in'] ? substr($version->snapshot['check_in'], 0, 5) : '—' }} / {{ $version->snapshot['check_out'] ? substr($version->snapshot['check_out'], 0, 5) : '—' }}
                        </p>
                        @if (! empty($version->snapshot['reason']))
                            <p class="mt-1 rounded-lg bg-slate-50 px-3 py-1.5 text-xs text-ink">Reason: {{ $version->snapshot['reason'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
@endsection
