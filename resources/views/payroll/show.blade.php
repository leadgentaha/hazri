@extends('layouts.app')

@section('title', 'Payroll period')
@section('heading', 'Payroll period')

@section('content')
    @php
        $me = auth()->user();
        $canSee = $me->can('employees.salary.view');
        $canEdit = $me->can('payroll.create') && $canSee;
        $isDraft = $run->status === 'draft';
        $periodLabel = $run->period_starts_on->format('j M Y').' – '.$run->period_ends_on->format('j M Y');
        $field = fn (string $name, string $bag = 'default') => \App\Support\FieldState::attributes($errors, $name, $bag);
        $days = fn ($value) => rtrim(rtrim((string) $value, '0'), '.');
        // Errors in the default bag that have no field on this page are shown as a toast.
        $inlineFields = ['employee_code', 'currency_code', 'paid_on'];
        $looseErrors = collect($errors->getBag('default')->getMessages())->except($inlineFields)->flatten()->all();
    @endphp

    @if ($looseErrors !== [])
        @push('toasts')
            <x-toast tone="error" :title="count($looseErrors) === 1 ? $looseErrors[0] : 'Not applied'"
                :items="count($looseErrors) > 1 ? array_map(fn ($message) => ['label' => $message], $looseErrors) : []" />
        @endpush
    @endif

    <div class="space-y-6">
        <a href="{{ route('payroll.index') }}" class="text-sm text-hazri-800 underline">Back to payroll periods</a>

        <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
            <div>
                <h2 class="font-semibold">{{ $run->branch->name }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $periodLabel }} · {{ $run->items_count }} employee(s)</p>
                <p class="mt-1 text-sm"><x-stamp :status="$run->status" />@if ($run->paid_on) · Paid on {{ $run->paid_on->format('j M Y') }}@endif</p>
            </div>
            <div class="flex flex-wrap items-start gap-2">
                @php $stepNote = fn (string $text) => '<p class="max-w-xs text-xs text-slate-600">'.e($text).'</p>'; @endphp
                @if ($isDraft && $canSee && $me->can('payroll.review'))
                    @if ((int) $run->created_by === (int) $me->id)
                        {!! $stepNote('Next step: another user with review rights marks this payroll as reviewed. The person who created a payroll cannot review it.') !!}
                    @elseif ((int) $run->items_count === 0)
                        {!! $stepNote('Add employees before this payroll can be reviewed.') !!}
                    @else
                        <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'review']) }}"
                            data-confirm-title="Mark as reviewed?" data-confirm-button="Mark as reviewed"
                            data-confirm="{{ $run->branch->name }} · {{ $periodLabel }} with {{ $run->items_count }} employee(s) moves to approval. Its lines can't be edited after this.">@csrf<button class="btn btn-primary">Mark as reviewed</button></form>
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
                            <input type="date" name="paid_on" value="{{ old('paid_on') }}" required aria-label="Payment date" {!! $field('paid_on') !!} class="rounded-lg border-slate-300 text-sm">
                            <x-field-error name="paid_on" />
                        </div>
                        <button class="btn btn-primary">Mark paid</button>
                    </form>
                @endif
            </div>
            <p class="w-full border-t border-slate-100 pt-3 text-xs text-slate-600">
                <span class="font-medium text-ink">{{ $run->branch->name }} rules:</span>
                day rate = basic ÷ {{ $policy->daily_rate_divisor }} ·
                {{ $days($policy->allowed_off_days_per_month) }} off day(s) a month allowed ·
                late deduction {{ $policy->late_deduction_enabled ? 'on, every '.$policy->lates_per_deducted_day.' late(s) = 1 day' : 'off' }} ·
                a day with no entry {{ $policy->auto_absent_enabled ? 'counts as an off day' : 'is only flagged' }}
                @if ($me->can('payroll.policy.manage')) · <a href="{{ route('payroll.rules') }}#rules-{{ $run->branch_id }}" class="text-hazri-800 underline">Edit rules</a>@endif
            </p>
        </section>

        @if ($canEdit && $isDraft)
            <section class="space-y-3">
                <div class="flex flex-wrap items-center gap-3">
                    <form method="POST" action="{{ route('payroll.items.store-all', $run) }}">@csrf
                        <button class="btn btn-quiet">Add all branch employees</button>
                    </form>
                    @if ($run->items_count > 0)
                        <form method="POST" action="{{ route('payroll.runs.calculate', $run) }}">@csrf
                            <button class="btn btn-primary">Calculate all employees from attendance</button>
                        </form>
                    @endif
                </div>
                <form method="POST" action="{{ route('payroll.items.store', $run) }}" class="flex flex-wrap items-start gap-3 rounded-xl border border-slate-200 bg-white p-4">
                    @csrf
                    <div>
                        <label for="add-employee-code" class="text-sm font-medium">Employee code</label>
                        <input id="add-employee-code" name="employee_code" value="{{ old('employee_code') }}" required maxlength="64" autocomplete="off" {!! $field('employee_code') !!} class="mt-1 block w-56 rounded-lg border-slate-300 text-sm">
                        <x-field-error name="employee_code" class="max-w-56" />
                    </div>
                    <div>
                        <label for="add-employee-currency" class="text-sm font-medium">Currency</label>
                        <input id="add-employee-currency" name="currency_code" value="{{ old('currency_code', 'PKR') }}" maxlength="3" required {!! $field('currency_code') !!} class="mt-1 block w-24 rounded-lg border-slate-300 text-sm">
                        <x-field-error name="currency_code" class="max-w-56" />
                    </div>
                    <div class="pt-6"><button class="btn btn-quiet">Add employee</button></div>
                </form>
            </section>
        @endif

        <div class="space-y-4">
            @forelse ($items as $item)
                @php
                    $bag = \App\Http\Controllers\PayrollController::itemBag($item);
                    $itemErrors = $errors->getBag($bag);
                    $failed = $itemErrors->any();
                    $lineError = $itemErrors->first('calculation') ?: $itemErrors->first('component');
                @endphp
                <article id="item-{{ $item->id }}" class="scroll-mt-24 rounded-xl border bg-white p-5 shadow-sm {{ $failed ? 'border-red-200' : 'border-slate-200' }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-medium">{{ $item->employee_snapshot['employee_code'] ?? $item->employee->employee_code }} · {{ $item->employee_snapshot['full_name'] ?? $item->employee->full_name }}</h3>
                            <p class="mt-1 text-sm text-slate-600">
                                Earnings {{ $item->currency_code }} {{ number_format((float) $item->earnings_total, 2) }} ·
                                Deductions {{ $item->currency_code }} {{ number_format((float) $item->deductions_total, 2) }} ·
                                Net {{ $item->currency_code }} {{ number_format((float) $item->net_total, 2) }}
                            </p>
                        </div>
                        @if ($isDraft && $canEdit)
                            <form method="POST" action="{{ route('payroll.items.calculate', [$run, $item]) }}">@csrf
                                <button class="btn btn-quiet">{{ $item->calculation_snapshot ? 'Recalculate' : 'Calculate' }}</button>
                            </form>
                        @endif
                        @if (in_array($run->status, ['finalized', 'paid'], true) && $me->can('payroll.print') && $canSee && $me->can('employees.salary.print'))
                            <a class="text-sm text-hazri-800 underline" href="{{ route('payroll.slip', [$run, $item]) }}">Download payslip</a>
                        @endif
                    </div>
                    @if ($lineError)
                        <p role="alert" class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-800">{{ $lineError }}</p>
                    @endif
                    @if ($summary = $item->calculation_snapshot)
                        <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1 rounded-lg bg-slate-50 p-3 text-xs text-slate-700 sm:grid-cols-4">
                            <div><dt class="inline">Days worked:</dt> <dd class="inline font-semibold">{{ $summary['worked_days'] }}</dd></div>
                            <div><dt class="inline">Off days:</dt> <dd class="inline font-semibold">{{ $summary['off_days'] }}</dd> <span>({{ $summary['allowed_off_days'] }} allowed, {{ $summary['extra_off_days'] }} deducted)</span></div>
                            <div><dt class="inline">Late:</dt> <dd class="inline font-semibold">{{ $summary['late_count'] }}</dd> <span>({{ $summary['late_deducted_days'] }} day(s) deducted)</span></div>
                            <div><dt class="inline">Paid holidays:</dt> <dd class="inline font-semibold">{{ $summary['holiday_days'] }}</dd></div>
                            <div class="col-span-2 sm:col-span-4">Off days: {{ $summary['marked_off_days'] }} marked absent/off · {{ $summary['leave_days'] }} leave · {{ $summary['weekly_off_days'] }} weekly off · {{ $summary['unmarked_off_days'] }} no entry
                                @if ($summary['pre_joining_days'] > 0) · {{ $summary['pre_joining_days'] }} day(s) before joining (deducted)@endif</div>
                            @if (($summary['unmarked_days'] ?? 0) > 0)<div><dt class="inline">Unmarked:</dt> <dd class="inline font-semibold">{{ $summary['unmarked_days'] }}</dd></div>@endif
                            @if (($summary['future_days'] ?? 0) > 0)
                                <div class="col-span-2 text-amber-800 sm:col-span-4">{{ $summary['future_days'] }} day(s) of this period have not happened yet and are not counted. Recalculate after the period ends.</div>
                            @endif
                            @if ($summary['unreviewed_records'] > 0)
                                <div class="col-span-2 text-amber-800 sm:col-span-4">{{ $summary['unreviewed_records'] }} attendance record(s) used here are not reviewed yet.</div>
                            @endif
                        </dl>
                    @endif
                    @if ($isDraft)
                        <div class="mt-4 space-y-2">
                            @foreach ($item->components as $component)
                                <div class="flex items-center justify-between gap-3 text-sm text-slate-700">
                                    <span>{{ ucfirst($component->component_type) }} · {{ $component->name }} · {{ $item->currency_code }} {{ number_format((float) $component->amount, 2) }}@if ($component->source === 'calculated') <span class="ml-1 rounded bg-hazri-50 px-1.5 py-0.5 text-xs text-hazri-800">calculated</span>@elseif (str_starts_with((string) $component->source, 'advance:')) <span class="ml-1 rounded bg-saffron-50 px-1.5 py-0.5 text-xs text-saffron-800">advance</span>@else <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700">manual</span>@endif</span>
                                    @if ($canEdit)
                                        <form method="POST" action="{{ route('payroll.components.destroy', [$run, $item, $component]) }}"
                                            data-confirm-title="Remove this line?" data-confirm-button="Remove" data-confirm-tone="danger"
                                            data-confirm="{{ $component->name }} ({{ $item->currency_code }} {{ number_format((float) $component->amount, 2) }}) will be removed from {{ $item->employee_snapshot['full_name'] ?? $item->employee->full_name }}.@if ($component->source === 'calculated') Calculating again adds it back.@endif">@csrf @method('DELETE')
                                            <button class="text-rose-700 underline">Remove</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                            @if ($canEdit)
                                @php $old = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, $bag, $default); @endphp
                                <form method="POST" action="{{ route('payroll.components.store', [$run, $item]) }}" class="grid items-start gap-2 pt-2 sm:grid-cols-4">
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
                                    <button class="btn btn-quiet">Add manual adjustment</button>
                                    <div class="sm:col-span-4">
                                        <input name="notes" value="{{ $old('notes') }}" maxlength="1000" placeholder="Private note (optional)" aria-label="Private note" {!! $field('notes', $bag) !!} class="w-full rounded-lg border-slate-300 text-sm">
                                        <x-field-error name="notes" :bag="$bag" />
                                    </div>
                                </form>
                                @foreach ($openAdvances->get($item->employee_id, collect()) as $advance)
                                    @php $advanceBag = 'advance'.$advance->id; @endphp
                                    <form method="POST" action="{{ route('payroll.items.advance-deductions.store', [$run, $item]) }}" class="rounded-lg bg-saffron-50 px-3 py-2">
                                        @csrf
                                        <input type="hidden" name="advance_id" value="{{ $advance->id }}">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm text-ink">Advance #{{ $advance->id }}: {{ $advance->currency_code }} {{ number_format($advance->outstanding_minor / 100, 2) }} still owed</span>
                                            <input name="amount" required inputmode="decimal" value="{{ \App\Support\FieldState::old($errors, 'amount', $advanceBag, number_format($advance->outstanding_minor / 100, 2, '.', '')) }}" aria-label="Amount to deduct from advance #{{ $advance->id }}" {!! $field('amount', $advanceBag) !!} class="w-32 text-sm">
                                            <button class="btn btn-quiet">Deduct from salary</button>
                                        </div>
                                        <x-field-error name="amount" :bag="$advanceBag" />
                                        <x-field-error name="advance_id" :bag="$advanceBag" />
                                    </form>
                                @endforeach
                            @endif
                        </div>
                    @endif
                    @if (in_array($run->status, ['finalized', 'paid'], true) && $me->can('payroll.create'))
                        @if ($item->adjustments->isNotEmpty())
                            <ul class="mt-3 border-t border-slate-100 pt-3 text-sm text-slate-600">
                                @foreach ($item->adjustments as $adjustment)
                                    <li>Separate adjustment · {{ $item->currency_code }} {{ number_format((float) $adjustment->amount, 2) }} · {{ $adjustment->reason }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @php $adjustBag = 'adjust'.$item->id; @endphp
                        <form method="POST" action="{{ route('payroll.adjustments.store', [$run, $item]) }}" class="mt-4 flex flex-wrap items-start gap-2 border-t border-slate-100 pt-3">
                            @csrf
                            <div>
                                <input name="amount" value="{{ \App\Support\FieldState::old($errors, 'amount', $adjustBag) }}" required inputmode="decimal" placeholder="Adjustment amount" aria-label="Adjustment amount" {!! $field('amount', $adjustBag) !!} class="w-44 rounded-lg border-slate-300 text-sm">
                                <x-field-error name="amount" :bag="$adjustBag" />
                            </div>
                            <div class="min-w-64 flex-1">
                                <input name="reason" value="{{ \App\Support\FieldState::old($errors, 'reason', $adjustBag) }}" required maxlength="1000" placeholder="Reason" aria-label="Adjustment reason" {!! $field('reason', $adjustBag) !!} class="w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="reason" :bag="$adjustBag" />
                            </div>
                            <button class="btn btn-quiet">Record separate adjustment</button>
                        </form>
                    @endif
                </article>
            @empty
                <div class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">
                    No employees in this period yet.@if ($canEdit && $isDraft) Use <span class="font-medium text-ink">Add all branch employees</span> or add one by code.@endif
                </div>
            @endforelse
        </div>
        {{ $items->links() }}
    </div>
@endsection
