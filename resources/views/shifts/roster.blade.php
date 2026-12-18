@extends('layouts.app')

@section('title', 'Weekly roster')
@section('heading', 'Shifts & schedules')

@section('content')
    @php
        $prevWeek = $weekStart->subWeek()->format('Y-m-d');
        $nextWeek = $weekStart->addWeek()->format('Y-m-d');
        $thisWeek = \Carbon\CarbonImmutable::today()->startOfWeek(\Carbon\CarbonImmutable::MONDAY)->format('Y-m-d');
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('shifts.partials.tabs', ['current' => 'roster'])
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('shifts.roster', array_filter([...request()->except('week'), 'week' => $prevWeek])) }}" class="btn btn-quiet">← Prev week</a>
                @if ($filters['week'] !== $thisWeek)
                    <a href="{{ route('shifts.roster', array_filter([...request()->except('week'), 'week' => $thisWeek])) }}" class="btn btn-quiet">This week</a>
                @endif
                <a href="{{ route('shifts.roster', array_filter([...request()->except('week'), 'week' => $nextWeek])) }}" class="btn btn-quiet">Next week →</a>
                @if ($canManageShifts)
                    <a href="{{ route('shifts.assignments') }}" class="btn btn-primary">Manage assignments</a>
                @endif
            </div>
        </div>

        <form method="GET" action="{{ route('shifts.roster') }}" data-auto-submit class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rule bg-white p-3">
            <input type="hidden" name="week" value="{{ $filters['week'] }}">
            <div class="text-sm font-semibold text-ink">
                {{ $weekStart->format('j M') }} – {{ $weekEnd->format('j M Y') }}
                <span class="ml-2 font-normal text-ink-soft">
                    · {{ $rosterRows->count() }} active {{ $rosterRows->count() === 1 ? 'shift' : 'shifts' }}
                    · {{ $unassignedCount }} unassigned {{ $unassignedCount === 1 ? 'employee' : 'employees' }}
                </span>
            </div>
            <div class="flex flex-wrap gap-2">
                <select name="branch_id" aria-label="Branch" class="text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected($filters['branch_id'] === $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
                @if ($departments->isNotEmpty())
                    <select name="department_id" aria-label="Department" class="max-w-52 text-sm">
                        <option value="">All departments</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected($filters['department_id'] === $department->id)>{{ $department->name }} · {{ $department->branch->name }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($rosterRows->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                <p class="font-semibold">No active shifts to display.</p>
                <p class="mx-auto mt-1 max-w-md text-sm text-ink-soft">Create or reactivate a shift to see weekly coverage across Monday–Sunday.</p>
                <a href="{{ route('shifts.index') }}" class="btn btn-primary mt-4">Go to shifts</a>
            </div>
        @else
            <div class="overflow-x-auto rounded-xl border border-rule bg-white">
                <table class="w-full min-w-[46rem] text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Shift</th>
                            @foreach ($weekDays as $day)
                                <th scope="col" class="px-3 py-2.5 text-center {{ $day->isToday() ? 'bg-hazri-50 text-hazri-800' : '' }}">
                                    <span class="block">{{ $day->format('D') }}</span>
                                    <span class="block text-[11px] font-normal tabular">{{ $day->format('j M') }}</span>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($rosterRows as $row)
                            @php($shift = $row['shift'])
                            <tr class="hover:bg-hazri-50/40">
                                <td class="px-4 py-3">
                                    <a href="{{ route('shifts.assignments', ['shift_id' => $shift->id, 'state' => 'active']) }}" class="font-semibold text-ink hover:text-hazri-800 hover:underline">
                                        {{ $shift->name }}
                                    </a>
                                    <span class="ml-1 text-xs text-ink-soft">({{ $shift->code }})</span>
                                    <p class="mt-0.5 text-xs text-ink-soft tabular">{{ $shift->timingLabel() }} · {{ $shift->branch->name }}</p>
                                </td>
                                @foreach ($row['days'] as $cell)
                                    <td class="px-3 py-3 text-center align-top">
                                        @if ($cell['scheduled'] === false)
                                            <span class="inline-block rounded px-2 py-1 text-xs text-slate-400" title="Not a scheduled working day">Off</span>
                                        @elseif ($cell['count'] === 0)
                                            <span class="inline-block rounded bg-slate-100 px-2 py-1 text-xs font-medium tabular text-ink-soft" title="No employees assigned">0</span>
                                        @else
                                            <details class="inline-block text-left">
                                                <summary class="cursor-pointer list-none rounded bg-hazri-50 px-2.5 py-1 text-center text-xs font-bold tabular text-hazri-800 hover:bg-hazri-100"
                                                    title="{{ implode(', ', $cell['employees']) }}">
                                                    {{ $cell['count'] }}
                                                </summary>
                                                <ul class="mt-1.5 space-y-0.5 text-[11px] text-ink-soft">
                                                    @foreach ($cell['employees'] as $emp)
                                                        <li class="whitespace-nowrap">{{ $emp }}</li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-rule bg-slate-50 text-xs font-semibold text-ink">
                        <tr>
                            <td class="px-4 py-2.5">Total scheduled coverage</td>
                            @foreach ($dailyTotals as $total)
                                <td class="px-3 py-2.5 text-center tabular">{{ $total }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>
@endsection
