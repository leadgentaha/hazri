@extends('layouts.app')

@section('content')
    @php
        $leaveCount = $leaveRequests?->total() ?? 0;
        $pendingLeaves = $leaveRequests ? $leaveRequests->getCollection()->where('status', 'pending')->count() : 0;
        $leaveTypeCount = $leaveTypes->count();
        $holidayCount = $holidays?->total() ?? 0;
        $advanceCount = $advances?->total() ?? 0;
        $pendingAdvances = $advances ? $advances->getCollection()->where('status', 'pending')->count() : 0;

        $leaveError = $errors->hasAny(['employee_id', 'leave_type_id', 'starts_on', 'ends_on', 'reason']) && old('_form') === 'leave_request';
        $leaveTypeError = $errors->hasAny(['branch_id', 'code', 'name', 'is_paid', 'annual_allowance_days', 'accrual_enabled']) && old('_form') === 'leave_type';
        $holidayError = $errors->hasAny(['branch_id', 'holiday_date', 'name', 'category']) && old('_form') === 'holiday';
        $advanceError = $errors->hasAny(['employee_id', 'requested_amount', 'currency_code', 'requested_disbursement_date', 'reason']) && old('_form') === 'advance';
    @endphp

    <div class="space-y-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-ink">Leave &amp; advances</h1>
                <p class="mt-1 text-sm text-ink-soft">Create leave requests, configure branch leave policies, manage holidays, and review salary advances.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('people-operations.print') }}" target="_blank" rel="noopener" class="btn btn-quiet">Print A4</a>
                @can('leaves.view')
                    <a href="{{ route('people-operations.calendar') }}" class="btn btn-quiet">Leave calendar</a>
                @endcan
                @can('leaves.update')
                    <button type="button" data-dialog-open="new-leave-type" class="btn btn-quiet">New leave type</button>
                    <button type="button" data-dialog-open="new-holiday" class="btn btn-quiet">Add holiday</button>
                @endcan
                @can('advances.create')
                    <button type="button" data-dialog-open="new-advance" class="btn btn-quiet">Request advance</button>
                @endcan
                @can('leaves.create')
                    <button type="button" data-dialog-open="new-leave-request" class="btn btn-primary">Create leave</button>
                @endcan
            </div>
        </header>

        {{-- Summary KPI strip --}}
        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @can('leaves.view')
                <div class="rounded-xl border border-rule bg-white p-4">
                    <p class="text-xs font-medium text-ink-soft">Leave requests</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-ink">{{ $leaveCount }}</p>
                    <p class="mt-0.5 text-xs text-ink-soft">{{ $pendingLeaves }} pending on this page</p>
                </div>
                <div class="rounded-xl border border-rule bg-white p-4">
                    <p class="text-xs font-medium text-ink-soft">Leave types</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-ink">{{ $leaveTypeCount }}</p>
                    <p class="mt-0.5 text-xs text-ink-soft">Active branch policies</p>
                </div>
                <div class="rounded-xl border border-rule bg-white p-4">
                    <p class="text-xs font-medium text-ink-soft">Calendar holidays</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-ink">{{ $holidayCount }}</p>
                    <p class="mt-0.5 text-xs text-ink-soft">Public, org &amp; weekly offs</p>
                </div>
            @endcan
            @can('advances.view')
                <div class="rounded-xl border border-rule bg-white p-4">
                    <p class="text-xs font-medium text-ink-soft">Salary advances</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums text-ink">{{ $advanceCount }}</p>
                    <p class="mt-0.5 text-xs text-ink-soft">{{ $pendingAdvances }} pending on this page</p>
                </div>
            @endcan
        </section>

        {{-- Section tabs --}}
        <div class="border-b border-rule">
            <nav class="-mb-px flex flex-wrap gap-6 text-sm" aria-label="People operations sections" data-po-tabs>
                @can('leaves.view')
                    <button type="button" data-po-tab="leaves" class="border-b-2 border-hazri-800 pb-3 font-medium text-hazri-800">
                        Leave requests
                        <span class="ml-1 rounded-full bg-paper px-2 py-0.5 text-xs text-ink-soft">{{ $leaveCount }}</span>
                    </button>
                    <button type="button" data-po-tab="types" class="border-b-2 border-transparent pb-3 font-medium text-ink-soft hover:text-ink">
                        Leave types
                        <span class="ml-1 rounded-full bg-paper px-2 py-0.5 text-xs text-ink-soft">{{ $leaveTypeCount }}</span>
                    </button>
                    <button type="button" data-po-tab="holidays" class="border-b-2 border-transparent pb-3 font-medium text-ink-soft hover:text-ink">
                        Holidays &amp; offs
                        <span class="ml-1 rounded-full bg-paper px-2 py-0.5 text-xs text-ink-soft">{{ $holidayCount }}</span>
                    </button>
                @endcan
                @can('advances.view')
                    <button type="button" data-po-tab="advances" class="border-b-2 border-transparent pb-3 font-medium text-ink-soft hover:text-ink">
                        Salary advances
                        <span class="ml-1 rounded-full bg-paper px-2 py-0.5 text-xs text-ink-soft">{{ $advanceCount }}</span>
                    </button>
                @endcan
            </nav>
        </div>

        {{-- Panel 1: Leave requests --}}
        @can('leaves.view')
            <section data-po-panel="leaves" class="rounded-xl border border-rule bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-ink">Leave requests</h2>
                        <p class="mt-0.5 text-xs text-ink-soft">Submitted leave requests across your visible branches. Overlapping pending or approved dates are blocked automatically.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="search" id="leave-search" placeholder="Search employee or type…" class="w-48 rounded-lg border-slate-300 text-sm">
                        <select id="leave-status-filter" class="rounded-lg border-slate-300 text-sm">
                            <option value="">All statuses</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                        @can('leaves.create')
                            <button type="button" data-dialog-open="new-leave-request" class="btn btn-primary">Create leave</button>
                        @endcan
                    </div>
                </div>

                @if ($leaveTypeCount === 0)
                    <div class="mx-5 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <span>No active leave types are configured yet. Create at least one leave type before submitting a leave request.</span>
                        @can('leaves.update')
                            <button type="button" data-dialog-open="new-leave-type" class="btn btn-quiet">Create leave type</button>
                        @endcan
                    </div>
                @endif

                <div class="overflow-x-auto px-5 py-4">
                    <table class="min-w-full divide-y divide-rule text-left text-sm" id="leave-requests-table">
                        <thead>
                            <tr class="text-xs font-medium uppercase tracking-wider text-ink-soft">
                                <th class="pb-3 pr-4">Employee</th>
                                <th class="pb-3 pr-4">Branch</th>
                                <th class="pb-3 pr-4">Leave type &amp; reason</th>
                                <th class="pb-3 pr-4">Dates</th>
                                <th class="pb-3 pr-4">Status</th>
                                <th class="pb-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @forelse ($leaveRequests as $leave)
                                @php
                                    $days = $leave->starts_on->diffInDays($leave->ends_on) + 1;
                                    $rowSearch = strtolower($leave->employee->employee_code.' '.$leave->employee->full_name.' '.$leave->branch->name.' '.$leave->leaveType->name);
                                @endphp
                                <tr data-leave-row data-status="{{ $leave->status }}" data-search="{{ $rowSearch }}" class="hover:bg-paper/60">
                                    <td class="py-3.5 pr-4">
                                        <p class="font-medium text-ink">{{ $leave->employee->full_name }}</p>
                                        <p class="text-xs text-ink-soft">{{ $leave->employee->employee_code }}</p>
                                    </td>
                                    <td class="py-3.5 pr-4 text-ink-soft">{{ $leave->branch->name }}</td>
                                    <td class="py-3.5 pr-4">
                                        <span class="font-medium text-ink">{{ $leave->leaveType->name }}</span>
                                        <span class="ml-1 text-xs text-ink-soft">({{ $leave->leaveType->is_paid ? 'Paid' : 'Unpaid' }})</span>
                                        <details class="mt-1 text-xs text-ink-soft">
                                            <summary class="cursor-pointer hover:text-ink">Request reason</summary>
                                            <p class="mt-1 whitespace-pre-line rounded bg-paper p-2 text-ink">{{ $leave->reason }}</p>
                                        </details>
                                    </td>
                                    <td class="py-3.5 pr-4 whitespace-nowrap">
                                        <p class="text-ink">{{ $leave->starts_on->format('M j, Y') }} – {{ $leave->ends_on->format('M j, Y') }}</p>
                                        <p class="text-xs text-ink-soft">{{ $days }} {{ Str::plural('day', $days) }}</p>
                                    </td>
                                    <td class="py-3.5 pr-4"><x-stamp :status="$leave->status" /></td>
                                    <td class="py-3.5 text-right">
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            @can('leaves.approve')
                                                @if ($leave->status === 'pending')
                                                    <form method="POST" action="{{ route('people-operations.leave-requests.decision', $leave) }}" class="flex flex-wrap items-center gap-1.5">
                                                        @csrf
                                                        <input name="note" maxlength="2000" placeholder="Note (optional)" class="w-36 rounded-lg border-slate-300 text-xs">
                                                        <button name="decision" value="approved" class="btn btn-primary px-2.5 py-1 text-xs">Approve</button>
                                                        <button name="decision" value="rejected" class="btn btn-danger px-2.5 py-1 text-xs">Reject</button>
                                                    </form>
                                                @endif
                                            @endcan
                                            @can('leaves.update')
                                                @if (in_array($leave->status, ['pending', 'approved'], true))
                                                    <form method="POST" action="{{ route('people-operations.leave-requests.cancel', $leave) }}">
                                                        @csrf
                                                        <button class="btn btn-quiet px-2.5 py-1 text-xs">Cancel</button>
                                                    </form>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-10 text-center text-sm text-ink-soft">
                                        No leave requests recorded yet.
                                        @can('leaves.create')
                                            <button type="button" data-dialog-open="new-leave-request" class="ml-1 font-medium text-hazri-800 underline">Create the first leave request</button>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    @if ($leaveRequests)
                        <div class="mt-4">{{ $leaveRequests->links() }}</div>
                    @endif
                </div>
            </section>

            {{-- Panel 2: Leave types --}}
            <section data-po-panel="types" class="hidden rounded-xl border border-rule bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-ink">Branch leave types</h2>
                        <p class="mt-0.5 text-xs text-ink-soft">Configure paid/unpaid categories and annual allowances per branch. Accrual is recorded as policy only.</p>
                    </div>
                    @can('leaves.update')
                        <button type="button" data-dialog-open="new-leave-type" class="btn btn-primary">New leave type</button>
                    @endcan
                </div>
                <div class="overflow-x-auto px-5 py-4">
                    <table class="min-w-full divide-y divide-rule text-left text-sm">
                        <thead>
                            <tr class="text-xs font-medium uppercase tracking-wider text-ink-soft">
                                <th class="pb-3 pr-4">Code</th>
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Branch</th>
                                <th class="pb-3 pr-4">Pay rule</th>
                                <th class="pb-3 pr-4">Annual allowance</th>
                                <th class="pb-3">Accrual policy</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @forelse ($leaveTypes as $type)
                                <tr class="hover:bg-paper/60">
                                    <td class="py-3 pr-4 font-mono text-xs font-medium text-ink">{{ $type->code }}</td>
                                    <td class="py-3 pr-4 font-medium text-ink">{{ $type->name }}</td>
                                    <td class="py-3 pr-4 text-ink-soft">{{ $type->branch?->name ?? 'Branch #'.$type->branch_id }}</td>
                                    <td class="py-3 pr-4">
                                        <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $type->is_paid ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">
                                            {{ $type->is_paid ? 'Paid' : 'Unpaid' }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4 tabular-nums text-ink">{{ $type->annual_allowance_days ? number_format((float) $type->annual_allowance_days, 2).' days' : '—' }}</td>
                                    <td class="py-3 text-ink-soft">{{ $type->accrual_enabled ? 'Accrual enabled' : 'Manual / flat' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-10 text-center text-sm text-ink-soft">
                                        No leave types configured yet.
                                        @can('leaves.update')
                                            <button type="button" data-dialog-open="new-leave-type" class="ml-1 font-medium text-hazri-800 underline">Add a leave type</button>
                                        @endcan
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Panel 3: Branch holidays & weekly offs --}}
            <section data-po-panel="holidays" class="hidden rounded-xl border border-rule bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-ink">Branch holidays and weekly offs</h2>
                        <p class="mt-0.5 text-xs text-ink-soft">Public and organization holidays are paid days in payroll Calculate; weekly-off entries count as off days.</p>
                    </div>
                    @can('leaves.update')
                        <button type="button" data-dialog-open="new-holiday" class="btn btn-primary">Add calendar date</button>
                    @endcan
                </div>
                <div class="overflow-x-auto px-5 py-4">
                    <table class="min-w-full divide-y divide-rule text-left text-sm">
                        <thead>
                            <tr class="text-xs font-medium uppercase tracking-wider text-ink-soft">
                                <th class="pb-3 pr-4">Date</th>
                                <th class="pb-3 pr-4">Name</th>
                                <th class="pb-3 pr-4">Branch</th>
                                <th class="pb-3 pr-4">Category</th>
                                <th class="pb-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @forelse ($holidays as $holiday)
                                <tr class="hover:bg-paper/60">
                                    <td class="py-3 pr-4 font-medium tabular-nums text-ink">{{ $holiday->holiday_date->format('M j, Y') }}</td>
                                    <td class="py-3 pr-4 text-ink">{{ $holiday->name }}</td>
                                    <td class="py-3 pr-4 text-ink-soft">{{ $holiday->branch->name }}</td>
                                    <td class="py-3 pr-4 text-ink-soft">{{ str($holiday->category)->replace('_', ' ')->title() }}</td>
                                    <td class="py-3 text-right">
                                        @can('leaves.update')
                                            <form method="POST" action="{{ route('people-operations.holidays.deactivate', $holiday) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button class="btn btn-quiet px-2.5 py-1 text-xs">Deactivate</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="py-10 text-center text-sm text-ink-soft">No branch calendar dates configured.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                    @if ($holidays)
                        <div class="mt-4">{{ $holidays->links() }}</div>
                    @endif
                </div>
            </section>
        @endcan

        {{-- Panel 4: Salary advances --}}
        @can('advances.view')
            <section data-po-panel="advances" class="@can('leaves.view') hidden @endcan rounded-xl border border-rule bg-white">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-rule px-5 py-4">
                    <div>
                        <h2 class="text-base font-semibold text-ink">Salary advances</h2>
                        <p class="mt-0.5 text-xs text-ink-soft">Disbursed advances appear in draft payrolls for deduction; manual repayments can also be recorded here.</p>
                    </div>
                    @can('advances.create')
                        <button type="button" data-dialog-open="new-advance" class="btn btn-primary">Request advance</button>
                    @endcan
                </div>
                <div class="space-y-3 p-5">
                    @forelse ($advances as $advance)
                        <article class="rounded-xl border border-rule bg-paper/40 p-4">
                            <div class="flex flex-wrap justify-between gap-3">
                                <div>
                                    <h3 class="font-medium text-ink">{{ $advance->employee->employee_code }} · {{ $advance->employee->full_name }} <span class="text-ink-soft">— {{ $advance->branch->name }}</span></h3>
                                    <p class="mt-1 text-sm text-ink-soft">
                                        <span class="font-medium tabular-nums text-ink">{{ $advance->currency_code }} {{ number_format((float) $advance->requested_amount, 2) }}</span> requested
                                        <x-stamp :status="$advance->status" class="ml-1.5" />
                                    </p>
                                    <details class="mt-1 text-xs text-ink-soft">
                                        <summary class="cursor-pointer hover:text-ink">Request reason</summary>
                                        <p class="mt-1 whitespace-pre-line rounded bg-white p-2 text-ink">{{ $advance->reason }}</p>
                                    </details>
                                    @if ($advance->approved_amount)
                                        <p class="mt-1 text-xs text-ink-soft">{{ $advance->currency_code }} {{ number_format((float) $advance->approved_amount, 2) }} approved</p>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-start gap-2">
                                    @can('advances.approve')
                                        @if ($advance->status === 'pending')
                                            <form method="POST" action="{{ route('people-operations.advances.decision', $advance) }}" class="flex flex-wrap items-center gap-2">
                                                @csrf
                                                <input type="number" name="approved_amount" min="0.01" max="{{ $advance->requested_amount }}" step="0.01" placeholder="Approved amount" class="w-32 rounded-lg border-slate-300 text-xs">
                                                <input name="note" maxlength="2000" placeholder="Note" class="w-32 rounded-lg border-slate-300 text-xs">
                                                <button name="decision" value="approved" class="btn btn-primary px-2.5 py-1 text-xs">Approve</button>
                                                <button name="decision" value="rejected" class="btn btn-danger px-2.5 py-1 text-xs">Reject</button>
                                            </form>
                                        @endif
                                    @endcan
                                    @can('advances.disburse')
                                        @if ($advance->status === 'approved')
                                            <form method="POST" action="{{ route('people-operations.advances.disburse', $advance) }}" class="flex items-center gap-2">
                                                @csrf
                                                <input type="date" name="disbursed_on" required class="rounded-lg border-slate-300 text-xs">
                                                <button class="btn btn-primary px-2.5 py-1 text-xs">Record disbursement</button>
                                            </form>
                                        @endif
                                    @endcan
                                </div>
                            </div>
                            @can('advances.repay')
                                @if ($advance->status === 'disbursed')
                                    <form method="POST" action="{{ route('people-operations.advances.repayments.store', $advance) }}" class="mt-3 grid gap-2 sm:grid-cols-4">
                                        @csrf
                                        <input type="number" name="amount" min="0.01" step="0.01" required placeholder="Amount" class="rounded-lg border-slate-300 text-sm">
                                        <input type="date" name="repaid_on" required class="rounded-lg border-slate-300 text-sm">
                                        <input name="reference" maxlength="100" placeholder="Reference" class="rounded-lg border-slate-300 text-sm">
                                        <button class="btn btn-quiet">Record repayment</button>
                                    </form>
                                @endif
                            @endcan
                            @if ($advance->repayments->isNotEmpty())
                                <ul class="mt-3 space-y-1 text-xs text-ink-soft">
                                    @foreach ($advance->repayments as $repayment)
                                        <li>Repayment: {{ $advance->currency_code }} {{ number_format((float) $repayment->amount, 2) }} on {{ $repayment->repaid_on->format('M j, Y') }}{{ $repayment->reference ? ' · '.$repayment->reference : '' }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </article>
                    @empty
                        <p class="py-8 text-center text-sm text-ink-soft">No salary advances recorded.</p>
                    @endforelse
                    @if ($advances)
                        <div class="mt-4">{{ $advances->links() }}</div>
                    @endif
                </div>
            </section>
        @endcan
    </div>

    {{-- Drawer: Create leave request --}}
    @can('leaves.create')
        <dialog id="new-leave-request" data-dialog @if ($leaveError) data-open-on-load @endif aria-labelledby="new-leave-title" class="drawer w-full max-w-lg rounded-xl border border-rule bg-white p-0 shadow-xl">
            <form method="POST" action="{{ route('people-operations.leave-requests.store') }}" class="flex h-full flex-col">
                @csrf
                <input type="hidden" name="_form" value="leave_request">
                <div class="flex items-center justify-between border-b border-rule px-6 py-4">
                    <div>
                        <h2 id="new-leave-title" class="text-base font-semibold text-ink">Create leave request</h2>
                        <p class="text-xs text-ink-soft">Submit leave for an active employee. Reasons are stored encrypted.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">✕</button>
                </div>
                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5 text-sm">
                    <div>
                        <label for="leave-employee" class="block font-medium text-ink">Employee</label>
                        <select id="leave-employee" name="employee_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}" data-branch-id="{{ $employee->branch_id }}" @selected((int) old('employee_id') === $employee->id)>
                                    {{ $employee->employee_code }} · {{ $employee->full_name }} — {{ $employee->branch->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-field-error name="employee_id" />
                    </div>
                    <div>
                        <label for="leave-type" class="block font-medium text-ink">Leave type</label>
                        <select id="leave-type" name="leave_type_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <option value="">Select leave type</option>
                            @foreach ($leaveTypes as $type)
                                <option value="{{ $type->id }}" data-branch-id="{{ $type->branch_id }}" @selected((int) old('leave_type_id') === $type->id)>
                                    {{ $type->code }} · {{ $type->name }} ({{ $type->is_paid ? 'Paid' : 'Unpaid' }})
                                </option>
                            @endforeach
                        </select>
                        <p id="no-leave-types-hint" class="mt-1 hidden text-xs text-amber-700">No leave types configured for this employee's branch yet.</p>
                        <x-field-error name="leave_type_id" />
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="leave-starts-on" class="block font-medium text-ink">Starts on</label>
                            <input id="leave-starts-on" type="date" name="starts_on" value="{{ old('starts_on') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="starts_on" />
                        </div>
                        <div>
                            <label for="leave-ends-on" class="block font-medium text-ink">Ends on</label>
                            <input id="leave-ends-on" type="date" name="ends_on" value="{{ old('ends_on') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="ends_on" />
                        </div>
                    </div>
                    <div>
                        <label for="leave-reason" class="block font-medium text-ink">Reason</label>
                        <textarea id="leave-reason" name="reason" maxlength="2000" required rows="3" placeholder="Brief reason for leave" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('reason') }}</textarea>
                        <x-field-error name="reason" />
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-rule px-6 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit leave request</button>
                </div>
            </form>
        </dialog>
    @endcan

    {{-- Drawer: Create leave type --}}
    @can('leaves.update')
        <dialog id="new-leave-type" data-dialog @if ($leaveTypeError) data-open-on-load @endif aria-labelledby="new-leave-type-title" class="drawer w-full max-w-lg rounded-xl border border-rule bg-white p-0 shadow-xl">
            <form method="POST" action="{{ route('people-operations.leave-types.store') }}" class="flex h-full flex-col">
                @csrf
                <input type="hidden" name="_form" value="leave_type">
                <div class="flex items-center justify-between border-b border-rule px-6 py-4">
                    <div>
                        <h2 id="new-leave-type-title" class="text-base font-semibold text-ink">Configure branch leave type</h2>
                        <p class="text-xs text-ink-soft">Define a leave category for a branch.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">✕</button>
                </div>
                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5 text-sm">
                    <div>
                        <label for="lt-branch" class="block font-medium text-ink">Branch</label>
                        <select id="lt-branch" name="branch_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}" @selected((int) old('branch_id') === $branch->id)>{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="branch_id" />
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="lt-code" class="block font-medium text-ink">Code</label>
                            <input id="lt-code" name="code" maxlength="32" value="{{ old('code') }}" placeholder="ANNUAL" required class="mt-1 w-full rounded-lg border-slate-300 text-sm uppercase">
                            <x-field-error name="code" />
                        </div>
                        <div>
                            <label for="lt-name" class="block font-medium text-ink">Name</label>
                            <input id="lt-name" name="name" maxlength="255" value="{{ old('name') }}" placeholder="Annual leave" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="name" />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="lt-paid" class="block font-medium text-ink">Pay treatment</label>
                            <select id="lt-paid" name="is_paid" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                                <option value="1" @selected(old('is_paid', '1') === '1')>Paid</option>
                                <option value="0" @selected(old('is_paid') === '0')>Unpaid</option>
                            </select>
                        </div>
                        <div>
                            <label for="lt-allowance" class="block font-medium text-ink">Annual allowance (days)</label>
                            <input id="lt-allowance" type="number" name="annual_allowance_days" step="0.01" min="0.01" value="{{ old('annual_allowance_days') }}" placeholder="e.g. 18" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="annual_allowance_days" />
                        </div>
                    </div>
                    <div>
                        <label for="lt-accrual" class="block font-medium text-ink">Accrual policy</label>
                        <select id="lt-accrual" name="accrual_enabled" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <option value="0" @selected(old('accrual_enabled', '0') === '0')>No automatic accrual</option>
                            <option value="1" @selected(old('accrual_enabled') === '1')>Accrual policy enabled</option>
                        </select>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-rule px-6 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save leave type</button>
                </div>
            </form>
        </dialog>

        {{-- Drawer: Add holiday --}}
        <dialog id="new-holiday" data-dialog @if ($holidayError) data-open-on-load @endif aria-labelledby="new-holiday-title" class="drawer w-full max-w-lg rounded-xl border border-rule bg-white p-0 shadow-xl">
            <form method="POST" action="{{ route('people-operations.holidays.store') }}" class="flex h-full flex-col">
                @csrf
                <input type="hidden" name="_form" value="holiday">
                <div class="flex items-center justify-between border-b border-rule px-6 py-4">
                    <div>
                        <h2 id="new-holiday-title" class="text-base font-semibold text-ink">Add calendar date</h2>
                        <p class="text-xs text-ink-soft">Add a public holiday, organization holiday, or weekly off.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">✕</button>
                </div>
                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5 text-sm">
                    <div>
                        <label for="hol-branch" class="block font-medium text-ink">Branch</label>
                        <select id="hol-branch" name="branch_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="branch_id" />
                    </div>
                    <div>
                        <label for="hol-date" class="block font-medium text-ink">Date</label>
                        <input id="hol-date" type="date" name="holiday_date" value="{{ old('holiday_date') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="holiday_date" />
                    </div>
                    <div>
                        <label for="hol-name" class="block font-medium text-ink">Name</label>
                        <input id="hol-name" name="name" maxlength="255" value="{{ old('name') }}" required placeholder="e.g. Eid-ul-Fitr" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="name" />
                    </div>
                    <div>
                        <label for="hol-category" class="block font-medium text-ink">Category</label>
                        <select id="hol-category" name="category" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <option value="organization">Organization</option>
                            <option value="public">Public holiday</option>
                            <option value="weekly_off">Weekly off</option>
                        </select>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-rule px-6 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add calendar date</button>
                </div>
            </form>
        </dialog>
    @endcan

    {{-- Drawer: Request advance --}}
    @can('advances.create')
        <dialog id="new-advance" data-dialog @if ($advanceError) data-open-on-load @endif aria-labelledby="new-advance-title" class="drawer w-full max-w-lg rounded-xl border border-rule bg-white p-0 shadow-xl">
            <form method="POST" action="{{ route('people-operations.advances.store') }}" class="flex h-full flex-col">
                @csrf
                <input type="hidden" name="_form" value="advance">
                <div class="flex items-center justify-between border-b border-rule px-6 py-4">
                    <div>
                        <h2 id="new-advance-title" class="text-base font-semibold text-ink">Submit salary advance</h2>
                        <p class="text-xs text-ink-soft">No eligibility cap is applied. Reasons are stored encrypted.</p>
                    </div>
                    <button type="button" data-dialog-close class="rounded p-1 text-ink-soft hover:bg-paper hover:text-ink" aria-label="Close">✕</button>
                </div>
                <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5 text-sm">
                    <div>
                        <label for="adv-employee" class="block font-medium text-ink">Employee</label>
                        <select id="adv-employee" name="employee_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}">{{ $employee->employee_code }} · {{ $employee->full_name }} — {{ $employee->branch->name }}</option>
                            @endforeach
                        </select>
                        <x-field-error name="employee_id" />
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="adv-amount" class="block font-medium text-ink">Requested amount</label>
                            <input id="adv-amount" type="number" name="requested_amount" min="0.01" max="999999999999.99" step="0.01" value="{{ old('requested_amount') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                            <x-field-error name="requested_amount" />
                        </div>
                        <div>
                            <label for="adv-currency" class="block font-medium text-ink">Currency code</label>
                            <input id="adv-currency" name="currency_code" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" value="{{ old('currency_code', 'PKR') }}" required class="mt-1 w-full rounded-lg border-slate-300 text-sm uppercase">
                            <x-field-error name="currency_code" />
                        </div>
                    </div>
                    <div>
                        <label for="adv-date" class="block font-medium text-ink">Requested disbursement date (optional)</label>
                        <input id="adv-date" type="date" name="requested_disbursement_date" value="{{ old('requested_disbursement_date') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                        <x-field-error name="requested_disbursement_date" />
                    </div>
                    <div>
                        <label for="adv-reason" class="block font-medium text-ink">Reason</label>
                        <textarea id="adv-reason" name="reason" maxlength="2000" required rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('reason') }}</textarea>
                        <x-field-error name="reason" />
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 border-t border-rule px-6 py-4">
                    <button type="button" data-dialog-close class="btn btn-quiet">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit advance</button>
                </div>
            </form>
        </dialog>
    @endcan
@endsection

@push('scripts')
    <script>
        // Branch-filtered leave types inside the Create Leave drawer
        const leaveEmployee = document.getElementById('leave-employee');
        const leaveType = document.getElementById('leave-type');
        const noLeaveTypesHint = document.getElementById('no-leave-types-hint');
        if (leaveEmployee && leaveType) {
            const filterLeaveTypes = () => {
                const branchId = leaveEmployee.selectedOptions[0]?.dataset.branchId;
                let visibleCount = 0;
                for (const option of leaveType.options) {
                    if (!option.value) continue;
                    const matches = option.dataset.branchId === branchId;
                    option.hidden = !matches;
                    if (matches) visibleCount++;
                }
                if (leaveType.selectedOptions[0]?.hidden) leaveType.value = '';
                if (noLeaveTypesHint) noLeaveTypesHint.classList.toggle('hidden', visibleCount > 0);
            };
            leaveEmployee.addEventListener('change', filterLeaveTypes);
            filterLeaveTypes();
        }

        // Section tabs
        const tabButtons = document.querySelectorAll('[data-po-tab]');
        const tabPanels = document.querySelectorAll('[data-po-panel]');
        const activateTab = (name) => {
            tabButtons.forEach((btn) => {
                const active = btn.dataset.poTab === name;
                btn.classList.toggle('border-hazri-800', active);
                btn.classList.toggle('text-hazri-800', active);
                btn.classList.toggle('border-transparent', !active);
                btn.classList.toggle('text-ink-soft', !active);
            });
            tabPanels.forEach((panel) => {
                panel.classList.toggle('hidden', panel.dataset.poPanel !== name);
            });
        };
        tabButtons.forEach((btn) => btn.addEventListener('click', () => activateTab(btn.dataset.poTab)));

        // Instant search & status filter on Leave Requests table
        const leaveSearch = document.getElementById('leave-search');
        const leaveStatus = document.getElementById('leave-status-filter');
        const leaveRows = document.querySelectorAll('[data-leave-row]');
        const filterLeaveRows = () => {
            const q = (leaveSearch?.value || '').trim().toLowerCase();
            const status = leaveStatus?.value || '';
            leaveRows.forEach((row) => {
                const matchText = !q || (row.dataset.search || '').includes(q);
                const matchStatus = !status || row.dataset.status === status;
                row.classList.toggle('hidden', !(matchText && matchStatus));
            });
        };
        leaveSearch?.addEventListener('input', filterLeaveRows);
        leaveStatus?.addEventListener('change', filterLeaveRows);
    </script>
@endpush
