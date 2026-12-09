@extends('layouts.app')

@section('title', 'Dashboard')
@section('heading', 'Dashboard')

@section('content')
    <div class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-6">
            <p class="text-sm font-medium text-teal-800">Your HR workspace</p>
            <h2 class="mt-1 text-xl font-semibold tracking-tight">Welcome, {{ $user->name }}</h2>
            <p class="mt-2 text-sm leading-6 text-slate-600">Summary data below is limited to your permissions and assigned branches.</p>
        </section>

        @isset($employeeCounts)
            <section aria-label="Employee overview">
                <div class="grid gap-4 sm:grid-cols-2">
                    <article class="rounded-xl border border-slate-200 bg-white p-5">
                        <p class="text-sm text-slate-600">Active employees</p>
                        <p class="mt-2 text-3xl font-semibold">{{ number_format($employeeCounts['active']) }}</p>
                    </article>
                    <article class="rounded-xl border border-slate-200 bg-white p-5">
                        <p class="text-sm text-slate-600">Former or archived employees</p>
                        <p class="mt-2 text-3xl font-semibold">{{ number_format($employeeCounts['former']) }}</p>
                    </article>
                </div>
                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    <article class="rounded-xl border border-slate-200 bg-white p-5">
                        <h3 class="font-semibold">Employee distribution by branch</h3>
                        <ul class="mt-3 divide-y divide-slate-100">
                            @forelse ($branchDistribution as $branch)
                                <li class="flex justify-between py-2 text-sm"><span>{{ $branch->label }}</span><span class="font-medium">{{ number_format($branch->total) }}</span></li>
                            @empty
                                <li class="py-2 text-sm text-slate-500">No visible employees.</li>
                            @endforelse
                        </ul>
                    </article>
                    <article class="rounded-xl border border-slate-200 bg-white p-5">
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
            <section class="rounded-xl border border-slate-200 bg-white p-5">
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

        @if (isset($pendingLeaves) || isset($pendingAdvances) || isset($payrollStatuses) || isset($candidateStatuses) || isset($pendingHiringBudgets))
            <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Pending workflows">
                @isset($pendingLeaves)
                    <a href="{{ route('people-operations.index') }}" class="rounded-xl border border-slate-200 bg-white p-5 hover:border-teal-400">
                        <p class="text-sm text-slate-600">Pending leave requests</p><p class="mt-2 text-3xl font-semibold">{{ number_format($pendingLeaves) }}</p>
                    </a>
                @endisset
                @isset($pendingAdvances)
                    <a href="{{ route('people-operations.index') }}" class="rounded-xl border border-slate-200 bg-white p-5 hover:border-teal-400">
                        <p class="text-sm text-slate-600">Pending advance requests</p><p class="mt-2 text-3xl font-semibold">{{ number_format($pendingAdvances) }}</p>
                    </a>
                @endisset
                @isset($payrollStatuses)
                    <article class="rounded-xl border border-slate-200 bg-white p-5">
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
                    <a href="{{ route('hiring.index') }}" class="rounded-xl border border-slate-200 bg-white p-5 hover:border-teal-400">
                        <p class="text-sm text-slate-600">Pending hiring budgets</p><p class="mt-2 text-3xl font-semibold">{{ number_format($pendingHiringBudgets) }}</p>
                    </a>
                @endisset
                @isset($candidateStatuses)
                    <article class="rounded-xl border border-slate-200 bg-white p-5">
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
