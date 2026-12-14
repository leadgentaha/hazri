@extends('layouts.app')

@section('title', 'Approvals')
@section('heading', 'Approvals')

@section('content')
    @php
        $card = 'rounded-2xl border border-slate-200 bg-white p-5 sm:p-6';
        $link = 'text-sm font-medium text-hazri-700 underline-offset-2 hover:underline';
        $payrollStep = ['draft' => 'Mark as reviewed', 'reviewed' => 'Approve', 'approved' => 'Finalize', 'finalized' => 'Record payment'];
    @endphp

    <p class="mb-5 text-sm text-slate-600">
        @if ($total === 0)
            Nothing is waiting on you right now.
        @else
            Work waiting on you, oldest first. Each list shows up to 25 items; open the page to see the rest.
        @endif
    </p>

    <div class="grid gap-5 lg:grid-cols-2">
        @foreach (['attendance_submitted' => ['Attendance to review', 'Submitted days waiting for review.'], 'attendance_entered' => ['Attendance to submit', 'Entered days not yet sent for review.']] as $key => [$title, $hint])
            @isset($sections[$key])
                <section class="{{ $card }}">
                    <h2 class="font-semibold">{{ $title }} <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ $sections[$key]->count() }}</span></h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $hint }}</p>
                    <ul class="mt-4 divide-y divide-slate-100 text-sm">
                        @forelse ($sections[$key] as $row)
                            <li class="flex items-center justify-between gap-3 py-2.5">
                                <span>{{ \Carbon\CarbonImmutable::parse($row->work_date)->format('D j M Y') }} · {{ $row->branch_name }} <span class="text-slate-500">({{ $row->total }} {{ \Illuminate\Support\Str::plural('record', $row->total) }})</span></span>
                                <a class="{{ $link }}" href="{{ route('attendance.index', ['date' => \Carbon\CarbonImmutable::parse($row->work_date)->format('Y-m-d'), 'branch_id' => $row->branch_id]) }}">Open day</a>
                            </li>
                        @empty
                            <li class="py-2.5 text-slate-500">All clear.</li>
                        @endforelse
                    </ul>
                </section>
            @endisset
        @endforeach

        @isset($sections['leaves'])
            <section class="{{ $card }}">
                <h2 class="font-semibold">Leave requests <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ $sections['leaves']->count() }}</span></h2>
                <ul class="mt-4 divide-y divide-slate-100 text-sm">
                    @forelse ($sections['leaves'] as $leave)
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <span><span class="font-medium">{{ $leave->employee->full_name }}</span> · {{ $leave->leaveType?->name }} · {{ $leave->starts_on->format('j M') }}–{{ $leave->ends_on->format('j M Y') }} <span class="text-slate-500">({{ $leave->branch?->name }})</span></span>
                            <a class="{{ $link }}" href="{{ route('people-operations.index') }}">Decide</a>
                        </li>
                    @empty
                        <li class="py-2.5 text-slate-500">All clear.</li>
                    @endforelse
                </ul>
            </section>
        @endisset

        @isset($sections['advances'])
            <section class="{{ $card }}">
                <h2 class="font-semibold">Advance requests <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ $sections['advances']->count() }}</span></h2>
                <ul class="mt-4 divide-y divide-slate-100 text-sm">
                    @forelse ($sections['advances'] as $advance)
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <span><span class="font-medium">{{ $advance->employee->full_name }}</span> · {{ $advance->currency_code }} {{ number_format((float) $advance->requested_amount, 2) }} <span class="text-slate-500">({{ $advance->branch?->name }})</span></span>
                            <a class="{{ $link }}" href="{{ route('people-operations.index') }}">Decide</a>
                        </li>
                    @empty
                        <li class="py-2.5 text-slate-500">All clear.</li>
                    @endforelse
                </ul>
            </section>
        @endisset

        @isset($sections['payroll'])
            <section class="{{ $card }}">
                <h2 class="font-semibold">Payroll steps <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ $sections['payroll']->count() }}</span></h2>
                <p class="mt-1 text-sm text-slate-600">Runs where you are allowed to take the next step.</p>
                <ul class="mt-4 divide-y divide-slate-100 text-sm">
                    @forelse ($sections['payroll'] as $run)
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <span><span class="font-medium">{{ $run->branch?->name }}</span> · {{ $run->period_starts_on->format('M Y') }} <span class="text-slate-500">({{ $run->items_count }} {{ \Illuminate\Support\Str::plural('employee', $run->items_count) }})</span></span>
                            <a class="{{ $link }}" href="{{ route('payroll.runs.show', $run) }}">{{ $payrollStep[$run->status] ?? 'Open' }}</a>
                        </li>
                    @empty
                        <li class="py-2.5 text-slate-500">All clear.</li>
                    @endforelse
                </ul>
            </section>
        @endisset

        @isset($sections['budgets'])
            <section class="{{ $card }}">
                <h2 class="font-semibold">Hiring budgets <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{{ $sections['budgets']->count() }}</span></h2>
                <ul class="mt-4 divide-y divide-slate-100 text-sm">
                    @forelse ($sections['budgets'] as $budget)
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <span><span class="font-medium">{{ $budget->branch?->name }}</span> · {{ $budget->designation?->name ?? $budget->department?->name ?? 'General' }} · {{ $budget->currency_code }} {{ number_format((float) $budget->requested_amount, 2) }}</span>
                            <a class="{{ $link }}" href="{{ route('hiring.index') }}">Decide</a>
                        </li>
                    @empty
                        <li class="py-2.5 text-slate-500">All clear.</li>
                    @endforelse
                </ul>
            </section>
        @endisset
    </div>
@endsection
