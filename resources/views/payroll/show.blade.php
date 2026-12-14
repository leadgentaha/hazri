@extends('layouts.app')

@section('title', 'Payroll period')
@section('heading', 'Payroll period')

@section('content')
    <div class="space-y-6">
        <a href="{{ route('payroll.index') }}" class="text-sm text-hazri-800 underline">Back to payroll periods</a>
        @if (session('status'))
            <div role="status" class="rounded-lg border border-hazri-100 bg-hazri-50 px-4 py-3 text-sm text-hazri-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
            <em>Calculate</em> fills salary and allowance lines, and deducts off days beyond the monthly allowance, days before joining and late arrivals
            at basic ÷ 30, using this branch's payroll rules. Use <em>Add manual adjustment</em> for extra pay or deductions, such as a bonus, or an earning to waive part of a calculated deduction;
            recalculating replaces only calculated lines, so manual adjustments stay. Outstanding advances appear under each employee: choose how much to deduct, and the repayment is recorded when the payroll is finalized. Tax, statutory and overtime are not calculated.
            Review every line before approval and finalization.
        </div>
        <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
            <div>
                <h2 class="font-semibold">{{ $run->branch->name }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $run->period_starts_on->format('M j, Y') }} – {{ $run->period_ends_on->format('M j, Y') }} · {{ $run->items_count }} employee(s)</p>
                <p class="mt-1 text-sm">Status: <span class="font-semibold capitalize">{{ $run->status }}</span>@if ($run->paid_on) · Paid on {{ $run->paid_on->format('M j, Y') }}@endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @php($me = auth()->user())
                @php($canSee = $me->can('employees.salary.view'))
                @php($stepNote = fn (string $text) => '<p class="max-w-xs text-xs text-slate-600">'.e($text).'</p>')
                @if ($run->status === 'draft' && $canSee && $me->can('payroll.review'))
                    @if ((int) $run->created_by === (int) $me->id)
                        {!! $stepNote('Next step: another user with review rights marks this payroll as reviewed. The person who created a payroll cannot review it.') !!}
                    @elseif ((int) $run->items_count === 0)
                        {!! $stepNote('Add employees before this payroll can be reviewed.') !!}
                    @else
                        <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'review']) }}">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Mark as reviewed</button></form>
                    @endif
                @elseif ($run->status === 'reviewed' && $canSee && $me->can('payroll.approve'))
                    @if (in_array((int) $me->id, [(int) $run->created_by, (int) $run->reviewed_by], true))
                        {!! $stepNote('Next step: approval by a different user from the one who created or reviewed this payroll.') !!}
                    @else
                        <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'approve']) }}">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Approve</button></form>
                    @endif
                @elseif ($run->status === 'approved' && $canSee && $me->can('payroll.finalize'))
                    @if ((int) $run->approved_by === (int) $me->id)
                        {!! $stepNote('Next step: finalization by a different user from the approver.') !!}
                    @else
                        <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'finalize']) }}" data-confirm="Finalize this payroll? Totals are locked after this and corrections need separate adjustments.">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Finalize</button></form>
                    @endif
                @elseif ($run->status === 'finalized' && $canSee && $me->can('payroll.mark-paid'))
                    <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'paid']) }}" class="flex gap-2">@csrf
                        <input type="date" name="paid_on" required aria-label="Payment date" class="rounded-lg border-slate-300 text-sm">
                        <button class="rounded-lg border px-3 py-2 text-sm">Mark paid</button>
                    </form>
                @endif
            </div>
        </section>

        @if (auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
            @if ($run->status === 'draft')
                <form method="POST" action="{{ route('payroll.items.store-all', $run) }}" class="mb-3 flex flex-wrap items-center gap-3 rounded-xl border border-hazri-200 bg-hazri-50 p-4">
                    @csrf
                    <button class="rounded-lg bg-hazri-700 px-4 py-2 text-sm font-semibold text-white">Add all branch employees</button>
                    <p class="text-sm text-slate-700">Adds every active employee of {{ $run->branch->name }} who has joined by the period end and has a salary record. People already in this payroll are skipped.</p>
                </form>
                <form method="POST" action="{{ route('payroll.items.store', $run) }}" class="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
                    @csrf
                    <label class="text-sm font-medium">Employee code
                        <input name="employee_code" required maxlength="64" autocomplete="off" class="mt-1 block w-56 rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="text-sm font-medium">Currency
                        <input name="currency_code" value="PKR" maxlength="3" required class="mt-1 block w-24 rounded-lg border-slate-300 text-sm">
                    </label>
                    <button class="rounded-lg bg-slate-800 px-3 py-2 text-sm font-medium text-white">Add employee</button>
                    <p class="w-full text-xs text-slate-600">Employee is looked up within this branch; only the code is needed.</p>
                </form>
                @if ($run->items_count > 0)
                    <form method="POST" action="{{ route('payroll.runs.calculate', $run) }}">@csrf
                        <button class="rounded-lg bg-hazri-700 px-4 py-2 text-sm font-semibold text-white hover:bg-hazri-800">Calculate all employees from attendance</button>
                    </form>
                @endif
            @endif
        @endif

        <div class="space-y-4">
            @forelse ($items as $item)
                <article class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 class="font-medium">{{ $item->employee_snapshot['employee_code'] ?? $item->employee->employee_code }} · {{ $item->employee_snapshot['full_name'] ?? $item->employee->full_name }}</h3>
                            <p class="mt-1 text-sm text-slate-600">
                                Earnings {{ $item->currency_code }} {{ number_format((float) $item->earnings_total, 2) }} ·
                                Deductions {{ $item->currency_code }} {{ number_format((float) $item->deductions_total, 2) }} ·
                                Net {{ $item->currency_code }} {{ number_format((float) $item->net_total, 2) }}
                            </p>
                        </div>
                        @if ($run->status === 'draft' && auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
                            <form method="POST" action="{{ route('payroll.items.calculate', [$run, $item]) }}">@csrf
                                <button class="rounded-lg border border-hazri-700 px-3 py-1.5 text-sm text-hazri-800">{{ $item->calculation_snapshot ? 'Recalculate' : 'Calculate' }}</button>
                            </form>
                        @endif
                        @if (in_array($run->status, ['finalized', 'paid'], true) && auth()->user()->can('payroll.print') && auth()->user()->can('employees.salary.view') && auth()->user()->can('employees.salary.print'))
                            <a class="text-sm text-hazri-800 underline" href="{{ route('payroll.slip', [$run, $item]) }}">Download payslip</a>
                        @endif
                    </div>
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
                    @if ($run->status === 'draft')
                        <div class="mt-4 space-y-2">
                            @foreach ($item->components as $component)
                                <div class="flex items-center justify-between gap-3 text-sm text-slate-700">
                                    <span>{{ ucfirst($component->component_type) }} · {{ $component->name }} · {{ $item->currency_code }} {{ number_format((float) $component->amount, 2) }}@if ($component->source === 'calculated') <span class="ml-1 rounded bg-hazri-50 px-1.5 py-0.5 text-xs text-hazri-800">calculated</span>@elseif (str_starts_with((string) $component->source, 'advance:')) <span class="ml-1 rounded bg-saffron-50 px-1.5 py-0.5 text-xs text-saffron-800">advance</span>@else <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-700">manual</span>@endif</span>
                                    @if (auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
                                        <form method="POST" action="{{ route('payroll.components.destroy', [$run, $item, $component]) }}">@csrf @method('DELETE')
                                            <button class="text-rose-700 underline">Remove</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                            @if (auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
                                <form method="POST" action="{{ route('payroll.components.store', [$run, $item]) }}" class="grid gap-2 pt-2 sm:grid-cols-4">
                                    @csrf
                                    <select name="component_type" required aria-label="Component type" class="rounded-lg border-slate-300 text-sm"><option value="earning">Earning</option><option value="deduction">Deduction</option></select>
                                    <input name="name" required maxlength="100" placeholder="Reason, e.g. Bonus or Sunday worked" aria-label="Adjustment reason" class="rounded-lg border-slate-300 text-sm">
                                    <input name="amount" required inputmode="decimal" placeholder="Amount" aria-label="Component amount" class="rounded-lg border-slate-300 text-sm">
                                    <button class="rounded-lg border px-3 py-2 text-sm">Add manual adjustment</button>
                                    <input name="notes" maxlength="1000" placeholder="Private note (optional)" aria-label="Private note" class="rounded-lg border-slate-300 text-sm sm:col-span-4">
                                </form>
                                @foreach ($openAdvances->get($item->employee_id, collect()) as $advance)
                                    <form method="POST" action="{{ route('payroll.items.advance-deductions.store', [$run, $item]) }}" class="flex flex-wrap items-center gap-2 rounded-lg bg-saffron-50 px-3 py-2">
                                        @csrf
                                        <input type="hidden" name="advance_id" value="{{ $advance->id }}">
                                        <span class="text-sm text-ink">Advance #{{ $advance->id }}: {{ $advance->currency_code }} {{ number_format($advance->outstanding_minor / 100, 2) }} still owed</span>
                                        <input name="amount" required inputmode="decimal" value="{{ number_format($advance->outstanding_minor / 100, 2, '.', '') }}" aria-label="Amount to deduct from advance #{{ $advance->id }}" class="w-32 text-sm">
                                        <button class="btn btn-quiet">Deduct from salary</button>
                                    </form>
                                @endforeach
                            @endif
                        </div>
                    @endif
                    @if (in_array($run->status, ['finalized', 'paid'], true) && auth()->user()->can('payroll.create'))
                        @if ($item->adjustments->isNotEmpty())
                            <ul class="mt-3 border-t border-slate-100 pt-3 text-sm text-slate-600">
                                @foreach ($item->adjustments as $adjustment)
                                    <li>Separate adjustment · {{ $item->currency_code }} {{ number_format((float) $adjustment->amount, 2) }} · {{ $adjustment->reason }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <form method="POST" action="{{ route('payroll.adjustments.store', [$run, $item]) }}" class="mt-4 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
                            @csrf
                            <input name="amount" required inputmode="decimal" placeholder="Adjustment amount" aria-label="Adjustment amount" class="w-44 rounded-lg border-slate-300 text-sm">
                            <input name="reason" required maxlength="1000" placeholder="Reason" aria-label="Adjustment reason" class="min-w-64 flex-1 rounded-lg border-slate-300 text-sm">
                            <button class="rounded-lg border px-3 py-2 text-sm">Record separate adjustment</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">No employees have been added to this draft.</p>
            @endforelse
        </div>
        {{ $items->links() }}
    </div>
@endsection
