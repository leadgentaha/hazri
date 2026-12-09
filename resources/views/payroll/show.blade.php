@extends('layouts.app')

@section('title', 'Payroll period')
@section('heading', 'Payroll period')

@section('content')
    <div class="space-y-6">
        <a href="{{ route('payroll.index') }}" class="text-sm text-teal-800 underline">Back to payroll periods</a>
        @if (session('status'))
            <div role="status" class="rounded-lg border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
            Manual ledger only. The system does not apply salary-frequency, attendance, leave, advance, tax, statutory, or overtime rules.
            Review the entered components and local policy before approval and finalization.
        </div>
        <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5">
            <div>
                <h2 class="font-semibold">{{ $run->branch->name }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ $run->period_starts_on->format('M j, Y') }} – {{ $run->period_ends_on->format('M j, Y') }} · {{ $run->items_count }} employee(s)</p>
                <p class="mt-1 text-sm">Status: <span class="font-semibold capitalize">{{ $run->status }}</span>@if ($run->paid_on) · Paid on {{ $run->paid_on->format('M j, Y') }}@endif</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($run->status === 'draft' && auth()->user()->can('payroll.review') && auth()->user()->can('employees.salary.view'))
                    <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'review']) }}">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Submit for review</button></form>
                @elseif ($run->status === 'reviewed' && auth()->user()->can('payroll.approve') && auth()->user()->can('employees.salary.view'))
                    <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'approve']) }}">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Approve</button></form>
                @elseif ($run->status === 'approved' && auth()->user()->can('payroll.finalize') && auth()->user()->can('employees.salary.view'))
                    <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'finalize']) }}">@csrf<button class="rounded-lg border px-3 py-2 text-sm">Finalize</button></form>
                @elseif ($run->status === 'finalized' && auth()->user()->can('payroll.mark-paid') && auth()->user()->can('employees.salary.view'))
                    <form method="POST" action="{{ route('payroll.runs.transition', [$run, 'paid']) }}" class="flex gap-2">@csrf
                        <input type="date" name="paid_on" required aria-label="Payment date" class="rounded-lg border-slate-300 text-sm">
                        <button class="rounded-lg border px-3 py-2 text-sm">Mark paid</button>
                    </form>
                @endif
            </div>
        </section>

        @if (auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
            @if ($run->status === 'draft')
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
                        @if (in_array($run->status, ['finalized', 'paid'], true) && auth()->user()->can('payroll.print') && auth()->user()->can('employees.salary.view') && auth()->user()->can('employees.salary.print'))
                            <a class="text-sm text-teal-800 underline" href="{{ route('payroll.slip', [$run, $item]) }}">Download payslip</a>
                        @endif
                    </div>
                    @if ($run->status === 'draft')
                        <div class="mt-4 space-y-2">
                            @foreach ($item->components as $component)
                                <div class="flex items-center justify-between gap-3 text-sm text-slate-700">
                                    <span>{{ ucfirst($component->component_type) }} · {{ $component->name }} · {{ $item->currency_code }} {{ number_format((float) $component->amount, 2) }}</span>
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
                                    <input name="name" required maxlength="100" placeholder="Component name" aria-label="Component name" class="rounded-lg border-slate-300 text-sm">
                                    <input name="amount" required inputmode="decimal" placeholder="Amount" aria-label="Component amount" class="rounded-lg border-slate-300 text-sm">
                                    <button class="rounded-lg border px-3 py-2 text-sm">Add component</button>
                                    <input name="notes" maxlength="1000" placeholder="Private note (optional)" aria-label="Private note" class="rounded-lg border-slate-300 text-sm sm:col-span-4">
                                </form>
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
