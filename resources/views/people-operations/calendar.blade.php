@extends('layouts.app')

@section('title', 'Leave calendar')
@section('heading', 'Leave calendar')

@section('content')
    @php
        $query = fn ($month) => array_filter(['month' => $month->format('Y-m'), 'branch_id' => $selectedBranch]);
        $leadingBlanks = $month->dayOfWeekIso - 1;
    @endphp

    <section class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-7">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex items-center gap-2">
                <a href="{{ route('people-operations.calendar', $query($month->subMonth())) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" aria-label="Previous month">&larr;</a>
                <h2 class="min-w-40 text-center text-lg font-semibold">{{ $month->format('F Y') }}</h2>
                <a href="{{ route('people-operations.calendar', $query($month->addMonth())) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" aria-label="Next month">&rarr;</a>
            </div>
            <form method="GET" action="{{ route('people-operations.calendar') }}" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
                <div>
                    <label for="branch_id" class="block text-xs font-medium text-slate-600">Branch</label>
                    <select id="branch_id" name="branch_id" class="mt-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                        <option value="">All my branches</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) $selectedBranch === (string) $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-lg bg-hazri-700 px-4 py-2 text-sm font-semibold text-white hover:bg-hazri-800">Show</button>
                <a href="{{ route('people-operations.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Leave & advances</a>
            </form>
        </div>

        <ul class="mt-4 flex flex-wrap gap-4 text-xs text-slate-600" aria-label="Legend">
            <li class="flex items-center gap-1.5"><span class="size-3 rounded bg-hazri-100 ring-1 ring-hazri-600/40"></span>Approved leave</li>
            <li class="flex items-center gap-1.5"><span class="size-3 rounded border border-dashed border-amber-400 bg-amber-50"></span>Pending leave</li>
            <li class="flex items-center gap-1.5"><span class="size-3 rounded bg-sky-100 ring-1 ring-sky-300"></span>Holiday</li>
            <li class="flex items-center gap-1.5"><span class="size-3 rounded bg-slate-100 ring-1 ring-slate-300"></span>Weekly off</li>
        </ul>

        <div class="mt-4 hidden grid-cols-7 gap-px text-center text-xs font-medium text-slate-500 md:grid" aria-hidden="true">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)
                <div class="py-2">{{ $weekday }}</div>
            @endforeach
        </div>
        <ol class="grid grid-cols-1 gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 md:grid-cols-7">
            @for ($i = 0; $i < $leadingBlanks; $i++)
                <li class="hidden bg-slate-50 md:block" aria-hidden="true"></li>
            @endfor
            @foreach ($days as $day)
                @php($isToday = $day['date']->isToday())
                <li class="min-h-28 bg-white p-2 {{ $day['leaves']->isEmpty() && $day['holidays']->isEmpty() ? 'max-md:hidden' : '' }}">
                    <p class="text-xs font-semibold {{ $isToday ? 'inline-flex size-6 items-center justify-center rounded-full bg-hazri-700 text-white' : 'text-slate-700' }}">
                        <span class="md:hidden">{{ $day['date']->format('D') }}</span> {{ $day['date']->day }}
                    </p>
                    <ul class="mt-1 space-y-1">
                        @foreach ($day['holidays'] as $holiday)
                            <li class="truncate rounded px-1.5 py-0.5 text-xs {{ $holiday->category === 'weekly_off' ? 'bg-slate-100 text-slate-600' : 'bg-sky-100 text-sky-900' }}" title="{{ $holiday->name }} · {{ $holiday->branch?->name }}">
                                {{ $holiday->name }}@if (! $selectedBranch && $branches->count() > 1) <span class="opacity-70">· {{ $holiday->branch?->name }}</span>@endif
                            </li>
                        @endforeach
                        @foreach ($day['leaves'] as $leave)
                            <li class="truncate rounded px-1.5 py-0.5 text-xs {{ $leave->status === 'approved' ? 'bg-hazri-100 text-hazri-800' : 'border border-dashed border-amber-400 bg-amber-50 text-amber-900' }}"
                                title="{{ $leave->employee->full_name }} · {{ $leave->leaveType?->name }} · {{ ucfirst($leave->status) }}">
                                {{ $leave->employee->full_name }}
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ol>

        <h3 class="mt-6 font-semibold">This month's leave</h3>
        @if ($leaves->isEmpty())
            <p class="mt-2 text-sm text-slate-500">No approved or pending leave this month.</p>
        @else
            <ul class="mt-2 divide-y divide-slate-100 text-sm">
                @foreach ($leaves as $leave)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span><span class="font-medium">{{ $leave->employee->full_name }}</span> <span class="text-slate-500">({{ $leave->employee->employee_code }}, {{ $leave->branch?->name }})</span> · {{ $leave->leaveType?->name }}</span>
                        <span class="text-slate-600">{{ $leave->starts_on->format('j M') }}–{{ $leave->ends_on->format('j M') }} · {{ ucfirst($leave->status) }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection
