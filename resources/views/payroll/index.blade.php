@extends('layouts.app')

@section('title', 'Payroll')
@section('heading', 'Payroll ledger')

@section('content')
    @php($field = fn (string $name, string $bag = 'default') => \App\Support\FieldState::attributes($errors, $name, $bag))
    <div class="space-y-6">
        @if (auth()->user()->can('payroll.create') && auth()->user()->can('employees.salary.view'))
            <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold">Create a draft period</h2>
                <form method="POST" action="{{ route('payroll.runs.store') }}" class="mt-4 grid items-start gap-4 sm:grid-cols-4">
                    @csrf
                    <div>
                        <label for="run-branch" class="text-sm font-medium">Branch</label>
                        <select id="run-branch" name="branch_id" required {!! $field('branch_id') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>@endforeach
                        </select>
                        <x-field-error name="branch_id" />
                    </div>
                    <div>
                        <label for="run-starts" class="text-sm font-medium">Period starts</label>
                        <input id="run-starts" type="date" name="period_starts_on" value="{{ old('period_starts_on') }}" required {!! $field('period_starts_on') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="period_starts_on" />
                    </div>
                    <div>
                        <label for="run-ends" class="text-sm font-medium">Period ends</label>
                        <input id="run-ends" type="date" name="period_ends_on" value="{{ old('period_ends_on') }}" required {!! $field('period_ends_on') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="period_ends_on" />
                    </div>
                    <div class="sm:pt-6"><button class="btn btn-primary w-full sm:w-auto">Create draft</button></div>
                </form>
            </section>
        @endif

        <section id="rules" class="scroll-mt-24 rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="font-semibold">Attendance and payroll rules</h2>
            <p class="mt-1 text-sm text-slate-600">Applied when a draft payroll period is calculated. Changes do not alter periods that were already calculated until you calculate again.</p>
            <div class="mt-4 space-y-4">
                @foreach ($branches as $branch)
                    @php($policy = $policies[$branch->id])
                    @if (auth()->user()->can('payroll.policy.manage'))
                        @php($bag = 'policy'.$branch->id)
                        @php($failed = $errors->getBag($bag)->any())
                        <form method="POST" action="{{ route('payroll.policies.update', $branch) }}" class="grid items-start gap-3 rounded-lg border border-slate-100 p-4 sm:grid-cols-3 lg:grid-cols-6">
                            @csrf @method('PUT')
                            <p class="font-medium sm:col-span-3 lg:col-span-6">{{ $branch->name }}@unless ($policy->exists) <span class="text-xs font-normal text-slate-500">(default rules, not yet saved)</span>@endunless</p>
                            <label class="flex items-center gap-2 text-sm sm:pt-6"><input type="checkbox" name="auto_absent_enabled" value="1" @checked($failed ? (bool) old('auto_absent_enabled') : $policy->auto_absent_enabled) class="rounded border-slate-300"> Day with no entry = off day</label>
                            <div>
                                <label for="{{ $bag }}-codes" class="text-sm font-medium">Off status codes</label>
                                <input id="{{ $bag }}-codes" name="off_status_codes" value="{{ $failed ? old('off_status_codes') : $policy->off_status_codes }}" maxlength="120" placeholder="absent,off,leave" {!! $field('off_status_codes', $bag) !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="off_status_codes" :bag="$bag" />
                            </div>
                            <label class="flex items-center gap-2 text-sm sm:pt-6"><input type="checkbox" name="late_deduction_enabled" value="1" @checked($failed ? (bool) old('late_deduction_enabled') : $policy->late_deduction_enabled) class="rounded border-slate-300"> Late deduction on</label>
                            <div>
                                <label for="{{ $bag }}-lates" class="text-sm font-medium">Lates per deducted day</label>
                                <input id="{{ $bag }}-lates" type="number" name="lates_per_deducted_day" min="1" max="31" value="{{ $failed ? old('lates_per_deducted_day') : $policy->lates_per_deducted_day }}" required {!! $field('lates_per_deducted_day', $bag) !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="lates_per_deducted_day" :bag="$bag" />
                            </div>
                            <div>
                                <label for="{{ $bag }}-off" class="text-sm font-medium">Allowed off days / month</label>
                                <input id="{{ $bag }}-off" name="allowed_off_days_per_month" inputmode="decimal" value="{{ $failed ? old('allowed_off_days_per_month') : rtrim(rtrim((string) $policy->allowed_off_days_per_month, '0'), '.') }}" required {!! $field('allowed_off_days_per_month', $bag) !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="allowed_off_days_per_month" :bag="$bag" />
                            </div>
                            <div>
                                <label for="{{ $bag }}-divisor" class="text-sm font-medium">Day rate = basic ÷</label>
                                <input id="{{ $bag }}-divisor" type="number" name="daily_rate_divisor" min="1" max="31" value="{{ $failed ? old('daily_rate_divisor') : $policy->daily_rate_divisor }}" required {!! $field('daily_rate_divisor', $bag) !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="daily_rate_divisor" :bag="$bag" />
                            </div>
                            <div class="sm:col-span-3 lg:col-span-6"><button class="btn btn-quiet">Save rules</button></div>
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
                    <p class="mt-1 text-sm text-slate-600">{{ $run->items_count }} employee(s) · <x-stamp :status="$run->status" /></p>
                </div>
                <a href="{{ route('payroll.runs.show', $run) }}" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-hazri-800 hover:bg-hazri-50">Open payroll period</a>
            </section>
        @empty
            <p class="rounded-xl border border-slate-200 bg-white p-6 text-sm text-slate-600">No payroll periods have been created.</p>
        @endforelse
        {{ $runs->links() }}
    </div>
@endsection
