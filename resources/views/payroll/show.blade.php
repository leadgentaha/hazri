@extends('layouts.app')

@section('title', 'Payroll period')
@section('heading', 'Payroll period')

@section('content')
    @php
        $me = auth()->user();
        $canSee = $me->can('employees.salary.view');
        $canEdit = $me->can('payroll.create') && $canSee;
        $isDraft = $run->status === 'draft';
        $isClosed = in_array($run->status, ['finalized', 'paid'], true);
        $canPrint = $isClosed && $me->can('payroll.print') && $canSee && $me->can('employees.salary.print');
        $wholeMonth = $run->period_starts_on->isSameDay($run->period_starts_on->copy()->startOfMonth())
            && $run->period_ends_on->isSameDay($run->period_starts_on->copy()->endOfMonth());
        $periodLabel = $wholeMonth ? $run->period_starts_on->format('F Y') : $run->period_starts_on->format('j M Y').' – '.$run->period_ends_on->format('j M Y');
        $field = fn (string $name, string $bag = 'default') => \App\Support\FieldState::attributes($errors, $name, $bag);
        $days = fn ($value) => rtrim(rtrim((string) $value, '0'), '.');
        $money = fn ($value) => number_format((float) $value, 2);
        $currency = $totals->min_currency && $totals->min_currency === $totals->max_currency ? $totals->min_currency : null;
        // Errors in the default bag that have no field on this page are shown as a toast.
        $inlineFields = ['employee_code', 'currency_code', 'paid_on', 'employee_ids'];
        $looseErrors = collect($errors->getBag('default')->getMessages())->except($inlineFields)->flatten()->all();
        $codeFailed = $errors->hasAny(['employee_code', 'currency_code']);
        $eligibleWithSalary = $eligible->where('has_salary', true)->count();
        $activeFilters = collect($filters)->except('sort')->filter(fn ($value) => $value !== null && $value !== '');
        $departmentNames = $departments->pluck('name', 'id');
        $checkLinks = array_filter([
            ['count' => $checks['uncalculated'], 'text' => 'not calculated', 'state' => 'uncalculated'],
            ['count' => $checks['unreviewed'], 'text' => 'use attendance not yet reviewed', 'state' => 'warnings'],
            ['count' => $checks['unmarked'], 'text' => 'have days with no entry', 'state' => 'warnings'],
            ['count' => $checks['future'], 'text' => 'include days still to come', 'state' => 'warnings'],
            ['count' => $checks['no_salary'], 'text' => 'have no salary record', 'state' => 'no_salary'],
        ], fn ($check) => $check['count'] > 0);
    @endphp

    @if ($looseErrors !== [])
        @push('toasts')
            <x-toast tone="error" :title="count($looseErrors) === 1 ? $looseErrors[0] : 'Not applied'"
                :items="count($looseErrors) > 1 ? array_map(fn ($message) => ['label' => $message], $looseErrors) : []" />
        @endpush
    @endif

    <div class="space-y-5">
        <a href="{{ route('payroll.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-hazri-800 hover:underline">
            <span aria-hidden="true">←</span> All payroll periods
        </a>

        {{-- Header: what this period is, where it is in the workflow, and the one next action. --}}
        <section class="rounded-xl border border-rule bg-white">
            <div class="flex flex-wrap items-start justify-between gap-4 p-5">
                <div>
                    <h2 class="text-lg font-semibold">{{ $run->branch->name }} · {{ $periodLabel }}</h2>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-soft">
                        <x-stamp :status="$run->status" />
                        @unless ($wholeMonth)<span>Custom period</span>@endunless
                        @if ($run->paid_on)<span>Paid on {{ $run->paid_on->format('j M Y') }}</span>@endif
                    </p>
                </div>
                <div class="flex flex-wrap items-start gap-2">
                    @if ($me->can('payroll.print') && $canSee)
                        <a href="{{ route('payroll.runs.print', [$run, ...request()->except('page')]) }}" target="_blank" rel="noopener" class="btn btn-quiet text-xs">Print register A4</a>
                        @if ($me->can('employees.salary.print'))
                            <a href="{{ route('payroll.runs.slips.print', [$run, ...request()->except('page')]) }}" target="_blank" rel="noopener" class="btn btn-quiet text-xs">Print all slips A4</a>
                        @endif
                    @endif
                    @php
                        $stepNote = fn (string $text) => '<p class="max-w-xs rounded-lg bg-slate-50 px-3 py-2 text-xs text-ink-soft">'.e($text).'</p>';
                    @endphp
                    @if ($isDraft && $canSee && $me->can('payroll.review'))
                        @if ((int) $run->created_by === (int) $me->id)
                            {!! $stepNote('Next step: another user with review rights marks this payroll as reviewed. The person who created a payroll cannot review it.') !!}
                        @elseif ((int) $run->items_count === 0)
                            {!! $stepNote('Add employees before this payroll can be reviewed.') !!}
                        @else
                            <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'review']) }}"
                                data-confirm-title="Mark as reviewed?" data-confirm-button="Mark as reviewed"
                                data-confirm="{{ $run->branch->name }} · {{ $periodLabel }} with {{ $run->items_count }} employee(s) moves to approval. Its lines can't be edited after this.@if ($checkLinks !== []) Still open: {{ collect($checkLinks)->map(fn ($check) => $check['count'].' '.$check['text'])->implode('; ') }}.@endif">@csrf<button class="btn btn-primary">Mark as reviewed</button></form>
                        @endif
                    @elseif ($run->status === 'reviewed' && $canSee && $me->can('payroll.approve'))
                        @if (in_array((int) $me->id, [(int) $run->created_by, (int) $run->reviewed_by], true))
                            {!! $stepNote('Next step: approval by a different user from the one who created or reviewed this payroll.') !!}
                        @else
                            <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'approve']) }}"
                                data-confirm-title="Approve this payroll?" data-confirm-button="Approve"
                                data-confirm="{{ $run->branch->name }} · {{ $periodLabel }} with {{ $run->items_count }} employee(s) moves to finalization.">@csrf<button class="btn btn-primary">Approve</button></form>
                        @endif
                    @elseif ($run->status === 'approved' && $canSee && $me->can('payroll.finalize'))
                        @if ((int) $run->approved_by === (int) $me->id)
                            {!! $stepNote('Next step: finalization by a different user from the approver.') !!}
                        @else
                            <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'finalize']) }}"
                                data-confirm-title="Finalize {{ $run->branch->name }} · {{ $periodLabel }}?" data-confirm-button="Finalize" data-confirm-tone="danger"
                                data-confirm="{{ $run->items_count }} employee line(s) will be locked. Corrections after this are recorded as separate adjustments.">@csrf<button class="btn btn-primary">Finalize</button></form>
                        @endif
                    @elseif ($run->status === 'finalized' && $canSee && $me->can('payroll.mark-paid'))
                        <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'paid']) }}" class="flex flex-wrap items-start gap-2">@csrf
                            <div>
                                <label for="paid-on" class="sr-only">Payment date</label>
                                <input id="paid-on" type="date" name="paid_on" value="{{ old('paid_on', now()->toDateString()) }}" required {!! $field('paid_on') !!} class="rounded-lg border-slate-300 text-sm">
                                <x-field-error name="paid_on" />
                            </div>
                            <button class="btn btn-primary">Mark paid</button>
                        </form>
                    @endif
                </div>
            </div>

            <ol class="grid grid-cols-5 border-t border-rule" aria-label="Payroll steps">
                @foreach ($steps as $step)
                    <li class="relative px-2 py-3 text-center sm:px-4 sm:text-left" @if ($step['current']) aria-current="step" @endif>
                        <span class="absolute inset-x-0 top-0 h-1 {{ $step['done'] ? 'bg-tile-present' : ($step['current'] ? 'bg-hazri-600' : 'bg-transparent') }}" aria-hidden="true"></span>
                        <span class="flex items-center justify-center gap-1.5 text-xs font-semibold sm:justify-start sm:text-sm {{ $step['done'] || $step['current'] ? 'text-ink' : 'text-slate-400' }}">
                            <span class="grid size-4 shrink-0 place-items-center rounded-[4px] {{ $step['done'] ? 'bg-tile-present text-white' : ($step['current'] ? 'border-2 border-hazri-600' : 'border border-slate-300') }}" aria-hidden="true">
                                @if ($step['done'])<svg class="size-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2"><path d="M2.5 6.2l2.3 2.3 4.7-5"/></svg>@endif
                            </span>
                            <span class="max-sm:sr-only">{{ $step['label'] }}</span>
                            <span class="sm:hidden" aria-hidden="true">{{ mb_substr($step['label'], 0, 3) }}</span>
                            <span class="sr-only">{{ $step['done'] ? '(done)' : ($step['current'] ? '(current)' : '(to do)') }}</span>
                        </span>
                        @if ($step['by'] || $step['at'])
                            <span class="mt-0.5 block truncate text-xs text-ink-soft max-sm:hidden">
                                {{ $step['by'] }}@if ($step['by'] && $step['at']) · @endif{{ $step['at']?->format('j M') }}
                            </span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- Totals for the whole period, not just this page. --}}
        <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-rule bg-rule sm:grid-cols-4">
            <div class="bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">People</dt>
                <dd class="mt-1 text-xl font-semibold tabular">{{ $run->items_count }}</dd>
            </div>
            <div class="bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Earnings</dt>
                <dd class="mt-1 text-xl font-semibold tabular">@if ($currency)<span class="text-sm font-normal text-ink-soft">{{ $currency }}</span> @endif{{ $money($totals->earnings) }}</dd>
            </div>
            <div class="bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Deductions</dt>
                <dd class="mt-1 text-xl font-semibold tabular">@if ($currency)<span class="text-sm font-normal text-ink-soft">{{ $currency }}</span> @endif{{ $money($totals->deductions) }}</dd>
            </div>
            <div class="bg-white px-4 py-3">
                <dt class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Net pay</dt>
                <dd class="mt-1 text-xl font-semibold tabular text-hazri-800">@if ($currency)<span class="text-sm font-normal text-ink-soft">{{ $currency }}</span> @endif{{ $money($totals->net) }}</dd>
            </div>
            @if (! $currency && $totals->min_currency)
                <p class="col-span-full bg-white px-4 pb-3 text-xs text-ink-soft">Lines use more than one currency, so these totals mix currencies.</p>
            @endif
        </dl>

        @if ($checkLinks !== [])
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-saffron-500/40 bg-saffron-50 px-4 py-2.5 text-sm text-saffron-800" role="status" data-persist>
                <span class="font-semibold">Check before review:</span>
                @foreach ($checkLinks as $check)
                    <a href="{{ route('payroll.runs.show', ['run' => $run, 'state' => $check['state']]) }}" class="underline underline-offset-2 hover:text-ink">{{ $check['count'] }} {{ $check['text'] }}</a>
                @endforeach
            </div>
        @endif

        <p class="text-xs text-ink-soft">
            <span class="font-medium text-ink">{{ $run->branch->name }} rules:</span>
            day rate = basic ÷ {{ $policy->daily_rate_divisor }} ·
            {{ $days($policy->allowed_off_days_per_month) }} off day(s) a month allowed ·
            late deduction {{ $policy->late_deduction_enabled ? 'on, every '.$policy->lates_per_deducted_day.' late(s) = 1 day' : 'off' }} ·
            a day with no entry {{ $policy->auto_absent_enabled ? 'counts as an off day' : 'is only flagged' }}
            @if ($me->can('payroll.policy.manage')) · <a href="{{ route('payroll.rules') }}#rules-{{ $run->branch_id }}" class="text-hazri-800 underline">Edit rules</a>@endif
        </p>

        {{-- Toolbar: add people and calculate (draft only), then filters. --}}
        @if ($canEdit && $isDraft)
            <div class="flex flex-wrap items-center gap-2">
                <details class="relative" data-menu>
                    <summary class="btn btn-quiet cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                        Add employees
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6l4 4 4-4"/></svg>
                    </summary>
                    <div class="absolute left-0 z-20 mt-1 w-72 overflow-hidden rounded-xl border border-rule bg-white p-1 shadow-lg">
                        <form method="POST" action="{{ route('payroll.items.store-all', $run) }}">@csrf
                            <button class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-hazri-50 disabled:cursor-not-allowed disabled:opacity-60" @disabled($eligibleWithSalary === 0)>
                                <span class="font-semibold">Add all branch employees</span>
                                <span class="block text-xs text-ink-soft">{{ $eligibleWithSalary }} active {{ $eligibleWithSalary === 1 ? 'employee' : 'employees' }} with a salary record, not yet added</span>
                            </button>
                        </form>
                        <button type="button" data-dialog-open="pick-employees" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-hazri-50">
                            <span class="font-semibold">Pick employees…</span>
                            <span class="block text-xs text-ink-soft">Choose from a list with search</span>
                        </button>
                        <button type="button" data-dialog-open="add-by-code" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-hazri-50">
                            <span class="font-semibold">By employee code…</span>
                            <span class="block text-xs text-ink-soft">Also adds people without a salary record</span>
                        </button>
                    </div>
                </details>
                @if ($run->items_count > 0)
                    <form method="POST" action="{{ route('payroll.runs.calculate', $run) }}">@csrf
                        <button class="btn {{ $checks['uncalculated'] > 0 ? 'btn-primary' : 'btn-quiet' }}">Calculate all employees from attendance</button>
                    </form>
                @endif
            </div>
        @endif

        @if ($run->items_count > 0)
            <form method="GET" action="{{ route('payroll.runs.show', $run) }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
                <div class="min-w-48 flex-1">
                    <label for="item-search" class="sr-only">Search employees</label>
                    <input id="item-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search name or code" maxlength="100" class="w-full rounded-lg border-slate-300 text-sm">
                </div>
                @if ($departments->count() > 1)
                    <div>
                        <label for="item-department" class="sr-only">Department</label>
                        <select id="item-department" name="department_id" class="rounded-lg border-slate-300 text-sm">
                            <option value="">All departments</option>
                            @foreach ($departments as $department)<option value="{{ $department->id }}" @selected((int) ($filters['department_id'] ?? 0) === $department->id)>{{ $department->name }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div>
                    <label for="item-state" class="sr-only">Show</label>
                    <select id="item-state" name="state" class="rounded-lg border-slate-300 text-sm">
                        <option value="">Everyone</option>
                        @foreach (\App\Http\Controllers\PayrollController::ITEM_STATES as $value => $label)<option value="{{ $value }}" @selected(($filters['state'] ?? '') === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label for="item-sort" class="sr-only">Sort</label>
                    <select id="item-sort" name="sort" class="rounded-lg border-slate-300 text-sm">
                        @foreach (\App\Http\Controllers\PayrollController::ITEM_SORTS as $value => $label)<option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <noscript><button class="btn btn-quiet">Apply</button></noscript>
            </form>

            @if ($activeFilters->isNotEmpty())
                <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                    <span class="text-ink-soft">{{ $items->total() }} of {{ $run->items_count }} shown</span>
                    @foreach ($activeFilters as $key => $value)
                        @php
                            $chip = match ($key) {
                                'department_id' => $departmentNames[(int) $value] ?? 'Department',
                                'state' => \App\Http\Controllers\PayrollController::ITEM_STATES[$value] ?? $value,
                                'search' => '“'.$value.'”',
                                default => $value,
                            };
                        @endphp
                        <a href="{{ route('payroll.runs.show', ['run' => $run, ...array_filter([...request()->except('page'), $key => null])]) }}"
                            class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                            aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                    @endforeach
                    <a href="{{ route('payroll.runs.show', $run) }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
                </div>
            @endif
        @endif

        {{-- Employee lines. A row opens that employee's panel. --}}
        @if ($items->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-10 text-center text-sm">
                @if ($activeFilters->isNotEmpty())
                    <p class="font-semibold">No employees match these filters.</p>
                    <a href="{{ route('payroll.runs.show', $run) }}" class="mt-2 inline-block font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
                @else
                    <p class="font-semibold">No employees in this period yet.</p>
                    @if ($canEdit && $isDraft)<p class="mt-1 text-ink-soft">Use <span class="font-medium text-ink">Add employees</span> above.</p>@endif
                @endif
            </div>
        @else
            <div class="overflow-hidden rounded-xl border border-rule bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Employee</th>
                            <th scope="col" class="px-3 py-2.5 text-right">Worked</th>
                            <th scope="col" class="px-3 py-2.5 text-right">Off / allowed</th>
                            <th scope="col" class="px-3 py-2.5 text-right">Late</th>
                            <th scope="col" class="px-3 py-2.5 text-right">Earnings</th>
                            <th scope="col" class="px-3 py-2.5 text-right">Deductions</th>
                            <th scope="col" class="px-4 py-2.5 text-right">Net</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($items as $item)
                            @php
                                $summary = $item->calculation_snapshot;
                                $name = $item->employee_snapshot['full_name'] ?? $item->employee->full_name;
                                $code = $item->employee_snapshot['employee_code'] ?? $item->employee->employee_code;
                                $hasError = $errors->getBag(\App\Http\Controllers\PayrollController::itemBag($item))->any();
                                $hasWarning = $summary && (($summary['unreviewed_records'] ?? 0) > 0 || ($summary['future_days'] ?? 0) > 0 || ($summary['unmarked_days'] ?? 0) > 0);
                            @endphp
                            <tr id="item-{{ $item->id }}" class="relative scroll-mt-24 hover:bg-hazri-50/60 {{ $hasError ? 'bg-red-50/60' : '' }} max-md:grid max-md:grid-cols-[1fr_auto] max-md:gap-x-3 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 max-md:p-0">
                                    <button type="button" data-dialog-open="item-{{ $item->id }}-panel" class="text-left font-medium after:absolute after:inset-0 focus-visible:outline-none">
                                        {{ $code }} · {{ $name }}
                                    </button>
                                    <span class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-ink-soft">
                                        @if ($item->employee?->department)<span>{{ $item->employee->department->name }}</span>@endif
                                        @if ($hasError)<span class="stamp stamp-stopped">Needs attention</span>
                                        @elseif (! $summary && $isDraft)<span class="stamp stamp-neutral">Not calculated</span>
                                        @elseif ($hasWarning)<span class="stamp stamp-waiting">Check</span>@endif
                                        @if (! $item->salary_snapshot)<span class="stamp stamp-neutral">No salary record</span>@endif
                                    </span>
                                </td>
                                <td class="px-3 py-3 text-right tabular max-md:hidden">{{ $summary['worked_days'] ?? '—' }}</td>
                                <td class="px-3 py-3 text-right tabular max-md:hidden">
                                    @if ($summary)
                                        <span @class(['font-semibold text-tile-absent' => ($summary['extra_off_days'] ?? 0) > 0])>{{ $summary['off_days'] ?? 0 }}</span><span class="text-ink-soft"> / {{ $summary['allowed_off_days'] ?? 0 }}</span>
                                    @else — @endif
                                </td>
                                <td class="px-3 py-3 text-right tabular max-md:hidden">{{ $summary['late_count'] ?? '—' }}</td>
                                <td class="px-3 py-3 text-right tabular max-md:hidden">{{ $money($item->earnings_total) }}</td>
                                <td class="px-3 py-3 text-right tabular max-md:hidden">{{ $money($item->deductions_total) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular max-md:col-start-2 max-md:row-start-1 max-md:self-center max-md:p-0">
                                    <span class="text-xs font-normal text-ink-soft">{{ $item->currency_code }}</span> {{ $money($item->net_total) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $items->links() }}
        @endif
    </div>

    {{-- One side panel per employee line on this page. --}}
    @foreach ($items as $item)
        @php
            $bag = \App\Http\Controllers\PayrollController::itemBag($item);
            $itemErrors = $errors->getBag($bag);
            $adjustBag = 'adjust'.$item->id;
            $advances = $openAdvances->get($item->employee_id, collect());
            $panelFailed = $itemErrors->any() || $errors->getBag($adjustBag)->any()
                || $advances->contains(fn ($advance) => $errors->getBag('advance'.$advance->id)->any());
            $lineError = $itemErrors->first('calculation') ?: $itemErrors->first('component');
            $summary = $item->calculation_snapshot;
            $name = $item->employee_snapshot['full_name'] ?? $item->employee->full_name;
            $code = $item->employee_snapshot['employee_code'] ?? $item->employee->employee_code;
            $old = fn (string $field, $default = '') => \App\Support\FieldState::old($errors, $field, $bag, $default);
        @endphp
        <dialog id="item-{{ $item->id }}-panel" data-dialog data-dialog-hash="item-{{ $item->id }}" @if ($panelFailed) data-open-on-load @endif
            aria-labelledby="item-{{ $item->id }}-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <div class="flex h-full flex-col">
                <header class="flex items-start justify-between gap-3 border-b border-rule px-5 py-4">
                    <div class="min-w-0">
                        <h2 id="item-{{ $item->id }}-title" class="truncate text-base font-semibold">{{ $name }}</h2>
                        <p class="text-sm text-ink-soft">{{ $code }}@if ($item->employee?->department) · {{ $item->employee->department->name }}@endif</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                        @if ($isDraft && $canEdit)
                            <form method="POST" action="{{ route('payroll.items.calculate', [$run, $item]) }}">@csrf
                                <button class="btn btn-quiet">{{ $summary ? 'Recalculate' : 'Calculate' }}</button>
                            </form>
                        @endif
                        @if ($canPrint)
                            <a class="btn btn-quiet" href="{{ route('payroll.slip', [$run, $item]) }}">Download payslip</a>
                        @endif
                        <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                        </button>
                    </div>
                </header>

                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-4">
                    @if ($lineError)
                        <p role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-800">{{ $lineError }}</p>
                    @endif

                    <dl class="grid grid-cols-3 gap-px overflow-hidden rounded-lg border border-rule bg-rule text-sm">
                        <div class="bg-white px-3 py-2"><dt class="text-xs text-ink-soft">Earnings</dt><dd class="font-semibold tabular">{{ $money($item->earnings_total) }}</dd></div>
                        <div class="bg-white px-3 py-2"><dt class="text-xs text-ink-soft">Deductions</dt><dd class="font-semibold tabular">{{ $money($item->deductions_total) }}</dd></div>
                        <div class="bg-white px-3 py-2"><dt class="text-xs text-ink-soft">Net ({{ $item->currency_code }})</dt><dd class="font-semibold tabular text-hazri-800">{{ $money($item->net_total) }}</dd></div>
                    </dl>

                    @if ($summary)
                        <section aria-label="Attendance used">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Attendance used</h3>
                            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 rounded-lg bg-slate-50 p-3 text-xs text-slate-700">
                                <div><dt class="inline">Days worked:</dt> <dd class="inline font-semibold">{{ $summary['worked_days'] }}</dd></div>
                                <div><dt class="inline">Off days:</dt> <dd class="inline font-semibold">{{ $summary['off_days'] }}</dd> <span>({{ $summary['allowed_off_days'] }} allowed, {{ $summary['extra_off_days'] }} deducted)</span></div>
                                <div><dt class="inline">Late:</dt> <dd class="inline font-semibold">{{ $summary['late_count'] }}</dd> <span>({{ $summary['late_deducted_days'] }} day(s) deducted)</span></div>
                                <div><dt class="inline">Paid holidays:</dt> <dd class="inline font-semibold">{{ $summary['holiday_days'] }}</dd></div>
                                <div class="col-span-2">Off days: {{ $summary['marked_off_days'] }} marked absent/off · {{ $summary['leave_days'] }} leave · {{ $summary['weekly_off_days'] }} weekly off · {{ $summary['unmarked_off_days'] }} no entry
                                    @if ($summary['pre_joining_days'] > 0) · {{ $summary['pre_joining_days'] }} day(s) before joining (deducted)@endif</div>
                                @if (($summary['unmarked_days'] ?? 0) > 0)<div><dt class="inline">Unmarked:</dt> <dd class="inline font-semibold">{{ $summary['unmarked_days'] }}</dd></div>@endif
                                @if (($summary['future_days'] ?? 0) > 0)
                                    <div class="col-span-2 text-amber-800">{{ $summary['future_days'] }} day(s) of this period have not happened yet and are not counted. Recalculate after the period ends.</div>
                                @endif
                                @if ($summary['unreviewed_records'] > 0)
                                    <div class="col-span-2 text-amber-800">{{ $summary['unreviewed_records'] }} attendance record(s) used here are not reviewed yet.</div>
                                @endif
                            </dl>
                        </section>
                    @elseif ($isDraft)
                        <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-ink-soft">Not calculated yet. Use Calculate to fill salary, off-day and late lines from attendance.</p>
                    @endif

                    <section aria-label="Lines">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Lines</h3>
                        @if ($item->components->isEmpty())
                            <p class="mt-2 text-sm text-ink-soft">No lines yet.</p>
                        @else
                            <ul class="mt-2 divide-y divide-rule rounded-lg border border-rule">
                                @foreach ($item->components as $component)
                                    <li class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                                        <span class="min-w-0">
                                            <span class="block">{{ ucfirst($component->component_type) }} · {{ $component->name }}</span>
                                            <span class="text-xs">
                                                @if ($component->source === 'calculated')<span class="rounded bg-hazri-50 px-1.5 py-0.5 text-hazri-800">calculated</span>
                                                @elseif (str_starts_with((string) $component->source, 'advance:'))<span class="rounded bg-saffron-50 px-1.5 py-0.5 text-saffron-800">advance</span>
                                                @else<span class="rounded bg-slate-100 px-1.5 py-0.5 text-slate-700">manual</span>@endif
                                            </span>
                                        </span>
                                        <span class="flex shrink-0 items-center gap-3">
                                            <span class="whitespace-nowrap {{ $component->component_type === 'deduction' ? 'text-tile-absent' : '' }}">{{ $component->component_type === 'deduction' ? '−' : '' }}{{ $item->currency_code }} {{ $money($component->amount) }}</span>
                                            @if ($isDraft && $canEdit)
                                                <form method="POST" action="{{ route('payroll.components.destroy', [$run, $item, $component]) }}"
                                                    data-confirm-title="Remove this line?" data-confirm-button="Remove" data-confirm-tone="danger"
                                                    data-confirm="{{ $component->name }} ({{ $item->currency_code }} {{ $money($component->amount) }}) will be removed from {{ $name }}.@if ($component->source === 'calculated') Calculating again adds it back.@endif">@csrf @method('DELETE')
                                                    <button class="text-xs font-medium text-rose-700 underline">Remove</button>
                                                </form>
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>

                    @if ($isDraft && $canEdit)
                        <section aria-label="Add a manual adjustment">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Manual adjustment</h3>
                            <form method="POST" action="{{ route('payroll.components.store', [$run, $item]) }}" class="mt-2 grid items-start gap-2 sm:grid-cols-[8rem_1fr_8rem]">
                                @csrf
                                <select name="component_type" required aria-label="Component type" {!! $field('component_type', $bag) !!} class="rounded-lg border-slate-300 text-sm">
                                    <option value="earning" @selected($old('component_type') === 'earning')>Earning</option>
                                    <option value="deduction" @selected($old('component_type') === 'deduction')>Deduction</option>
                                </select>
                                <div>
                                    <input name="name" value="{{ $old('name') }}" required maxlength="100" placeholder="Reason, e.g. Bonus or Sunday worked" aria-label="Adjustment reason" {!! $field('name', $bag) !!} class="w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="name" :bag="$bag" />
                                </div>
                                <div>
                                    <input name="amount" value="{{ $old('amount') }}" required inputmode="decimal" placeholder="Amount" aria-label="Component amount" {!! $field('amount', $bag) !!} class="w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="amount" :bag="$bag" />
                                </div>
                                <div class="sm:col-span-3">
                                    <input name="notes" value="{{ $old('notes') }}" maxlength="1000" placeholder="Private note (optional)" aria-label="Private note" {!! $field('notes', $bag) !!} class="w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="notes" :bag="$bag" />
                                </div>
                                <div class="sm:col-span-3"><button class="btn btn-quiet">Add manual adjustment</button></div>
                            </form>
                        </section>

                        @if ($advances->isNotEmpty())
                            <section aria-label="Advances">
                                <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Advances</h3>
                                <div class="mt-2 space-y-2">
                                    @foreach ($advances as $advance)
                                        @php
                                            $advanceBag = 'advance'.$advance->id;
                                        @endphp
                                        <form method="POST" action="{{ route('payroll.items.advance-deductions.store', [$run, $item]) }}" class="rounded-lg bg-saffron-50 px-3 py-2">
                                            @csrf
                                            <input type="hidden" name="advance_id" value="{{ $advance->id }}">
                                            <p class="text-sm text-ink">Advance #{{ $advance->id }}: {{ $advance->currency_code }} {{ number_format($advance->outstanding_minor / 100, 2) }} still owed</p>
                                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                                <input name="amount" required inputmode="decimal" value="{{ \App\Support\FieldState::old($errors, 'amount', $advanceBag, number_format($advance->outstanding_minor / 100, 2, '.', '')) }}" aria-label="Amount to deduct from advance #{{ $advance->id }}" {!! $field('amount', $advanceBag) !!} class="w-36 rounded-lg border-slate-300 text-sm">
                                                <button class="btn btn-quiet">Deduct from salary</button>
                                            </div>
                                            <x-field-error name="amount" :bag="$advanceBag" />
                                            <x-field-error name="advance_id" :bag="$advanceBag" />
                                        </form>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    @endif

                    @if ($isClosed && $me->can('payroll.create'))
                        <section aria-label="Separate adjustments">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Separate adjustments</h3>
                            @if ($item->adjustments->isNotEmpty())
                                <ul class="mt-2 space-y-1 text-sm text-slate-600">
                                    @foreach ($item->adjustments as $adjustment)
                                        <li>Separate adjustment · {{ $item->currency_code }} {{ $money($adjustment->amount) }} · {{ $adjustment->reason }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            <form method="POST" action="{{ route('payroll.adjustments.store', [$run, $item]) }}" class="mt-2 flex flex-wrap items-start gap-2">
                                @csrf
                                <div>
                                    <input name="amount" value="{{ \App\Support\FieldState::old($errors, 'amount', $adjustBag) }}" required inputmode="decimal" placeholder="Adjustment amount" aria-label="Adjustment amount" {!! $field('amount', $adjustBag) !!} class="w-40 rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="amount" :bag="$adjustBag" />
                                </div>
                                <div class="min-w-48 flex-1">
                                    <input name="reason" value="{{ \App\Support\FieldState::old($errors, 'reason', $adjustBag) }}" required maxlength="1000" placeholder="Reason" aria-label="Adjustment reason" {!! $field('reason', $adjustBag) !!} class="w-full rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="reason" :bag="$adjustBag" />
                                </div>
                                <button class="btn btn-quiet">Record separate adjustment</button>
                            </form>
                        </section>
                    @endif
                </div>
            </div>
        </dialog>
    @endforeach

    @if ($canEdit && $isDraft)
        {{-- Pick employees from a searchable list. --}}
        <dialog id="pick-employees" data-dialog @if ($errors->has('employee_ids')) data-open-on-load @endif aria-labelledby="pick-employees-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('payroll.items.store-selected', $run) }}" class="flex h-full flex-col" data-picker>
                @csrf
                <header class="space-y-3 border-b border-rule px-5 py-4">
                    <div class="flex items-center justify-between">
                        <h2 id="pick-employees-title" class="text-base font-semibold">Add employees</h2>
                        <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                            <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                        </button>
                    </div>
                    @if ($eligible->isNotEmpty())
                        <input type="search" data-picker-search placeholder="Search name, code or department" aria-label="Search employees to add" class="w-full rounded-lg border-slate-300 text-sm">
                        <label class="flex items-center gap-2 text-sm text-ink-soft">
                            <input type="checkbox" data-picker-all class="rounded border-slate-300"> Select all shown
                        </label>
                    @endif
                    <x-field-error name="employee_ids" />
                </header>
                <div class="flex-1 overflow-y-auto">
                    @forelse ($eligible as $employee)
                        <label data-picker-row data-search="{{ strtolower($employee->employee_code.' '.$employee->full_name.' '.($employee->department?->name ?? '')) }}"
                            class="flex items-center gap-3 border-b border-rule px-5 py-2.5 text-sm {{ $employee->has_salary ? 'cursor-pointer hover:bg-hazri-50' : 'text-ink-soft' }}">
                            <input type="checkbox" name="employee_ids[]" value="{{ $employee->id }}" @disabled(! $employee->has_salary) class="rounded border-slate-300">
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium {{ $employee->has_salary ? 'text-ink' : '' }}">{{ $employee->employee_code }} · {{ $employee->full_name }}</span>
                                <span class="block text-xs">{{ $employee->department?->name }}@unless ($employee->has_salary)@if ($employee->department) · @endif No salary record for this period. Add by code instead.@endunless</span>
                            </span>
                        </label>
                    @empty
                        <p class="px-5 py-8 text-center text-sm text-ink-soft">Everyone eligible in {{ $run->branch->name }} is already in this period.</p>
                    @endforelse
                    <p data-picker-empty hidden class="px-5 py-8 text-center text-sm text-ink-soft">No one matches this search.</p>
                </div>
                <footer class="flex items-center justify-between gap-2 border-t border-rule px-5 py-4">
                    <span class="text-sm text-ink-soft" data-picker-count aria-live="polite">None selected</span>
                    <div class="flex gap-2">
                        <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                        <button class="btn btn-primary" data-picker-submit>Add</button>
                    </div>
                </footer>
            </form>
        </dialog>

        {{-- Add one employee by code. --}}
        <dialog id="add-by-code" data-dialog @if ($codeFailed) data-open-on-load @endif aria-labelledby="add-by-code-title"
            class="confirm-dialog m-auto w-[calc(100%-2rem)] max-w-md rounded-xl border border-rule bg-white p-0 text-ink shadow-xl">
            <form method="POST" action="{{ route('payroll.items.store', $run) }}" class="p-5">
                @csrf
                <h2 id="add-by-code-title" class="text-base font-semibold">Add by employee code</h2>
                <div class="mt-4 grid grid-cols-[1fr_6rem] items-start gap-3">
                    <div>
                        <label for="add-employee-code" class="text-sm font-medium">Employee code</label>
                        <input id="add-employee-code" name="employee_code" value="{{ old('employee_code') }}" required maxlength="64" autocomplete="off" {!! $field('employee_code') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="employee_code" />
                    </div>
                    <div>
                        <label for="add-employee-currency" class="text-sm font-medium">Currency</label>
                        <input id="add-employee-currency" name="currency_code" value="{{ old('currency_code', 'PKR') }}" maxlength="3" required {!! $field('currency_code') !!} class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="currency_code" />
                    </div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Add employee</button>
                </div>
            </form>
        </dialog>
    @endif
@endsection
