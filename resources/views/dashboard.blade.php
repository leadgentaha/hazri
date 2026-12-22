@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')
    @php
        $hour = (int) now()->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $actions = array_values(array_filter([
            ['label' => 'Mark attendance', 'route' => 'attendance.index', 'show' => $user->can('attendance.create')],
            ['label' => 'Add employee', 'route' => 'employees.create', 'show' => $user->can('employees.create')],
            ['label' => 'Run payroll', 'route' => 'payroll.index', 'show' => $user->can('payroll.create')],
            ['label' => 'Issue a letter', 'route' => 'letters.index', 'show' => $user->can('letters.issue')],
            ['label' => 'Find an employee', 'route' => 'employees.index', 'show' => $user->can('employees.view') && ! $user->can('employees.create')],
        ], fn ($action) => $action['show']));

        // Flatten the pending work into one short list, oldest first per kind.
        $waiting = collect();
        foreach (['attendance_submitted' => 'Review day', 'attendance_entered' => 'Submit day'] as $key => $verb) {
            foreach ($pending[$key] ?? [] as $row) {
                $day = \Carbon\CarbonImmutable::parse($row->work_date);
                $waiting->push(['title' => 'Attendance · '.$day->format('D j M'), 'meta' => $row->branch_name.' · '.$row->total.' '.str('record')->plural($row->total).($key === 'attendance_submitted' ? ' submitted' : ' entered'),
                    'href' => route('attendance.index', ['date' => $day->format('Y-m-d'), 'branch_id' => $row->branch_id]), 'action' => $verb, 'stamp' => $key === 'attendance_submitted' ? 'submitted' : 'entered']);
            }
        }
        foreach ($pending['leaves'] ?? [] as $leave) {
            $waiting->push(['title' => $leave->employee->full_name.' · '.($leave->leaveType?->name ?? 'Leave'), 'meta' => $leave->starts_on->format('j M').'–'.$leave->ends_on->format('j M').' · '.$leave->branch?->name,
                'href' => route('people-operations.index'), 'action' => 'Decide', 'stamp' => 'pending']);
        }
        foreach ($pending['advances'] ?? [] as $advance) {
            $waiting->push(['title' => $advance->employee->full_name.' · Advance '.$advance->currency_code.' '.number_format((float) $advance->requested_amount), 'meta' => 'Requested '.$advance->created_at->format('j M').' · '.$advance->branch?->name,
                'href' => route('people-operations.index'), 'action' => 'Decide', 'stamp' => 'pending']);
        }
        $payrollStep = ['draft' => 'Mark as reviewed', 'reviewed' => 'Approve', 'approved' => 'Finalize', 'finalized' => 'Record payment'];
        foreach ($pending['payroll'] ?? [] as $run) {
            $waiting->push(['title' => 'Payroll · '.$run->period_starts_on->format('F Y'), 'meta' => $run->branch?->name.' · '.$run->items_count.' '.str('employee')->plural($run->items_count),
                'href' => route('payroll.runs.show', $run), 'action' => $payrollStep[$run->status] ?? 'Open', 'stamp' => $run->status]);
        }
        foreach ($pending['budgets'] ?? [] as $budget) {
            $waiting->push(['title' => 'Hiring budget · '.($budget->designation?->name ?? $budget->department?->name ?? 'General'), 'meta' => $budget->branch?->name.' · '.$budget->currency_code.' '.number_format((float) $budget->requested_amount),
                'href' => route('hiring.index'), 'action' => 'Decide', 'stamp' => 'pending']);
        }
        $waitingTotal = $waiting->count();
        $kindOrder = ['present', 'late', 'other', 'leave', 'absent', 'empty'];
        $kindFallback = ['present' => 'Present', 'late' => 'Late', 'leave' => 'On leave', 'absent' => 'Absent', 'other' => 'Other status', 'empty' => 'Not marked'];
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold tracking-tight">{{ $greeting }}, {{ str($user->name)->before(' ') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ now()->format('l j F Y') }} · showing only the branches you can see</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($branches->count() > 1)
                    <form method="GET" action="{{ route('dashboard') }}" data-auto-submit>
                        <label for="dash-branch" class="sr-only">Filter branch</label>
                        <select id="dash-branch" name="branch_id" class="rounded-lg border-slate-300 text-sm">
                            <option value="">All branches ({{ $branches->count() }})</option>
                            @foreach ($branches as $b)
                                <option value="{{ $b->id }}" @selected($selectedBranchId === $b->id)>{{ $b->name }}</option>
                            @endforeach
                        </select>
                    </form>
                @endif
                @foreach (array_slice($actions, 0, 3) as $action)
                    <a href="{{ route($action['route']) }}" class="btn btn-quiet {{ $loop->first ? '' : 'max-sm:hidden' }}">{{ $action['label'] }}</a>
                @endforeach
                <a href="{{ route('dashboard.print', request()->only('branch_id')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @if ($waitingTotal > 0)
                    <a href="{{ route('approvals.index') }}" class="btn btn-primary">Open approvals <span class="tabular">({{ $waitingTotal }})</span></a>
                @endif
            </div>
        </div>

        {{-- Real-time KPI strip --}}
        @php
            $todayMarked = isset($todayTiles) ? collect($todayTiles)->sum(fn ($s) => ($s['counts']['present'] ?? 0) + ($s['counts']['late'] ?? 0) + ($s['counts']['other'] ?? 0) + ($s['counts']['leave'] ?? 0) + ($s['counts']['absent'] ?? 0)) : 0;
            $todayTotal = isset($todayTiles) ? collect($todayTiles)->sum(fn ($s) => count($s['tiles']) + $s['hidden']) : 0;
            $todayAttended = isset($todayTiles) ? collect($todayTiles)->sum(fn ($s) => ($s['counts']['present'] ?? 0) + ($s['counts']['late'] ?? 0) + ($s['counts']['other'] ?? 0)) : 0;
            $todayRate = $todayMarked > 0 ? round(($todayAttended / $todayMarked) * 100, 1) : 0;
        @endphp
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @isset($employeeCounts)
                <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <a href="{{ route('employees.index') }}" class="after:absolute after:inset-0 focus-visible:outline-none">Active workforce</a>
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($employeeCounts['active']) }}</dd>
                    <p class="mt-0.5 text-xs text-ink-soft">{{ number_format($employeeCounts['former']) }} former or archived</p>
                </div>
            @endisset
            @isset($todayTiles)
                <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <a href="{{ route('attendance.index') }}" class="after:absolute after:inset-0 focus-visible:outline-none">Today's attendance</a>
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular">{{ $todayMarked > 0 ? $todayRate.'%' : '—' }}</dd>
                    <p class="mt-0.5 text-xs text-ink-soft">{{ $todayMarked }} of {{ $todayTotal }} marked today</p>
                </div>
            @endisset
            @isset($monthAttendance)
                <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                        <a href="{{ route('attendance.reports.monthly') }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ now()->format('F') }} attendance</a>
                    </dt>
                    <dd class="mt-1 text-2xl font-bold tabular">{{ $monthAttendance['total'] > 0 ? $monthAttendance['attendance_rate'].'%' : '—' }}</dd>
                    <p class="mt-0.5 text-xs text-ink-soft">{{ $monthAttendance['punctuality_rate'] }}% punctual · {{ number_format($monthAttendance['late']) }} late</p>
                </div>
            @endisset
            <div class="relative rounded-xl border border-rule bg-white px-4 py-3 hover:border-slate-300">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                    <a href="{{ route('approvals.index') }}" class="after:absolute after:inset-0 focus-visible:outline-none">Waiting on you</a>
                </dt>
                <dd class="mt-1 text-2xl font-bold tabular {{ $waitingTotal > 0 ? 'text-saffron-800' : '' }}">{{ number_format($waitingTotal) }}</dd>
                <p class="mt-0.5 text-xs text-ink-soft">{{ $waitingTotal === 0 ? 'All queues clear' : 'Items needing action' }}</p>
            </div>
        </dl>

        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,6fr)_minmax(0,5fr)]">
            @if ($pending !== [])
                <section aria-labelledby="waiting-heading" class="rounded-xl border border-rule bg-white">
                    <div class="flex items-center justify-between gap-3 px-5 pt-4">
                        <h3 id="waiting-heading" class="flex items-center gap-2 font-bold">Waiting on you
                            <span class="rounded-full bg-saffron-50 px-2 text-xs font-bold leading-5 text-saffron-800 tabular">{{ $waitingTotal }}</span>
                        </h3>
                        @if ($waitingTotal > 6)<a href="{{ route('approvals.index') }}" class="text-sm font-semibold text-hazri-700 underline-offset-4 hover:underline">See all</a>@endif
                    </div>
                    <ul class="mt-2 divide-y divide-slate-100">
                        @forelse ($waiting->take(6) as $item)
                            <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-5 py-3">
                                <div class="min-w-0 basis-full sm:basis-0 sm:flex-1">
                                    <p class="font-semibold sm:truncate">{{ $item['title'] }}</p>
                                    <p class="text-sm text-slate-600 sm:truncate">{{ $item['meta'] }}</p>
                                </div>
                                <x-stamp :status="$item['stamp']" />
                                <a href="{{ $item['href'] }}" class="btn btn-quiet ml-auto py-1.5 sm:ml-0">{{ $item['action'] }}</a>
                            </li>
                        @empty
                            <li class="flex items-center gap-3 px-5 py-6 text-sm text-slate-600">
                                <span class="grid size-6 grid-cols-2 gap-[2px]" aria-hidden="true"><span class="tile tile-present"></span><span class="tile tile-present"></span><span class="tile tile-present"></span><span class="tile tile-present"></span></span>
                                Nothing is waiting on you. New requests and submitted days will appear here.
                            </li>
                        @endforelse
                    </ul>
                </section>
            @endif

            @isset($todayTiles)
                <section aria-labelledby="today-heading" class="max-lg:order-first rounded-xl border border-rule bg-white px-5 py-4 {{ $pending === [] ? 'lg:col-span-2' : '' }}">
                    <div class="flex items-center justify-between gap-3">
                        <h3 id="today-heading" class="font-bold">Today's attendance</h3>
                        @can('attendance.create')<a href="{{ route('attendance.index') }}" class="text-sm font-semibold text-hazri-700 underline-offset-4 hover:underline">Open register</a>@endcan
                    </div>
                    @forelse ($todayTiles as $strip)
                        <div class="mt-4">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                                <h4 class="font-semibold">{{ $strip['branch']->name }}</h4>
                                <p class="text-sm text-slate-600 tabular">
                                    {{ collect($kindOrder)->filter(fn ($kind) => ($strip['counts'][$kind] ?? 0) > 0)->map(fn ($kind) => $strip['counts'][$kind].' '.strtolower($strip['labels'][$kind] ?? $kindFallback[$kind]))->join(' · ') }}
                                </p>
                            </div>
                            <ul class="mt-2 grid grid-cols-[repeat(auto-fill,minmax(1.375rem,1fr))] gap-1" aria-label="{{ $strip['branch']->name }}: one tile per person">
                                @foreach ($strip['tiles'] as $tile)
                                    <li class="tile {{ $tile['kind'] === 'empty' ? '' : 'tile-'.$tile['kind'] }}" title="{{ $tile['name'] }} ({{ $tile['code'] }}): {{ $tile['label'] }}">
                                        <span class="sr-only">{{ $tile['name'] }}: {{ $tile['label'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            @if ($strip['hidden'] > 0)<p class="mt-1 text-xs text-slate-500">and {{ $strip['hidden'] }} more in the register</p>@endif
                        </div>
                    @empty
                        <p class="mt-3 text-sm text-slate-600">No active employees in your branches yet.</p>
                    @endforelse
                    @php $shownKinds = collect($todayTiles)->flatMap(fn ($strip) => array_keys($strip['counts']))->unique(); @endphp
                    @if ($shownKinds->isNotEmpty())
                        <ul class="mt-4 flex flex-wrap gap-x-4 gap-y-1 border-t border-slate-100 pt-3 text-xs text-slate-600" aria-label="Tile colours">
                            @foreach ($kindOrder as $kind)
                                @continue(! $shownKinds->contains($kind))
                                <li class="flex items-center gap-1.5"><span class="tile size-3 {{ $kind === 'empty' ? '' : 'tile-'.$kind }}"></span>{{ collect($todayTiles)->map(fn ($strip) => $strip['labels'][$kind] ?? null)->filter()->first() ?? $kindFallback[$kind] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endisset
        </div>

        @isset($weeklyTrend)
            <section aria-labelledby="trend-heading" class="rounded-xl border border-rule bg-white px-5 py-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 id="trend-heading" class="font-bold">Last 7 days attendance</h3>
                        <p class="text-xs text-ink-soft">Click any day to open its attendance register.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-xs text-ink-soft">
                        @if (collect($weeklyTrend)->sum('present') > 0)<span class="inline-flex items-center gap-1"><span class="tile size-2.5 tile-present" aria-hidden="true"></span>Present</span>@endif
                        @if (collect($weeklyTrend)->sum('late') > 0)<span class="inline-flex items-center gap-1"><span class="tile size-2.5 tile-late" aria-hidden="true"></span>Late</span>@endif
                        @if (collect($weeklyTrend)->sum('leave') > 0)<span class="inline-flex items-center gap-1"><span class="tile size-2.5 tile-leave" aria-hidden="true"></span>Leave</span>@endif
                        @if (collect($weeklyTrend)->sum('absent') > 0)<span class="inline-flex items-center gap-1"><span class="tile size-2.5 tile-absent" aria-hidden="true"></span>Absent</span>@endif
                        <a href="{{ route('attendance.reports.monthly', array_filter(['branch_id' => $selectedBranchId])) }}" class="ml-1 font-semibold text-hazri-700 underline-offset-4 hover:underline">Full analytics</a>
                    </div>
                </div>
                @php $maxTrend = max(1, collect($weeklyTrend)->max('total')); @endphp
                <div class="mt-4 grid grid-cols-7 gap-2 sm:gap-3">
                    @foreach ($weeklyTrend as $day)
                        @php $h = $day['total'] > 0 ? max(12, round(($day['total'] / $maxTrend) * 100)) : 4; @endphp
                        <a href="{{ route('attendance.index', array_filter(['date' => $day['date'], 'branch_id' => $selectedBranchId])) }}"
                            class="group flex flex-col items-center rounded-lg border border-transparent p-2 hover:border-rule hover:bg-slate-50"
                            title="{{ $day['day_num'] }}: {{ $day['present'] }} present, {{ $day['late'] }} late, {{ $day['leave'] }} leave, {{ $day['absent'] }} absent">
                            <div class="flex h-24 w-full items-end justify-center">
                                @if ($day['total'] > 0)
                                    <div class="flex w-6 flex-col-reverse overflow-hidden rounded-sm sm:w-8" style="height: {{ $h }}%">
                                        @if ($day['present'] > 0)<div class="bg-tile-present" style="height: {{ round(($day['present'] / $day['total']) * 100) }}%"></div>@endif
                                        @if ($day['late'] > 0)<div class="bg-tile-late" style="height: {{ round(($day['late'] / $day['total']) * 100) }}%"></div>@endif
                                        @if ($day['leave'] > 0)<div class="bg-tile-leave" style="height: {{ round(($day['leave'] / $day['total']) * 100) }}%"></div>@endif
                                        @if ($day['absent'] > 0)<div class="bg-tile-absent" style="height: {{ round(($day['absent'] / $day['total']) * 100) }}%"></div>@endif
                                    </div>
                                @else
                                    <div class="h-1 w-6 rounded-sm bg-tile-empty sm:w-8"></div>
                                @endif
                            </div>
                            <span class="mt-2 text-xs font-semibold text-ink">{{ $day['label'] }}</span>
                            <span class="text-[0.7rem] tabular text-ink-soft">{{ $day['total'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endisset

        @isset($todayAttendance)
            @if ($todayAttendance->isNotEmpty())
                <details class="rounded-xl border border-rule bg-white px-5 py-3">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">Today's records by status and workflow</summary>
                    <table class="mt-2 w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-200 text-slate-600"><th class="py-2 pr-4 font-medium">Status</th><th class="py-2 pr-4 font-medium">Workflow</th><th class="py-2 text-right font-medium">Records</th></tr></thead>
                        <tbody>
                            @foreach ($todayAttendance as $row)
                                <tr class="border-b border-slate-100"><td class="py-2 pr-4">{{ $row->status }}</td><td class="py-2 pr-4"><x-stamp :status="$row->workflow_state" /></td><td class="py-2 text-right">{{ number_format($row->total) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            @endif
        @endisset

        @isset($leaveThisWeek)
            <section class="grid gap-5 lg:grid-cols-2" aria-label="Time off">
                <div class="rounded-xl border border-rule bg-white px-5 py-4">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-bold">On leave in the next 7 days</h3>
                        <a href="{{ route('people-operations.calendar') }}" class="text-sm font-semibold text-hazri-700 underline-offset-4 hover:underline">Calendar</a>
                    </div>
                    <ul class="mt-2 divide-y divide-slate-100">
                        @forelse ($leaveThisWeek as $leave)
                            @php($onLeaveToday = $leave->starts_on->lte(today()) && $leave->ends_on->gte(today()))
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                <span><span class="font-semibold">{{ $leave->employee->full_name }}</span> <span class="text-slate-500">{{ $leave->employee->employee_code }} · {{ $leave->employee->branch->name }}</span></span>
                                <span class="flex items-center gap-2 text-slate-600">
                                    @if ($onLeaveToday)<span class="stamp stamp-waiting">Today</span>@endif
                                    {{ $leave->leaveType->name }} · {{ $leave->starts_on->format('j M') }}@if (! $leave->starts_on->eq($leave->ends_on))–{{ $leave->ends_on->format('j M') }}@endif
                                </span>
                            </li>
                        @empty
                            <li class="py-3 text-sm text-slate-500">No approved leave in the next 7 days.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="rounded-xl border border-rule bg-white px-5 py-4">
                    <h3 class="font-bold">Holidays in the next 30 days</h3>
                    <ul class="mt-2 divide-y divide-slate-100">
                        @forelse ($upcomingHolidays as $holiday)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                <span><span class="font-semibold">{{ $holiday->name }}</span> <span class="text-slate-500">{{ $holiday->branch->name }}</span></span>
                                <span class="text-slate-600 tabular">{{ $holiday->holiday_date->format('D j M') }}</span>
                            </li>
                        @empty
                            <li class="py-3 text-sm text-slate-500">No holidays in the next 30 days.</li>
                        @endforelse
                    </ul>
                </div>
            </section>
        @endisset

        @if (isset($employeeCounts) || isset($payrollStatuses) || isset($candidateStatuses))
            <section class="grid gap-5 lg:grid-cols-3" aria-label="Organisation overview">
                @isset($employeeCounts)
                    <div class="rounded-xl border border-rule bg-white px-5 py-4 lg:col-span-2">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="font-bold">People</h3>
                            <p class="text-sm text-slate-600"><span class="font-semibold text-ink tabular">{{ number_format($employeeCounts['active']) }}</span> Active employees · <span class="tabular">{{ number_format($employeeCounts['former']) }}</span> Former or archived employees</p>
                        </div>
                        <div class="mt-3 grid gap-x-8 sm:grid-cols-2">
                            <div>
                                <h4 class="text-xs font-semibold text-slate-500">By branch</h4>
                                <ul class="mt-1 divide-y divide-slate-100">
                                    @forelse ($branchDistribution as $branch)
                                        <li class="flex justify-between py-2 text-sm"><span>{{ $branch->label }}</span><span class="font-semibold tabular">{{ number_format($branch->total) }}</span></li>
                                    @empty
                                        <li class="py-2 text-sm text-slate-500">No visible employees.</li>
                                    @endforelse
                                </ul>
                            </div>
                            <div>
                                <h4 class="text-xs font-semibold text-slate-500">By department</h4>
                                <ul class="mt-1 divide-y divide-slate-100">
                                    @forelse ($departmentDistribution as $department)
                                        <li class="flex justify-between py-2 text-sm"><span>{{ $department->label }}</span><span class="font-semibold tabular">{{ number_format($department->total) }}</span></li>
                                    @empty
                                        <li class="py-2 text-sm text-slate-500">No visible employees.</li>
                                    @endforelse
                                </ul>
                            </div>
                        </div>
                    </div>
                @endisset
                <div class="space-y-5">
                    @isset($payrollStatuses)
                        <div class="rounded-xl border border-rule bg-white px-5 py-4">
                            <h3 class="font-bold">Payroll runs</h3>
                            <ul class="mt-2 space-y-2">
                                @forelse ($payrollStatuses as $status)
                                    <li class="flex items-center justify-between text-sm"><x-stamp :status="$status->status" /><span class="font-semibold tabular">{{ number_format($status->total) }}</span></li>
                                @empty
                                    <li class="text-sm text-slate-500">No payroll runs yet.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endisset
                    @isset($candidateStatuses)
                        <div class="rounded-xl border border-rule bg-white px-5 py-4">
                            <h3 class="font-bold">Candidate pipeline</h3>
                            <ul class="mt-2 space-y-2">
                                @forelse ($candidateStatuses as $candidateStatus)
                                    <li class="flex items-center justify-between text-sm"><x-stamp :status="$candidateStatus->status" /><span class="font-semibold tabular">{{ number_format($candidateStatus->total) }}</span></li>
                                @empty
                                    <li class="text-sm text-slate-500">No candidates yet.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endisset
                </div>
            </section>
        @endif
    </div>
@endsection
