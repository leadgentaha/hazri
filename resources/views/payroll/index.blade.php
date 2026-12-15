@extends('layouts.app')

@section('title', 'Payroll')
@section('heading', 'Payroll ledger')

@section('content')
    @php
        $me = auth()->user();
        $canCreate = $me->can('payroll.create') && $canSeeSalary;
        $field = fn (string $name) => \App\Support\FieldState::attributes($errors, $name);
        $createFailed = $errors->hasAny(['branch_id', 'range', 'period_month', 'period_starts_on', 'period_ends_on']);
        $range = old('range', 'month');
        $activeFilters = collect($filters)->except('sort')->filter(fn ($value) => $value !== null && $value !== '');
        $branchNames = $branches->pluck('name', 'id');
    @endphp

    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('payroll.partials.tabs', ['current' => 'index'])
            @if ($canCreate)
                <button type="button" data-dialog-open="new-period" class="btn btn-primary">
                    <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                    New period
                </button>
            @endif
        </div>

        <form method="GET" action="{{ route('payroll.index') }}" data-auto-submit class="flex flex-wrap items-end gap-3 rounded-xl border border-rule bg-white p-3">
            <div class="min-w-48 flex-1">
                <label for="filter-search" class="sr-only">Search branch</label>
                <input id="filter-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search branch name or code" maxlength="100" class="w-full rounded-lg border-slate-300 text-sm">
            </div>
            <div>
                <label for="filter-branch" class="sr-only">Branch</label>
                <select id="filter-branch" name="branch_id" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All branches</option>
                    @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((int) ($filters['branch_id'] ?? 0) === $branch->id)>{{ $branch->name }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="filter-status" class="sr-only">Status</label>
                <select id="filter-status" name="status" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All statuses</option>
                    @foreach (\App\Http\Controllers\PayrollController::STATUSES as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="filter-year" class="sr-only">Year</label>
                <select id="filter-year" name="year" class="rounded-lg border-slate-300 text-sm">
                    <option value="">All years</option>
                    @foreach ($years as $year)<option value="{{ $year }}" @selected((int) ($filters['year'] ?? 0) === $year)>{{ $year }}</option>@endforeach
                </select>
            </div>
            <div>
                <label for="filter-sort" class="sr-only">Sort</label>
                <select id="filter-sort" name="sort" class="rounded-lg border-slate-300 text-sm">
                    <option value="newest" @selected($filters['sort'] === 'newest')>Newest first</option>
                    <option value="oldest" @selected($filters['sort'] === 'oldest')>Oldest first</option>
                    @if ($canSeeSalary)<option value="net" @selected($filters['sort'] === 'net')>Highest net pay</option>@endif
                </select>
            </div>
            <noscript><button class="btn btn-quiet">Apply</button></noscript>
        </form>

        @if ($activeFilters->isNotEmpty())
            <div class="flex flex-wrap items-center gap-2 text-sm" aria-label="Active filters">
                <span class="text-ink-soft">{{ $runs->total() }} {{ $runs->total() === 1 ? 'period' : 'periods' }} match</span>
                @foreach ($activeFilters as $key => $value)
                    @php
                        $chip = match ($key) {
                            'branch_id' => $branchNames[(int) $value] ?? 'Branch',
                            'status' => ucfirst($value),
                            'search' => '“'.$value.'”',
                            default => $value,
                        };
                    @endphp
                    <a href="{{ route('payroll.index', array_filter([...request()->except('page'), $key => null])) }}"
                        class="inline-flex items-center gap-1 rounded-full border border-rule bg-white px-2.5 py-0.5 text-ink hover:border-slate-300"
                        aria-label="Remove filter {{ $chip }}">{{ $chip }} <span aria-hidden="true" class="text-ink-soft">×</span></a>
                @endforeach
                <a href="{{ route('payroll.index') }}" class="font-medium text-hazri-800 underline underline-offset-2">Clear all</a>
            </div>
        @endif

        @if ($runs->isEmpty())
            <div class="rounded-xl border border-rule bg-white px-6 py-12 text-center">
                @if ($activeFilters->isNotEmpty())
                    <p class="font-semibold">No periods match these filters.</p>
                    <a href="{{ route('payroll.index') }}" class="mt-3 inline-block text-sm font-semibold text-hazri-800 underline underline-offset-2">Clear filters</a>
                @else
                    <p class="font-semibold">No payroll periods yet.</p>
                    @if ($canCreate)
                        <button type="button" data-dialog-open="new-period" class="btn btn-primary mt-4">Create the first period</button>
                    @endif
                @endif
            </div>
        @else
            <div class="overflow-hidden rounded-xl border border-rule bg-white">
                <table class="w-full text-sm">
                    <thead class="border-b border-rule bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-ink-soft max-md:hidden">
                        <tr>
                            <th scope="col" class="px-4 py-2.5">Branch</th>
                            <th scope="col" class="px-4 py-2.5">Period</th>
                            <th scope="col" class="px-4 py-2.5 text-right">People</th>
                            @if ($canSeeSalary)<th scope="col" class="px-4 py-2.5 text-right">Net pay</th>@endif
                            <th scope="col" class="px-4 py-2.5">Status</th>
                            <th scope="col" class="px-4 py-2.5">Next</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rule">
                        @foreach ($runs as $run)
                            @php
                                $next = \App\Support\PayrollNextStep::for($run, $me);
                                $url = route('payroll.runs.show', $run);
                                $wholeMonth = $run->period_starts_on->isSameDay($run->period_starts_on->copy()->startOfMonth())
                                    && $run->period_ends_on->isSameDay($run->period_starts_on->copy()->endOfMonth());
                                $label = $wholeMonth ? $run->period_starts_on->format('F Y') : $run->period_starts_on->format('j M').' – '.$run->period_ends_on->format('j M Y');
                            @endphp
                            <tr class="group relative hover:bg-hazri-50/60 max-md:grid max-md:grid-cols-[1fr_auto] max-md:gap-x-3 max-md:gap-y-1 max-md:px-4 max-md:py-3">
                                <td class="px-4 py-3 font-medium max-md:p-0">
                                    <a href="{{ $url }}" class="after:absolute after:inset-0 focus-visible:outline-none">{{ $run->branch->name }}</a>
                                </td>
                                <td class="px-4 py-3 max-md:col-start-1 max-md:row-start-2 max-md:p-0 max-md:text-ink-soft">{{ $label }}</td>
                                <td class="px-4 py-3 text-right tabular max-md:hidden">{{ $run->items_count }}</td>
                                @if ($canSeeSalary)
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium tabular max-md:col-start-2 max-md:row-start-2 max-md:p-0">
                                        @if ($run->items_count > 0)
                                            {{-- One currency shows its code; mixed currencies are not added up into one figure. --}}
                                            @if ($run->items_min_currency_code === $run->items_max_currency_code)
                                                <span class="text-xs font-normal text-ink-soft">{{ $run->items_min_currency_code }}</span> {{ number_format((float) $run->items_sum_net_total, 2) }}
                                            @else
                                                <span class="font-normal text-ink-soft">Mixed currencies</span>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                @endif
                                <td class="px-4 py-3 max-md:col-start-2 max-md:row-start-1 max-md:p-0 max-md:text-right"><x-stamp :status="$run->status" /></td>
                                <td class="px-4 py-3 max-md:col-span-2 max-md:p-0">
                                    @if ($next['actionable'])
                                        <span class="inline-flex items-center gap-1 font-semibold text-hazri-800">{{ $next['label'] }} <span aria-hidden="true">→</span></span>
                                    @else
                                        <span class="text-ink-soft">{{ $next['label'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $runs->links() }}
        @endif
    </div>

    @if ($canCreate)
        <dialog id="new-period" data-dialog @if ($createFailed) data-open-on-load @endif aria-labelledby="new-period-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('payroll.runs.store') }}" class="flex h-full flex-col" data-period-form>
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <h2 id="new-period-title" class="text-base font-semibold">New payroll period</h2>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>
                <div class="flex-1 space-y-5 overflow-y-auto px-5 py-5">
                    <div>
                        <label for="run-branch" class="text-sm font-medium">Branch</label>
                        <select id="run-branch" name="branch_id" required {!! $field('branch_id') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($branches as $branch)<option value="{{ $branch->id }}" @selected((int) old('branch_id', $filters['branch_id'] ?? 0) === $branch->id)>{{ $branch->name }}</option>@endforeach
                        </select>
                        <x-field-error name="branch_id" />
                    </div>

                    <fieldset>
                        <legend class="text-sm font-medium">Covers</legend>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-rule px-3 py-2 text-sm has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                <input type="radio" name="range" value="month" @checked($range === 'month') data-range> A whole month
                            </label>
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-rule px-3 py-2 text-sm has-[:checked]:border-hazri-600 has-[:checked]:bg-hazri-50">
                                <input type="radio" name="range" value="custom" @checked($range === 'custom') data-range> Custom dates
                            </label>
                        </div>
                    </fieldset>

                    <div data-range-panel="month" @if ($range !== 'month') hidden @endif>
                        <label for="run-month" class="text-sm font-medium">Month</label>
                        <input id="run-month" type="month" name="period_month" value="{{ old('period_month', $suggestedMonth) }}" {!! $field('period_month') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="period_month" />
                        <p class="mt-1.5 text-xs text-ink-soft" data-month-summary></p>
                    </div>

                    <div data-range-panel="custom" class="grid grid-cols-2 gap-3" @if ($range !== 'custom') hidden @endif>
                        <div>
                            <label for="run-starts" class="text-sm font-medium">First day</label>
                            <input id="run-starts" type="date" name="period_starts_on" value="{{ old('period_starts_on') }}" {!! $field('period_starts_on') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="period_starts_on" />
                        </div>
                        <div>
                            <label for="run-ends" class="text-sm font-medium">Last day</label>
                            <input id="run-ends" type="date" name="period_ends_on" value="{{ old('period_ends_on') }}" {!! $field('period_ends_on') !!} class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="period_ends_on" />
                        </div>
                        <p class="col-span-2 text-xs text-ink-soft">Calculating from attendance needs a whole calendar month. Custom periods are filled in by hand.</p>
                    </div>
                </div>
                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button class="btn btn-primary">Create draft</button>
                </footer>
            </form>
        </dialog>
    @endif
@endsection
