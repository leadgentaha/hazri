@extends('layouts.app')

@section('title', 'Hiring')
@section('heading', 'Hiring & recruitment budgets')

@section('content')
    @php
        $me = auth()->user();
        $canManageCandidates = $me->can('hiring.manage');
        $canManageBudgets = $me->can('hiring-budget.manage');

        $candField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'candidate');
        $candOld = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, 'candidate', $default);
        $candFailed = $errors->getBag('candidate')->any();

        $budgetField = fn (string $name) => \App\Support\FieldState::attributes($errors, $name, 'budget');
        $budgetOld = fn (string $name, $default = '') => \App\Support\FieldState::old($errors, $name, 'budget', $default);
        $budgetFailed = $errors->getBag('budget')->any();

        $openDetailOnLoad = $openCandidate !== null && (
            session()->has('open_candidate_id')
            || request()->filled('candidate')
            || $errors->getBag('candidateEdit')->any()
            || $errors->getBag('interview')->any()
            || $errors->getBag('document')->any()
            || $errors->getBag('convert')->any()
        );
    @endphp

    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            @include('hiring.partials.tabs')

            <div class="flex flex-wrap gap-2">
                <a href="{{ route('hiring.print', request()->except('page')) }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @if ($tab !== 'budgets' && $canViewCandidates && $candidateStats['total'] > 0)
                    <a href="{{ route('hiring.candidates.export', request()->except('page')) }}" class="btn btn-quiet">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M8 2.5v8M4.5 7 8 10.5 11.5 7M3 13.5h10"/></svg>
                        Export CSV
                    </a>
                @endif
                @if ($canManageBudgets && $tab === 'budgets')
                    <button type="button" data-dialog-open="new-budget-drawer" class="btn btn-primary">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        Submit budget
                    </button>
                @elseif ($canManageCandidates)
                    <button type="button" data-dialog-open="new-candidate-drawer" class="btn btn-primary">
                        <svg aria-hidden="true" class="size-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2"><path d="M8 3v10M3 8h10"/></svg>
                        Add candidate
                    </button>
                @endif
            </div>
        </div>

        @if ($canViewCandidates && ($tab === 'all' || $tab === 'candidates'))
            @include('hiring.partials.candidates-section')
        @endif

        @if ($canViewBudgets && ($tab === 'all' || $tab === 'budgets'))
            @include('hiring.partials.budgets-section')
        @endif
    </div>

    @if ($canManageCandidates)
        <dialog id="new-candidate-drawer" data-dialog @if ($candFailed) data-open-on-load @endif aria-labelledby="new-candidate-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-lg border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('hiring.candidates.store') }}" class="flex h-full flex-col" data-branch-dept-scope>
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="new-candidate-title" class="text-base font-bold text-ink">Add candidate</h2>
                        <p class="text-xs text-ink-soft">Add an applicant to the recruitment pipeline.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>

                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    <div>
                        <label for="cand-full-name" class="block text-xs font-semibold text-ink">Full name</label>
                        <input id="cand-full-name" name="full_name" maxlength="255" required value="{{ $candOld('full_name') }}" {!! $candField('full_name') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="full_name" bag="candidate" />
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="cand-branch" class="block text-xs font-semibold text-ink">Branch</label>
                            <select id="cand-branch" name="branch_id" required data-branch-select {!! $candField('branch_id') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select branch</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((int) $candOld('branch_id') === $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="branch_id" bag="candidate" />
                        </div>
                        <div>
                            <label for="cand-department" class="block text-xs font-semibold text-ink">Department</label>
                            <select id="cand-department" name="department_id" data-department-select {!! $candField('department_id') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Not assigned</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}" data-branch="{{ $department->branch_id }}" @selected((int) $candOld('department_id') === $department->id)>
                                        {{ $department->branch->name }} · {{ $department->name }}
                                    </option>
                                @endforeach
                            </select>
                            <x-field-error name="department_id" bag="candidate" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="cand-designation" class="block text-xs font-semibold text-ink">Applied position</label>
                            <select id="cand-designation" name="designation_id" required {!! $candField('designation_id') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select position</option>
                                @foreach ($designations as $designation)
                                    <option value="{{ $designation->id }}" @selected((int) $candOld('designation_id') === $designation->id)>{{ $designation->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="designation_id" bag="candidate" />
                        </div>
                        <div>
                            <label for="cand-applied-on" class="block text-xs font-semibold text-ink">Application date</label>
                            <input id="cand-applied-on" type="date" name="applied_on" required value="{{ $candOld('applied_on', today()->format('Y-m-d')) }}" {!! $candField('applied_on') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="applied_on" bag="candidate" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="cand-source" class="block text-xs font-semibold text-ink">Source</label>
                            <input id="cand-source" name="source" maxlength="100" placeholder="Referral, LinkedIn, Direct" value="{{ $candOld('source') }}" {!! $candField('source') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="source" bag="candidate" />
                        </div>
                        <div>
                            <label for="cand-exp" class="block text-xs font-semibold text-ink">Experience (years)</label>
                            <input id="cand-exp" type="number" name="experience_years" min="0" max="99.99" step="0.01" value="{{ $candOld('experience_years') }}" {!! $candField('experience_years') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="experience_years" bag="candidate" />
                        </div>
                    </div>

                    @if ($canViewSensitive)
                        <div class="grid gap-3 border-t border-rule pt-4 sm:grid-cols-2">
                            <div>
                                <label for="cand-email" class="block text-xs font-semibold text-ink">Email (encrypted)</label>
                                <input id="cand-email" type="email" name="email" maxlength="255" value="{{ $candOld('email') }}" {!! $candField('email') !!}
                                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="email" bag="candidate" />
                            </div>
                            <div>
                                <label for="cand-phone" class="block text-xs font-semibold text-ink">Phone (encrypted)</label>
                                <input id="cand-phone" name="phone" maxlength="32" value="{{ $candOld('phone') }}" {!! $candField('phone') !!}
                                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="phone" bag="candidate" />
                            </div>
                            <div>
                                <label for="cand-salary" class="block text-xs font-semibold text-ink">Expected salary</label>
                                <input id="cand-salary" type="number" name="expected_salary" min="0.01" max="999999999999.99" step="0.01" value="{{ $candOld('expected_salary') }}" {!! $candField('expected_salary') !!}
                                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <x-field-error name="expected_salary" bag="candidate" />
                            </div>
                            <div>
                                <label for="cand-currency" class="block text-xs font-semibold text-ink">Currency code</label>
                                <input id="cand-currency" name="currency_code" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" placeholder="PKR" value="{{ $candOld('currency_code') }}" {!! $candField('currency_code') !!}
                                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm uppercase">
                                <x-field-error name="currency_code" bag="candidate" />
                            </div>
                            <div class="sm:col-span-2">
                                <label for="cand-notes" class="block text-xs font-semibold text-ink">Private notes</label>
                                <textarea id="cand-notes" name="notes" maxlength="5000" rows="3" {!! $candField('notes') !!}
                                    class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $candOld('notes') }}</textarea>
                                <x-field-error name="notes" bag="candidate" />
                            </div>
                        </div>
                    @endif
                </div>

                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add to pipeline</button>
                </footer>
            </form>
        </dialog>
    @endif

    @if ($canViewCandidates)
        <dialog id="candidate-detail-drawer" data-dialog @if ($openDetailOnLoad) data-open-on-load @endif aria-labelledby="candidate-detail-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-2xl border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <div data-candidate-drawer-content class="h-full">
                @if ($openCandidate)
                    @include('hiring.partials.candidate-drawer-body', ['candidate' => $openCandidate])
                @else
                    <div class="flex h-full items-center justify-center p-6 text-sm text-ink-soft">
                        Loading candidate details…
                    </div>
                @endif
            </div>
        </dialog>
    @endif

    @if ($canManageBudgets)
        <dialog id="new-budget-drawer" data-dialog @if ($budgetFailed) data-open-on-load @endif aria-labelledby="new-budget-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-lg border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="{{ route('hiring.budgets.store') }}" class="flex h-full flex-col" data-branch-dept-scope>
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="new-budget-title" class="text-base font-bold text-ink">Submit hiring budget</h2>
                        <p class="text-xs text-ink-soft">Request a recruitment budget for a branch and period.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>

                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="budget-branch" class="block text-xs font-semibold text-ink">Branch</label>
                            <select id="budget-branch" name="branch_id" required data-branch-select {!! $budgetField('branch_id') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((int) $budgetOld('branch_id') === $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="branch_id" bag="budget" />
                        </div>
                        <div>
                            <label for="budget-department" class="block text-xs font-semibold text-ink">Department</label>
                            <select id="budget-department" name="department_id" data-department-select {!! $budgetField('department_id') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Any department</option>
                                @foreach ($departments as $department)
                                    <option value="{{ $department->id }}" data-branch="{{ $department->branch_id }}" @selected((int) $budgetOld('department_id') === $department->id)>
                                        {{ $department->branch->name }} · {{ $department->name }}
                                    </option>
                                @endforeach
                            </select>
                            <x-field-error name="department_id" bag="budget" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="budget-designation" class="block text-xs font-semibold text-ink">Role / designation</label>
                            <select id="budget-designation" name="designation_id" {!! $budgetField('designation_id') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Any designation</option>
                                @foreach ($designations as $designation)
                                    <option value="{{ $designation->id }}" @selected((int) $budgetOld('designation_id') === $designation->id)>{{ $designation->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="designation_id" bag="budget" />
                        </div>
                        <div>
                            <label for="budget-currency" class="block text-xs font-semibold text-ink">Currency</label>
                            <input id="budget-currency" name="currency_code" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" required
                                placeholder="PKR" value="{{ $budgetOld('currency_code', 'PKR') }}" {!! $budgetField('currency_code') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm uppercase">
                            <x-field-error name="currency_code" bag="budget" />
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="budget-start" class="block text-xs font-semibold text-ink">Period starts</label>
                            <input id="budget-start" type="date" name="period_starts_on" required value="{{ $budgetOld('period_starts_on') }}" {!! $budgetField('period_starts_on') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="period_starts_on" bag="budget" />
                        </div>
                        <div>
                            <label for="budget-end" class="block text-xs font-semibold text-ink">Period ends</label>
                            <input id="budget-end" type="date" name="period_ends_on" required value="{{ $budgetOld('period_ends_on') }}" {!! $budgetField('period_ends_on') !!}
                                class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="period_ends_on" bag="budget" />
                        </div>
                    </div>

                    <div>
                        <label for="budget-amount" class="block text-xs font-semibold text-ink">Requested amount</label>
                        <input id="budget-amount" type="number" name="requested_amount" min="0.01" step="0.01" required value="{{ $budgetOld('requested_amount') }}" {!! $budgetField('requested_amount') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="requested_amount" bag="budget" />
                    </div>

                    <div>
                        <label for="budget-notes" class="block text-xs font-semibold text-ink">Notes</label>
                        <textarea id="budget-notes" name="notes" maxlength="2000" rows="3" {!! $budgetField('notes') !!}
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ $budgetOld('notes') }}</textarea>
                        <x-field-error name="notes" bag="budget" />
                    </div>
                </div>

                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit budget</button>
                </footer>
            </form>
        </dialog>

        <dialog id="budget-expense-drawer" data-dialog aria-labelledby="budget-expense-title"
            class="drawer m-0 ml-auto h-dvh max-h-none w-full max-w-md border-l border-rule bg-white p-0 text-ink shadow-2xl">
            <form method="POST" action="" data-budget-expense-form class="flex h-full flex-col">
                @csrf
                <header class="flex items-center justify-between border-b border-rule px-5 py-4">
                    <div>
                        <h2 id="budget-expense-title" class="text-base font-bold text-ink">Add budget entry</h2>
                        <p data-budget-expense-subtitle class="text-xs text-ink-soft"></p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">
                        <svg aria-hidden="true" class="size-5" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                    </button>
                </header>

                <div class="flex-1 space-y-4 overflow-y-auto px-5 py-4">
                    <div>
                        <label for="expense-type" class="block text-xs font-semibold text-ink">Entry type</label>
                        <select id="expense-type" name="entry_type" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            <option value="committed">Committed</option>
                            <option value="actual">Actual spend</option>
                        </select>
                    </div>
                    <div>
                        <label for="expense-category" class="block text-xs font-semibold text-ink">Category</label>
                        <input id="expense-category" name="category" maxlength="100" required placeholder="Job advertisement, Agency fee"
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                    </div>
                    <div>
                        <label for="expense-amount" class="block text-xs font-semibold text-ink">Amount</label>
                        <input id="expense-amount" type="number" name="amount" min="0.01" step="0.01" required
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                    </div>
                    <div>
                        <label for="expense-date" class="block text-xs font-semibold text-ink">Incurred on</label>
                        <input id="expense-date" type="date" name="incurred_on" required
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                    </div>
                    <div>
                        <label for="expense-notes" class="block text-xs font-semibold text-ink">Notes</label>
                        <textarea id="expense-notes" name="notes" maxlength="2000" rows="2"
                            class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></textarea>
                    </div>
                </div>

                <footer class="flex justify-end gap-2 border-t border-rule px-5 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit entry</button>
                </footer>
            </form>
        </dialog>
    @endif
@endsection
