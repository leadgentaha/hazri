@extends('layouts.app')

@section('title', 'Payroll')
@section('heading', 'Payroll ledger')

@section('content')
    <div class="space-y-6">
        @if (session('status'))
            <div role="status" class="rounded-lg border border-hazri-100 bg-hazri-50 px-4 py-3 text-sm text-hazri-800">{{ session('status') }}</div>
        @endif
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm leading-6 text-amber-950">
            <strong>Payroll:</strong> salary covers 30 days including the allowed off days (4 Sundays by default). For a one-month period,
            <em>Calculate</em> adds basic salary and allowances, and deducts off days beyond the allowance and late arrivals at basic ÷ 30,
            using each branch's rules below. Manual adjustments (extra pay or deductions) can be added to any employee and are kept when recalculating.
            Tax, statutory, overtime and advance deductions are not calculated. Check the lines before approval and finalization.
        </div>
        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
                <ul class="list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if (auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold">Create a draft period</h2>
                <form method="POST" action="{{ route('payroll.runs.store') }}" class="mt-4 grid gap-4 sm:grid-cols-4">
                    @csrf
                    <label class="text-sm font-medium">Branch
                        <select name="branch_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm font-medium">Period starts
                        <input type="date" name="period_starts_on" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <label class="text-sm font-medium">Period ends
                        <input type="date" name="period_ends_on" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    </label>
                    <div class="flex items-end"><button class="rounded-lg bg-hazri-700 px-4 py-2 text-sm font-semibold text-white hover:bg-hazri-800">Create draft</button></div>
                </form>
            </section>
        @endif

        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold">Attendance and payroll rules</h2>
            <p class="mt-1 text-sm text-slate-600">Applied when a draft payroll period is calculated. Changes do not alter periods that were already calculated until you calculate again.</p>
            <div class="mt-4 space-y-4">
                @foreach ($branches as $branch)
                    @php($policy = $policies[$branch->id])
                    @if (auth()->user()->can('payroll.policy.manage'))
                        <form method="POST" action="{{ route('payroll.policies.update', $branch) }}" class="grid gap-3 rounded-lg border border-slate-100 p-4 sm:grid-cols-3 lg:grid-cols-6">
                            @csrf @method('PUT')
                            <p class="font-medium sm:col-span-3 lg:col-span-6">{{ $branch->name }}@unless ($policy->exists) <span class="text-xs font-normal text-slate-500">(default rules, not yet saved)</span>@endunless</p>
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="auto_absent_enabled" value="1" @checked($policy->auto_absent_enabled) class="rounded border-slate-300"> Day with no entry = off day</label>
                            <label class="text-sm font-medium">Off status codes
                                <input name="off_status_codes" value="{{ $policy->off_status_codes }}" maxlength="120" placeholder="absent,off,leave" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            </label>
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="late_deduction_enabled" value="1" @checked($policy->late_deduction_enabled) class="rounded border-slate-300"> Late deduction on</label>
                            <label class="text-sm font-medium">Lates per deducted day
                                <input type="number" name="lates_per_deducted_day" min="1" max="31" value="{{ $policy->lates_per_deducted_day }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            </label>
                            <label class="text-sm font-medium">Allowed off days / month
                                <input name="allowed_off_days_per_month" inputmode="decimal" value="{{ rtrim(rtrim((string) $policy->allowed_off_days_per_month, '0'), '.') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            </label>
                            <label class="text-sm font-medium">Day rate = basic ÷
                                <input type="number" name="daily_rate_divisor" min="1" max="31" value="{{ $policy->daily_rate_divisor }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            </label>
                            <div class="sm:col-span-3 lg:col-span-6"><button class="rounded-lg border px-3 py-2 text-sm font-medium">Save rules</button></div>
                        </form>
                    @else
                        <p class="text-sm text-slate-700"><span class="font-medium">{{ $branch->name }}:</span>
                            day with no entry {{ $policy->auto_absent_enabled ? 'counts as an off day' : 'is only flagged' }} ·
                            late deduction {{ $policy->late_deduction_enabled ? 'on, every '.$policy->lates_per_deducted_day.' lates = 1 day' : 'off' }} ·
                            {{ rtrim(rtrim((string) $policy->allowed_off_days_per_month, '0'), '.') }} allowed off day(s)/month ·
                            day rate = basic ÷ {{ $policy->daily_rate_divisor }}</p>
                    @endif
                @endforeach
            </div>
        </section>

        @forelse ($runs as $run)
            <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <div>
                    <h2 class="font-semibold">{{ $run->branch->name }} · {{ $run->period_starts_on->format('M j, Y') }} – {{ $run->period_ends_on->format('M j, Y') }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $run->items_count }} employee(s) · Status: <span class="font-semibold capitalize">{{ $run->status }}</span></p>
                </div>
                <a href="{{ route('payroll.runs.show', $run) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-hazri-800 hover:bg-hazri-50">Open payroll period</a>
            </section>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">No payroll periods have been created.</p>
        @endforelse
        {{ $runs->links() }}
    </div>
@endsection
