@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')
    <div class="space-y-6">
        @php
            $hour = (int) now()->format('G');
            $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
            $actions = array_values(array_filter([
                ['label' => 'Mark attendance', 'hint' => 'Enter today\'s register', 'route' => 'attendance.index', 'show' => $user->can('attendance.create'),
                    'icon' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 9.5h17M8 3v4M16 3v4M8.5 15l2.2 2.2L15.5 13"/>'],
                ['label' => 'Add employee', 'hint' => 'New joiner profile', 'route' => 'employees.create', 'show' => $user->can('employees.create'),
                    'icon' => '<circle cx="10" cy="8" r="3.5"/><path d="M4 20v-1a6 6 0 0 1 9-5.2M18 14v6M15 17h6"/>'],
                ['label' => 'Leave requests', 'hint' => 'Approve or record leave', 'route' => 'people-operations.index', 'show' => $user->can('leaves.view'),
                    'icon' => '<path d="M4 20.5h16M6 20.5V11l6-4.5 6 4.5v9.5"/><path d="M10 20.5v-5h4v5"/>'],
                ['label' => 'Run payroll', 'hint' => 'Calculate this month', 'route' => 'payroll.index', 'show' => $user->can('payroll.create'),
                    'icon' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/>'],
                ['label' => 'Issue a letter', 'hint' => 'Offer, experience, salary', 'route' => 'letters.index', 'show' => $user->can('letters.issue'),
                    'icon' => '<path d="M6 3.5h7l4 4V20a.5.5 0 0 1-.5.5h-10A.5.5 0 0 1 6 20z"/><path d="M12 3.5V8h4M8.5 12h6M8.5 15.5h6"/>'],
                ['label' => 'Find an employee', 'hint' => 'Search the directory', 'route' => 'employees.index', 'show' => $user->can('employees.view') && ! $user->can('employees.create'),
                    'icon' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2"/>'],
            ], fn ($action) => $action['show']));
            $waiting = array_values(array_filter([
                isset($pendingLeaves) && $pendingLeaves > 0 ? ['count' => $pendingLeaves, 'label' => 'leave '.str('request')->plural($pendingLeaves).' to review', 'route' => 'people-operations.index'] : null,
                isset($pendingAdvances) && $pendingAdvances > 0 ? ['count' => $pendingAdvances, 'label' => 'advance '.str('request')->plural($pendingAdvances).' to review', 'route' => 'people-operations.index'] : null,
                isset($pendingHiringBudgets) && $pendingHiringBudgets > 0 ? ['count' => $pendingHiringBudgets, 'label' => 'hiring '.str('budget')->plural($pendingHiringBudgets).' to approve', 'route' => 'hiring.index'] : null,
            ]));
        @endphp

        <section aria-labelledby="greeting" class="overflow-hidden rounded-2xl bg-ink text-white">
            <div class="flex flex-wrap items-end justify-between gap-4 px-6 pt-6 sm:px-8">
                <div>
                    <h2 id="greeting" class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ $greeting }}, {{ str($user->name)->before(' ') }}</h2>
                    <p class="mt-1 text-sm text-[#b7cbc6]">{{ now()->format('l, j F') }}. Figures below cover only the branches you can see.</p>
                </div>
            </div>
            @if ($actions !== [])
                <ul class="mt-6 grid gap-px bg-white/10 sm:grid-cols-2 {{ [1 => 'lg:grid-cols-1', 2 => 'lg:grid-cols-2', 3 => 'lg:grid-cols-3', 4 => 'lg:grid-cols-4'][count($actions)] ?? 'lg:grid-cols-5' }}">
                    @foreach ($actions as $action)
                        <li class="bg-ink">
                            <a href="{{ route($action['route']) }}" class="flex h-full items-center gap-3 px-6 py-4 transition hover:bg-white/5 sm:px-8 lg:px-6">
                                <svg aria-hidden="true" class="size-6 shrink-0 text-[#7fd1bb]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $action['icon'] !!}</svg>
                                <span>
                                    <span class="block text-sm font-semibold">{{ $action['label'] }}</span>
                                    <span class="block text-xs text-[#9db8b1]">{{ $action['hint'] }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($waiting !== [])
            <section aria-label="Waiting for you" class="rounded-xl border border-saffron-500/40 bg-saffron-50 px-5 py-4">
                <h2 class="text-sm font-semibold text-saffron-800">Waiting for you</h2>
                <ul class="mt-2 flex flex-wrap gap-x-6 gap-y-2">
                    @foreach ($waiting as $item)
                        <li>
                            <a href="{{ route($item['route']) }}" class="inline-flex items-baseline gap-2 text-sm text-ink underline-offset-4 hover:underline">
                                <span class="text-xl font-semibold tabular text-saffron-800">{{ number_format($item['count']) }}</span>{{ $item['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @isset($employeeCounts)
            <section aria-label="Employee overview">
                <div class="grid gap-4 sm:grid-cols-2">
                    <article class="rounded-xl border border-rule bg-white p-5">
                        <p class="text-sm text-slate-600">Active employees</p>
                        <p class="mt-2 text-3xl font-semibold">{{ number_format($employeeCounts['active']) }}</p>
                    </article>
                    <article class="rounded-xl border border-rule bg-white p-5">
                        <p class="text-sm text-slate-600">Former or archived employees</p>
                        <p class="mt-2 text-3xl font-semibold">{{ number_format($employeeCounts['former']) }}</p>
                    </article>
                </div>
                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <article class="rounded-xl border border-rule bg-white p-5">
                        <h3 class="font-semibold">Employee distribution by branch</h3>
                        <ul class="mt-3 divide-y divide-slate-100">
                            @forelse ($branchDistribution as $branch)
                                <li class="flex justify-between py-2 text-sm"><span>{{ $branch->label }}</span><span class="font-medium">{{ number_format($branch->total) }}</span></li>
                            @empty
                                <li class="py-2 text-sm text-slate-500">No visible employees.</li>
                            @endforelse
                        </ul>
                    </article>
                    <article class="rounded-xl border border-rule bg-white p-5">
                        <h3 class="font-semibold">Employee distribution by department</h3>
                        <ul class="mt-3 divide-y divide-slate-100">
                            @forelse ($departmentDistribution as $department)
                                <li class="flex justify-between py-2 text-sm"><span>{{ $department->label }}</span><span class="font-medium">{{ number_format($department->total) }}</span></li>
                            @empty
                                <li class="py-2 text-sm text-slate-500">No visible employees.</li>
                            @endforelse
                        </ul>
                    </article>
                </div>
            </section>
        @endisset

        @isset($todayAttendance)
            <section class="rounded-xl border border-rule bg-white p-5">
                <h3 class="font-semibold">Today's recorded attendance</h3>
                <p class="mt-1 text-sm text-slate-600">Counts include entered records only; unmarked employees are not counted as absent.</p>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead><tr class="border-b border-slate-200 text-slate-600"><th class="py-2 pr-4 font-medium">Configured status</th><th class="py-2 pr-4 font-medium">Workflow</th><th class="py-2 text-right font-medium">Records</th></tr></thead>
                        <tbody>
                            @forelse ($todayAttendance as $row)
                                <tr class="border-b border-slate-100"><td class="py-2 pr-4">{{ $row->status }}</td><td class="py-2 pr-4 capitalize">{{ str_replace('_', ' ', $row->workflow_state) }}</td><td class="py-2 text-right">{{ number_format($row->total) }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="py-3 text-slate-500">No attendance records have been entered for today.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endisset

        @isset($leaveThisWeek)
            <section class="grid gap-4 lg:grid-cols-2" aria-label="Time off">
                <div class="rounded-xl border border-rule bg-white p-5">
                    <h3 class="font-semibold">On leave in the next 7 days</h3>
                    <ul class="mt-3 divide-y divide-slate-100">
                        @forelse ($leaveThisWeek as $leave)
                            @php($onLeaveToday = $leave->starts_on->lte(today()) && $leave->ends_on->gte(today()))
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2 text-sm">
                                <span>{{ $leave->employee->full_name }} <span class="text-xs text-slate-500">{{ $leave->employee->employee_code }} · {{ $leave->employee->branch->name }}</span></span>
                                <span class="text-slate-600">
                                    @if ($onLeaveToday)<span class="mr-1 rounded bg-saffron-50 px-1.5 py-0.5 text-xs font-semibold text-saffron-800">Today</span>@endif
                                    {{ $leave->leaveType->name }} · {{ $leave->starts_on->format('M j') }}@if (! $leave->starts_on->eq($leave->ends_on))–{{ $leave->ends_on->format('M j') }}@endif
                                </span>
                            </li>
                        @empty
                            <li class="py-2 text-sm text-slate-500">No approved leave in the next 7 days.</li>
                        @endforelse
                    </ul>
                </div>
                <div class="rounded-xl border border-rule bg-white p-5">
                    <h3 class="font-semibold">Holidays in the next 30 days</h3>
                    <ul class="mt-3 divide-y divide-slate-100">
                        @forelse ($upcomingHolidays as $holiday)
                            <li class="flex flex-wrap justify-between gap-2 py-2 text-sm"><span>{{ $holiday->name }} <span class="text-xs text-slate-500">{{ $holiday->branch->name }}</span></span><span class="text-slate-600">{{ $holiday->holiday_date->format('D, M j') }}</span></li>
                        @empty
                            <li class="py-2 text-sm text-slate-500">No holidays in the next 30 days.</li>
                        @endforelse
                    </ul>
                </div>
            </section>
        @endisset

        @if (isset($pendingLeaves) || isset($pendingAdvances) || isset($payrollStatuses) || isset($candidateStatuses) || isset($pendingHiringBudgets))
            <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Pending workflows">
                @isset($pendingLeaves)
                    <a href="{{ route('people-operations.index') }}" class="rounded-xl border border-rule bg-white p-5 hover:border-hazri-600">
                        <p class="text-sm text-slate-600">Pending leave requests</p><p class="mt-2 text-3xl font-semibold">{{ number_format($pendingLeaves) }}</p>
                    </a>
                @endisset
                @isset($pendingAdvances)
                    <a href="{{ route('people-operations.index') }}" class="rounded-xl border border-rule bg-white p-5 hover:border-hazri-600">
                        <p class="text-sm text-slate-600">Pending advance requests</p><p class="mt-2 text-3xl font-semibold">{{ number_format($pendingAdvances) }}</p>
                    </a>
                @endisset
                @isset($payrollStatuses)
                    <article class="rounded-xl border border-rule bg-white p-5">
                        <h3 class="font-semibold">Payroll run statuses</h3>
                        <ul class="mt-2 divide-y divide-slate-100">
                            @forelse ($payrollStatuses as $status)
                                <li class="flex justify-between py-2 text-sm"><span class="capitalize">{{ $status->status }}</span><span>{{ number_format($status->total) }}</span></li>
                            @empty
                                <li class="py-2 text-sm text-slate-500">No payroll runs.</li>
                            @endforelse
                        </ul>
                    </article>
                @endisset
                @isset($pendingHiringBudgets)
                    <a href="{{ route('hiring.index') }}" class="rounded-xl border border-rule bg-white p-5 hover:border-hazri-600">
                        <p class="text-sm text-slate-600">Pending hiring budgets</p><p class="mt-2 text-3xl font-semibold">{{ number_format($pendingHiringBudgets) }}</p>
                    </a>
                @endisset
                @isset($candidateStatuses)
                    <article class="rounded-xl border border-rule bg-white p-5">
                        <h3 class="font-semibold">Candidate pipeline</h3>
                        <ul class="mt-2 divide-y divide-slate-100">
                            @forelse ($candidateStatuses as $candidateStatus)
                                <li class="flex justify-between py-2 text-sm"><span class="capitalize">{{ str_replace('_', ' ', $candidateStatus->status) }}</span><span>{{ number_format($candidateStatus->total) }}</span></li>
                            @empty
                                <li class="py-2 text-sm text-slate-500">No candidates.</li>
                            @endforelse
                        </ul>
                    </article>
                @endisset
            </section>
        @endif
    </div>
@endsection
