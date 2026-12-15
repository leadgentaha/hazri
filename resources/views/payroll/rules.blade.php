@extends('layouts.app')

@section('title', 'Payroll rules')
@section('heading', 'Payroll ledger')

@section('content')
    @php
        $canManage = auth()->user()->can('payroll.policy.manage');
        $field = fn (string $name, string $bag) => \App\Support\FieldState::attributes($errors, $name, $bag);
        $days = fn ($value) => rtrim(rtrim((string) $value, '0'), '.');
    @endphp

    <div class="space-y-5">
        @include('payroll.partials.tabs', ['current' => 'rules'])
        <p class="max-w-3xl text-sm text-ink-soft">Each branch's rules are applied when a draft period is calculated. Periods already calculated keep their figures until they are calculated again.</p>

        @forelse ($branches as $branch)
            @php
                $policy = $policies[$branch->id];
                $bag = 'policy'.$branch->id;
                $failed = $errors->getBag($bag)->any();
                $value = fn (string $name, $saved) => $failed ? old($name) : $saved;
                $options = $statusOptions->get($branch->id, collect());
                $savedCodes = $failed ? array_filter(explode(',', (string) (is_array(old('off_status_codes')) ? implode(',', old('off_status_codes')) : old('off_status_codes')))) : $policy->offStatusCodes();
                // Codes saved on the policy that are no longer an attendance status stay visible so saving never drops them silently.
                $orphanCodes = array_values(array_diff($savedCodes, $options->pluck('code')->map(fn ($code) => strtolower($code))->all()));
                $preview = collect([
                    'Day rate = basic ÷ '.$value('daily_rate_divisor', $policy->daily_rate_divisor),
                    $days($value('allowed_off_days_per_month', $policy->allowed_off_days_per_month)).' off day(s) a month allowed',
                    ($failed ? (bool) old('late_deduction_enabled') : $policy->late_deduction_enabled)
                        ? 'every '.$value('lates_per_deducted_day', $policy->lates_per_deducted_day).' late arrival(s) deduct 1 day'
                        : 'no late deduction',
                    ($failed ? (bool) old('auto_absent_enabled') : $policy->auto_absent_enabled)
                        ? 'a day with no entry counts as an off day'
                        : 'a day with no entry is only flagged',
                ])->implode(' · ');
            @endphp
            <section class="rounded-xl border border-rule bg-white" aria-labelledby="rules-{{ $branch->id }}">
                <header class="flex flex-wrap items-center justify-between gap-2 border-b border-rule px-5 py-3">
                    <h2 id="rules-{{ $branch->id }}" class="scroll-mt-24 font-semibold">{{ $branch->name }}</h2>
                    @unless ($policy->exists)<x-stamp status="default">Default</x-stamp>@endunless
                </header>

                @if ($canManage)
                    <form method="POST" action="{{ route('payroll.policies.update', $branch) }}" data-rule-form class="space-y-5 px-5 py-4">
                        @csrf @method('PUT')
                        <div class="grid gap-5 md:grid-cols-2">
                            <fieldset class="space-y-3">
                                <legend class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Pay</legend>
                                <div>
                                    <label for="{{ $bag }}-divisor" class="text-sm font-medium">Daily rate: basic salary divided by</label>
                                    <div class="mt-1 flex items-center gap-2">
                                        <input id="{{ $bag }}-divisor" type="number" name="daily_rate_divisor" min="1" max="31" value="{{ $value('daily_rate_divisor', $policy->daily_rate_divisor) }}" required data-rule="divisor" {!! $field('daily_rate_divisor', $bag) !!} class="w-24 rounded-lg border-slate-300 text-sm">
                                        <span class="text-sm text-ink-soft">days</span>
                                    </div>
                                    <x-field-error name="daily_rate_divisor" :bag="$bag" />
                                </div>
                                <div>
                                    <label for="{{ $bag }}-off" class="text-sm font-medium">Off days allowed each month</label>
                                    <input id="{{ $bag }}-off" name="allowed_off_days_per_month" inputmode="decimal" value="{{ $failed ? old('allowed_off_days_per_month') : $days($policy->allowed_off_days_per_month) }}" required data-rule="allowed" {!! $field('allowed_off_days_per_month', $bag) !!} class="mt-1 block w-24 rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="allowed_off_days_per_month" :bag="$bag" />
                                </div>
                            </fieldset>

                            <fieldset class="space-y-3">
                                <legend class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Lateness</legend>
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="late_deduction_enabled" value="1" data-rule="late-on" @checked($failed ? (bool) old('late_deduction_enabled') : $policy->late_deduction_enabled) class="rounded border-slate-300">
                                    Deduct a day for repeated late arrivals
                                </label>
                                <div>
                                    <label for="{{ $bag }}-lates" class="text-sm font-medium">Late arrivals per deducted day</label>
                                    <input id="{{ $bag }}-lates" type="number" name="lates_per_deducted_day" min="1" max="31" value="{{ $value('lates_per_deducted_day', $policy->lates_per_deducted_day) }}" required data-rule="lates" {!! $field('lates_per_deducted_day', $bag) !!} class="mt-1 block w-24 rounded-lg border-slate-300 text-sm">
                                    <x-field-error name="lates_per_deducted_day" :bag="$bag" />
                                </div>
                            </fieldset>
                        </div>

                        <fieldset class="space-y-3">
                            <legend class="text-xs font-semibold uppercase tracking-wide text-ink-soft">Off days</legend>
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="auto_absent_enabled" value="1" data-rule="no-entry" @checked($failed ? (bool) old('auto_absent_enabled') : $policy->auto_absent_enabled) class="rounded border-slate-300">
                                A day with no attendance entry counts as an off day
                            </label>
                            <div>
                                <p class="text-sm font-medium" id="{{ $bag }}-codes-label">Attendance statuses that count as an off day</p>
                                @if ($options->isEmpty() && $orphanCodes === [])
                                    <p class="mt-1 text-sm text-ink-soft">This branch has no attendance statuses yet. Add them on the Shifts page.</p>
                                @else
                                    <div class="mt-2 flex flex-wrap gap-2" role="group" aria-labelledby="{{ $bag }}-codes-label">
                                        @foreach ($options as $option)
                                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-rule px-3 py-1.5 text-sm has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                                <input type="checkbox" name="off_status_codes[]" value="{{ strtolower($option->code) }}" @checked(in_array(strtolower($option->code), $savedCodes, true)) class="rounded border-slate-300">
                                                {{ $option->label }}
                                            </label>
                                        @endforeach
                                        @foreach ($orphanCodes as $code)
                                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-slate-300 px-3 py-1.5 text-sm has-[:checked]:bg-hazri-50" title="Saved on these rules, but no current attendance status uses this code">
                                                <input type="checkbox" name="off_status_codes[]" value="{{ $code }}" checked class="rounded border-slate-300">
                                                <span><span class="font-mono text-xs">{{ $code }}</span> <span class="text-ink-soft">(not in use)</span></span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                                <x-field-error name="off_status_codes" :bag="$bag" />
                            </div>
                        </fieldset>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-rule pt-4">
                            <p class="text-sm text-ink" aria-live="polite"><span class="font-medium">In short:</span> <span data-rule-preview>{{ $preview }}</span></p>
                            <button class="btn btn-primary">Save rules</button>
                        </div>
                    </form>
                @else
                    <p class="px-5 py-4 text-sm text-ink">{{ $preview }}@if ($policy->offStatusCodes() !== []) · off statuses: {{ $options->whereIn('code', $policy->offStatusCodes())->pluck('label')->implode(', ') ?: implode(', ', $policy->offStatusCodes()) }}@endif</p>
                @endif
            </section>
        @empty
            <p class="rounded-xl border border-rule bg-white p-6 text-sm text-ink-soft">No branches are visible to you.</p>
        @endforelse
    </div>
@endsection
