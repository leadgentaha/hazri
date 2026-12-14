@extends('layouts.app')

@section('title', 'Leave & advances')
@section('heading', 'Leave, holidays & advances')

@section('content')
    <div class="space-y-8">
        <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            Approved leave, holidays and weekly offs feed payroll Calculate, and advance deductions are chosen in each draft payroll. Leave balances/accrual and advance eligibility caps are not calculated until those policies are confirmed.
        </p>

        @can('leaves.view')
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold">Leave requests</h2>
                        <p class="mt-1 text-sm text-slate-600">Requests retain their decision and correction history. Date overlap is checked against pending and approved requests.</p>
                    </div>
                    <a href="{{ route('people-operations.calendar') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">Calendar view</a>
                </div>

                @can('leaves.create')
                    <form method="POST" action="{{ route('people-operations.leave-requests.store') }}" class="mt-5 grid gap-3 rounded-xl bg-slate-50 p-4 md:grid-cols-2">
                        @csrf
                        <h3 class="font-medium md:col-span-2">Submit a leave request</h3>
                        <label class="text-sm font-medium text-slate-700">Employee
                            <select name="employee_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select employee</option>
                                @foreach ($employees as $employee)
                                    <option value="{{ $employee->id }}" @selected(old('employee_id') == $employee->id)>{{ $employee->employee_code }} · {{ $employee->full_name }} — {{ $employee->branch->name }}</option>
                                @endforeach
                            </select>
                            @error('employee_id')<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Leave type
                            <select name="leave_type_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select leave type</option>
                                @foreach ($leaveTypes as $type)
                                    <option value="{{ $type->id }}" data-branch-id="{{ $type->branch_id }}" @selected(old('leave_type_id') == $type->id)>{{ $type->name }} · {{ $type->branch->name }}{{ $type->is_paid ? ' · Paid' : ' · Unpaid' }}</option>
                                @endforeach
                            </select>
                            @error('leave_type_id')<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">Start date
                            <input type="date" name="starts_on" value="{{ old('starts_on') }}" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            @error('starts_on')<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700">End date
                            <input type="date" name="ends_on" value="{{ old('ends_on') }}" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                            @error('ends_on')<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="text-sm font-medium text-slate-700 md:col-span-2">Reason (stored encrypted)
                            <textarea name="reason" maxlength="2000" required rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">{{ old('reason') }}</textarea>
                            @error('reason')<span class="text-xs text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <div class="md:col-span-2"><button class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white hover:bg-hazri-800">Submit request</button></div>
                    </form>
                @endcan

                @can('leaves.update')
                    <form method="POST" action="{{ route('people-operations.leave-types.store') }}" class="mt-4 grid gap-3 rounded-xl border border-slate-200 p-4 md:grid-cols-3">
                        @csrf
                        <h3 class="font-medium md:col-span-3">Configure branch leave type</h3>
                        <label class="text-sm font-medium text-slate-700">Branch
                            <select name="branch_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="">Select branch</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-sm font-medium text-slate-700">Code
                            <input name="code" maxlength="32" pattern="[A-Za-z0-9_-]+" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700">Name
                            <input name="name" maxlength="255" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700">Annual allowance (optional; no balance is calculated)
                            <input type="number" name="annual_allowance_days" min="0.01" step="0.01" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="hidden" name="is_paid" value="0">
                            <input type="checkbox" name="is_paid" value="1" class="rounded border-slate-300"> Paid leave
                        </label>
                        <label class="flex items-center gap-2 text-sm text-slate-700">
                            <input type="hidden" name="accrual_enabled" value="0">
                            <input type="checkbox" name="accrual_enabled" value="1" class="rounded border-slate-300"> Configure accrual (not applied)
                        </label>
                        <div class="md:col-span-3"><button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium hover:bg-slate-50">Save leave type</button></div>
                    </form>
                @endcan

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[700px] text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs uppercase text-slate-500"><tr><th class="py-2 pr-3">Employee</th><th class="py-2 pr-3">Branch</th><th class="py-2 pr-3">Leave</th><th class="py-2 pr-3">Dates</th><th class="py-2 pr-3">Status</th><th class="py-2">Action</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($leaveRequests as $leave)
                                <tr>
                                    <td class="py-3 pr-3">{{ $leave->employee->employee_code }} · {{ $leave->employee->full_name }}</td>
                                    <td class="py-3 pr-3">{{ $leave->branch->name }}</td>
                                    <td class="py-3 pr-3">
                                        {{ $leave->leaveType->name }}
                                        <details class="mt-1 text-xs text-slate-500"><summary class="cursor-pointer">Request reason</summary><p class="mt-1 whitespace-pre-line">{{ $leave->reason }}</p></details>
                                    </td>
                                    <td class="py-3 pr-3">{{ $leave->starts_on->format('M j, Y') }} – {{ $leave->ends_on->format('M j, Y') }}</td>
                                    <td class="py-3 pr-3"><x-stamp :status="$leave->status" /></td>
                                    <td class="py-3">
                                        @can('leaves.approve')
                                            @if ($leave->status === 'pending')
                                                <form method="POST" action="{{ route('people-operations.leave-requests.decision', $leave) }}" class="flex flex-wrap gap-2">
                                                    @csrf
                                                    <input name="note" maxlength="2000" placeholder="Decision note (optional)" class="w-40 rounded border-slate-300 text-xs">
                                                    <button name="decision" value="approved" class="rounded bg-emerald-700 px-2 py-1 text-xs font-medium text-white">Approve</button>
                                                    <button name="decision" value="rejected" class="rounded bg-rose-700 px-2 py-1 text-xs font-medium text-white">Reject</button>
                                                </form>
                                            @endif
                                        @endcan
                                        @can('leaves.update')
                                            @if (in_array($leave->status, ['pending', 'approved'], true))
                                                <form method="POST" action="{{ route('people-operations.leave-requests.cancel', $leave) }}" class="mt-1">
                                                    @csrf
                                                    <button class="text-xs text-slate-600 underline">Cancel</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-5 text-center text-slate-500">No leave requests recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    @if ($leaveRequests){{ $leaveRequests->links() }}@endif
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Branch holidays and weekly offs</h2>
                <p class="mt-1 text-sm text-slate-600">Public and organization holidays are paid days in payroll Calculate; weekly-off entries count as off days. Attendance entries are not changed.</p>
                @can('leaves.update')
                    <form method="POST" action="{{ route('people-operations.holidays.store') }}" class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 md:grid-cols-4">
                        @csrf
                        <label class="text-sm font-medium text-slate-700">Branch
                            <select name="branch_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                @foreach ($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm font-medium text-slate-700">Date<input type="date" name="holiday_date" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium text-slate-700">Name<input name="name" maxlength="255" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></label>
                        <label class="text-sm font-medium text-slate-700">Category
                            <select name="category" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                <option value="organization">Organization</option><option value="public">Public holiday</option><option value="weekly_off">Weekly off</option>
                            </select>
                        </label>
                        <div class="md:col-span-4"><button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium hover:bg-slate-50">Add calendar date</button></div>
                    </form>
                @endcan
                <ul class="mt-4 divide-y divide-slate-100">
                    @forelse ($holidays as $holiday)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                            <span>{{ $holiday->holiday_date->format('M j, Y') }} · {{ $holiday->branch->name }} · {{ $holiday->name }} <span class="text-slate-500">({{ str($holiday->category)->replace('_', ' ')->title() }})</span></span>
                            @can('leaves.update')
                                <form method="POST" action="{{ route('people-operations.holidays.deactivate', $holiday) }}">@csrf @method('PATCH')<button class="text-xs text-slate-600 underline">Deactivate</button></form>
                            @endcan
                        </li>
                    @empty
                        <li class="py-4 text-sm text-slate-500">No branch calendar dates configured.</li>
                    @endforelse
                </ul>
                @if ($holidays){{ $holidays->links() }}@endif
            </section>
        @endcan

        @can('advances.view')
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                <h2 class="text-lg font-semibold">Salary advances</h2>
                <p class="mt-1 text-sm text-slate-600">No eligibility cap is applied. Disbursed advances appear in draft payrolls, where you choose how much to deduct; the repayment is recorded when the payroll is finalized. Repayments can also be recorded here.</p>
                @can('advances.create')
                    <form method="POST" action="{{ route('people-operations.advances.store') }}" class="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 md:grid-cols-2">
                        @csrf
                        <h3 class="font-medium md:col-span-2">Submit an advance request</h3>
                        <label class="text-sm font-medium text-slate-700">Employee
                            <select name="employee_id" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                                @foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->employee_code }} · {{ $employee->full_name }} — {{ $employee->branch->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm font-medium text-slate-700">Requested amount
                            <input type="number" name="requested_amount" min="0.01" max="999999999999.99" step="0.01" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700">Currency code
                            <input name="currency_code" minlength="3" maxlength="3" pattern="[A-Za-z]{3}" required class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700">Requested disbursement date (optional)
                            <input type="date" name="requested_disbursement_date" class="mt-1 block w-full rounded-lg border-slate-300 text-sm">
                        </label>
                        <label class="text-sm font-medium text-slate-700 md:col-span-2">Reason (stored encrypted)
                            <textarea name="reason" maxlength="2000" required rows="2" class="mt-1 block w-full rounded-lg border-slate-300 text-sm"></textarea>
                        </label>
                        <div class="md:col-span-2"><button class="rounded-lg bg-hazri-800 px-4 py-2 text-sm font-medium text-white hover:bg-hazri-800">Submit advance</button></div>
                    </form>
                @endcan
                <div class="mt-5 space-y-3">
                    @forelse ($advances as $advance)
                        <article class="rounded-xl border border-slate-200 p-4">
                            <div class="flex flex-wrap justify-between gap-2">
                                <div>
                                    <h3 class="font-medium">{{ $advance->employee->employee_code }} · {{ $advance->employee->full_name }} — {{ $advance->branch->name }}</h3>
                                    <p class="mt-1 text-sm text-slate-600">{{ $advance->currency_code }} {{ number_format((float) $advance->requested_amount, 2) }} requested <x-stamp :status="$advance->status" class="ml-1" /></p>
                                    <details class="mt-1 text-xs text-slate-500"><summary class="cursor-pointer">Request reason</summary><p class="mt-1 whitespace-pre-line">{{ $advance->reason }}</p></details>
                                    @if ($advance->approved_amount)<p class="text-sm text-slate-600">{{ $advance->currency_code }} {{ number_format((float) $advance->approved_amount, 2) }} approved</p>@endif
                                </div>
                                <div class="flex flex-wrap items-start gap-2">
                                    @can('advances.approve')
                                        @if ($advance->status === 'pending')
                                            <form method="POST" action="{{ route('people-operations.advances.decision', $advance) }}" class="flex flex-wrap items-center gap-2">
                                                @csrf
                                                <input type="number" name="approved_amount" min="0.01" max="{{ $advance->requested_amount }}" step="0.01" placeholder="Approved amount" class="w-32 rounded border-slate-300 text-xs">
                                                <input name="note" maxlength="2000" placeholder="Note" class="w-32 rounded border-slate-300 text-xs">
                                                <button name="decision" value="approved" class="rounded bg-emerald-700 px-2 py-1 text-xs font-medium text-white">Approve</button>
                                                <button name="decision" value="rejected" class="rounded bg-rose-700 px-2 py-1 text-xs font-medium text-white">Reject</button>
                                            </form>
                                        @endif
                                    @endcan
                                    @can('advances.disburse')
                                        @if ($advance->status === 'approved')
                                            <form method="POST" action="{{ route('people-operations.advances.disburse', $advance) }}" class="flex gap-2">@csrf<input type="date" name="disbursed_on" required class="rounded border-slate-300 text-xs"><button class="rounded bg-hazri-800 px-2 py-1 text-xs font-medium text-white">Record disbursement</button></form>
                                        @endif
                                    @endcan
                                </div>
                            </div>
                            @can('advances.repay')
                                @if ($advance->status === 'disbursed')
                                    <form method="POST" action="{{ route('people-operations.advances.repayments.store', $advance) }}" class="mt-3 grid gap-2 sm:grid-cols-4">@csrf
                                        <input type="number" name="amount" min="0.01" step="0.01" required placeholder="Amount" class="rounded border-slate-300 text-sm">
                                        <input type="date" name="repaid_on" required class="rounded border-slate-300 text-sm">
                                        <input name="reference" maxlength="100" placeholder="Reference" class="rounded border-slate-300 text-sm">
                                        <button class="rounded border border-slate-300 px-3 py-2 text-sm font-medium">Record repayment</button>
                                    </form>
                                @endif
                            @endcan
                            @if ($advance->repayments->isNotEmpty())
                                <ul class="mt-3 space-y-1 text-xs text-slate-600">
                                    @foreach ($advance->repayments as $repayment)
                                        <li>Repayment: {{ $advance->currency_code }} {{ number_format((float) $repayment->amount, 2) }} on {{ $repayment->repaid_on->format('M j, Y') }}{{ $repayment->reference ? ' · '.$repayment->reference : '' }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </article>
                    @empty
                        <p class="py-4 text-sm text-slate-500">No advances recorded.</p>
                    @endforelse
                </div>
                {{ $advances->links() }}
            </section>
        @endcan
    </div>
@endsection

@push('scripts')
    <script>
        const leaveEmployee = document.querySelector('select[name="employee_id"]');
        const leaveType = document.querySelector('select[name="leave_type_id"]');
        if (leaveEmployee && leaveType) {
            const filterLeaveTypes = () => {
                const branchId = leaveEmployee.selectedOptions[0]?.dataset.branchId;
                for (const option of leaveType.options) {
                    if (option.value) option.hidden = option.dataset.branchId !== branchId;
                }
                if (leaveType.selectedOptions[0]?.hidden) leaveType.value = '';
            };
            leaveEmployee.addEventListener('change', filterLeaveTypes);
            filterLeaveTypes();
        }
    </script>
@endpush
