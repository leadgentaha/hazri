@extends('layouts.app')

@section('title', 'Approvals')
@section('heading', 'Approvals')

@section('content')
    @php
        $me = auth()->user();
        $payrollStep = ['draft' => 'Mark as reviewed', 'reviewed' => 'Approve', 'approved' => 'Finalize', 'finalized' => 'Record payment'];
        $showCat = fn (string $cat): bool => $category === 'all' || $category === $cat;
        $tabs = array_filter([
            'all' => ['label' => 'All waiting', 'count' => $total, 'show' => true],
            'attendance' => ['label' => 'Attendance', 'count' => $counts['attendance'], 'show' => isset($rawSections['attendance_submitted']) || isset($rawSections['attendance_entered'])],
            'leaves' => ['label' => 'Leave', 'count' => $counts['leaves'], 'show' => isset($rawSections['leaves'])],
            'advances' => ['label' => 'Advances', 'count' => $counts['advances'], 'show' => isset($rawSections['advances'])],
            'payroll' => ['label' => 'Payroll', 'count' => $counts['payroll'], 'show' => isset($rawSections['payroll'])],
            'budgets' => ['label' => 'Hiring budgets', 'count' => $counts['budgets'], 'show' => isset($rawSections['budgets'])],
        ], fn (array $t): bool => $t['show']);
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <nav aria-label="Approval queues" class="flex flex-wrap gap-1 border-b border-rule">
                @foreach ($tabs as $key => $tab)
                    <a href="{{ route('approvals.index', array_filter(['category' => $key === 'all' ? null : $key, 'search' => $search ?: null])) }}"
                        @if ($category === $key) aria-current="page" @endif
                        class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 pb-2.5 pt-1 text-sm font-semibold {{ $category === $key ? 'border-hazri-700 text-ink' : 'border-transparent text-ink-soft hover:text-ink' }}">
                        {{ $tab['label'] }}
                        <span class="rounded-full px-2 py-0.5 text-xs tabular {{ $tab['count'] > 0 ? 'bg-saffron-50 text-saffron-800' : 'bg-slate-100 text-ink-soft' }}">{{ $tab['count'] }}</span>
                    </a>
                @endforeach
            </nav>
            <a href="{{ route('approvals.print', request()->only(['category', 'search'])) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
        </div>

        {{-- Summary KPIs --}}
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Total waiting</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($total) }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Attendance days</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['attendance']) }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Leave &amp; advances</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['leaves'] + $counts['advances']) }}</dd>
            </div>
            <div class="rounded-xl border border-rule bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Payroll &amp; budgets</dt>
                <dd class="mt-1 text-2xl font-bold tabular">{{ number_format($counts['payroll'] + $counts['budgets']) }}</dd>
            </div>
        </dl>

        {{-- Search bar --}}
        <form method="GET" action="{{ route('approvals.index') }}" data-auto-submit class="flex flex-wrap items-center gap-3 rounded-xl border border-rule bg-white p-3">
            @if ($category !== 'all')
                <input type="hidden" name="category" value="{{ $category }}">
            @endif
            <div class="min-w-56 flex-1">
                <label for="app-search" class="sr-only">Search approvals</label>
                <input id="app-search" type="search" name="search" value="{{ $search }}" placeholder="Search employee, branch, month or leave type" maxlength="100" class="w-full text-sm">
            </div>
            @if ($search !== '')
                <a href="{{ route('approvals.index', $category === 'all' ? [] : ['category' => $category]) }}" class="btn btn-quiet text-xs">Clear</a>
            @endif
            <noscript><button class="btn btn-quiet">Filter</button></noscript>
        </form>

        @if ($total === 0)
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                <span class="mx-auto grid size-9 grid-cols-2 gap-[3px]" aria-hidden="true">
                    <span class="tile tile-present"></span><span class="tile tile-present"></span>
                    <span class="tile tile-present"></span><span class="tile tile-present"></span>
                </span>
                <p class="mt-3 font-semibold text-ink">All caught up — nothing is waiting on you right now.</p>
                <p class="mt-1 text-sm text-ink-soft">Submitted attendance days, leave requests, advances, payroll runs, and hiring budgets requiring your decision will appear here.</p>
            </div>
        @else
            <div class="grid gap-5 lg:grid-cols-2">
                @if ($showCat('attendance'))
                    @foreach (['attendance_submitted' => ['Attendance to review', 'Submitted days waiting for review.', 'submitted', 'attendance.review', 'review', 'Review all'], 'attendance_entered' => ['Attendance to submit', 'Entered days not yet sent for review.', 'entered', 'attendance.submit', 'submit', 'Submit all']] as $key => [$title, $hint, $stamp, $perm, $bulkAction, $bulkLabel])
                        @isset($sections[$key])
                            <section class="overflow-hidden rounded-xl border border-rule bg-white">
                                <header class="flex items-center justify-between gap-3 border-b border-rule px-5 py-3.5">
                                    <div>
                                        <h2 class="font-semibold">{{ $title }}</h2>
                                        <p class="text-xs text-ink-soft">{{ $hint }}</p>
                                    </div>
                                    <span class="rounded-full bg-saffron-50 px-2.5 py-0.5 text-xs font-bold tabular text-saffron-800">{{ $sections[$key]->count() }}</span>
                                </header>
                                <ul class="divide-y divide-rule text-sm">
                                    @forelse ($sections[$key] as $row)
                                        @php $workDate = \Carbon\CarbonImmutable::parse($row->work_date)->format('Y-m-d'); @endphp
                                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-hazri-50/40">
                                            <div class="min-w-0">
                                                <p class="font-semibold text-ink">{{ \Carbon\CarbonImmutable::parse($row->work_date)->format('D j M Y') }}</p>
                                                <p class="text-xs text-ink-soft">{{ $row->branch_name }} · {{ $row->total }} {{ \Illuminate\Support\Str::plural('record', $row->total) }}</p>
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <x-stamp :status="$stamp" />
                                                @if ($me->can($perm))
                                                    <form method="POST" action="{{ route('attendance.bulk', $bulkAction) }}" data-confirm="{{ $bulkLabel }} {{ $row->total }} record(s) for {{ $row->branch_name }} on {{ \Carbon\CarbonImmutable::parse($row->work_date)->format('j M Y') }}?">
                                                        @csrf
                                                        <input type="hidden" name="date" value="{{ $workDate }}">
                                                        <input type="hidden" name="branch_id" value="{{ $row->branch_id }}">
                                                        <button class="btn btn-quiet px-2.5 py-1 text-xs">{{ $bulkLabel }}</button>
                                                    </form>
                                                @endif
                                                <a class="btn btn-quiet px-2.5 py-1 text-xs" href="{{ route('attendance.index', ['date' => $workDate, 'branch_id' => $row->branch_id]) }}">Open day</a>
                                            </div>
                                        </li>
                                    @empty
                                        <li class="px-5 py-6 text-center text-xs text-ink-soft">All clear.</li>
                                    @endforelse
                                </ul>
                            </section>
                        @endisset
                    @endforeach
                @endif

                @if ($showCat('leaves'))
                    @isset($sections['leaves'])
                        <section class="overflow-hidden rounded-xl border border-rule bg-white">
                            <header class="flex items-center justify-between gap-3 border-b border-rule px-5 py-3.5">
                                <div>
                                    <h2 class="font-semibold">Leave requests</h2>
                                    <p class="text-xs text-ink-soft">Pending employee time-off requests.</p>
                                </div>
                                <span class="rounded-full bg-saffron-50 px-2.5 py-0.5 text-xs font-bold tabular text-saffron-800">{{ $sections['leaves']->count() }}</span>
                            </header>
                            <ul class="divide-y divide-rule text-sm">
                                @forelse ($sections['leaves'] as $leave)
                                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-hazri-50/40">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-ink">{{ $leave->employee->full_name }} <span class="font-normal text-ink-soft">· {{ $leave->leaveType?->name }}</span></p>
                                            <p class="text-xs text-ink-soft">{{ $leave->starts_on->format('j M') }}–{{ $leave->ends_on->format('j M Y') }} · {{ $leave->branch?->name }}</p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <x-stamp status="pending" />
                                            <a class="btn btn-primary px-3 py-1 text-xs" href="{{ route('people-operations.index') }}">Decide</a>
                                        </div>
                                    </li>
                                @empty
                                    <li class="px-5 py-6 text-center text-xs text-ink-soft">All clear.</li>
                                @endforelse
                            </ul>
                        </section>
                    @endisset
                @endif

                @if ($showCat('advances'))
                    @isset($sections['advances'])
                        <section class="overflow-hidden rounded-xl border border-rule bg-white">
                            <header class="flex items-center justify-between gap-3 border-b border-rule px-5 py-3.5">
                                <div>
                                    <h2 class="font-semibold">Advance requests</h2>
                                    <p class="text-xs text-ink-soft">Pending salary advance requests.</p>
                                </div>
                                <span class="rounded-full bg-saffron-50 px-2.5 py-0.5 text-xs font-bold tabular text-saffron-800">{{ $sections['advances']->count() }}</span>
                            </header>
                            <ul class="divide-y divide-rule text-sm">
                                @forelse ($sections['advances'] as $advance)
                                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-hazri-50/40">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-ink">{{ $advance->employee->full_name }} <span class="font-mono text-xs font-medium text-ink-soft">· {{ $advance->currency_code }} {{ number_format((float) $advance->requested_amount, 2) }}</span></p>
                                            <p class="text-xs text-ink-soft">{{ $advance->branch?->name }} · Requested {{ $advance->created_at?->format('j M Y') }}</p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <x-stamp status="pending" />
                                            <a class="btn btn-primary px-3 py-1 text-xs" href="{{ route('people-operations.index') }}">Decide</a>
                                        </div>
                                    </li>
                                @empty
                                    <li class="px-5 py-6 text-center text-xs text-ink-soft">All clear.</li>
                                @endforelse
                            </ul>
                        </section>
                    @endisset
                @endif

                @if ($showCat('payroll'))
                    @isset($sections['payroll'])
                        <section class="overflow-hidden rounded-xl border border-rule bg-white">
                            <header class="flex items-center justify-between gap-3 border-b border-rule px-5 py-3.5">
                                <div>
                                    <h2 class="font-semibold">Payroll steps</h2>
                                    <p class="text-xs text-ink-soft">Runs waiting for your next workflow step.</p>
                                </div>
                                <span class="rounded-full bg-saffron-50 px-2.5 py-0.5 text-xs font-bold tabular text-saffron-800">{{ $sections['payroll']->count() }}</span>
                            </header>
                            <ul class="divide-y divide-rule text-sm">
                                @forelse ($sections['payroll'] as $run)
                                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-hazri-50/40">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-ink">{{ $run->branch?->name }} · {{ $run->period_starts_on->format('M Y') }}</p>
                                            <p class="text-xs text-ink-soft">{{ $run->items_count }} {{ \Illuminate\Support\Str::plural('employee', $run->items_count) }}</p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <x-stamp :status="$run->status" />
                                            <a class="btn btn-primary px-3 py-1 text-xs" href="{{ route('payroll.runs.show', $run) }}">{{ $payrollStep[$run->status] ?? 'Open' }}</a>
                                        </div>
                                    </li>
                                @empty
                                    <li class="px-5 py-6 text-center text-xs text-ink-soft">All clear.</li>
                                @endforelse
                            </ul>
                        </section>
                    @endisset
                @endif

                @if ($showCat('budgets'))
                    @isset($sections['budgets'])
                        <section class="overflow-hidden rounded-xl border border-rule bg-white">
                            <header class="flex items-center justify-between gap-3 border-b border-rule px-5 py-3.5">
                                <div>
                                    <h2 class="font-semibold">Hiring budgets</h2>
                                    <p class="text-xs text-ink-soft">Pending headcount and budget approvals.</p>
                                </div>
                                <span class="rounded-full bg-saffron-50 px-2.5 py-0.5 text-xs font-bold tabular text-saffron-800">{{ $sections['budgets']->count() }}</span>
                            </header>
                            <ul class="divide-y divide-rule text-sm">
                                @forelse ($sections['budgets'] as $budget)
                                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 hover:bg-hazri-50/40">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-ink">{{ $budget->branch?->name }} · {{ $budget->designation?->name ?? $budget->department?->name ?? 'General' }}</p>
                                            <p class="text-xs text-ink-soft">{{ $budget->currency_code }} {{ number_format((float) $budget->requested_amount, 2) }}</p>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <x-stamp status="pending" />
                                            <a class="btn btn-primary px-3 py-1 text-xs" href="{{ route('hiring.index', ['tab' => 'budgets']) }}">Decide</a>
                                        </div>
                                    </li>
                                @empty
                                    <li class="px-5 py-6 text-center text-xs text-ink-soft">All clear.</li>
                                @endforelse
                            </ul>
                        </section>
                    @endisset
                @endif
            </div>
        @endif
    </div>
@endsection
