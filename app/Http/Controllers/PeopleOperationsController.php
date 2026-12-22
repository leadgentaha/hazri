<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeAdvanceRepayment;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PeopleOperationsController extends Controller
{
    public function print(Request $request): View
    {
        abort_unless($request->user()->can('leaves.view') || $request->user()->can('advances.view'), 403);
        $user = $request->user();
        $branchIds = $user->visibleBranchIds();

        $filters = $request->validate([
            'branch_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:32'],
            'search' => ['nullable', 'string', 'max:100'],
            'employee_ids' => ['nullable', 'array', 'max:200'],
            'employee_ids.*' => ['integer'],
        ]);
        if (! empty($filters['branch_id'])) {
            abort_unless(in_array((int) $filters['branch_id'], $branchIds, true), 404);
        }
        $employeeIds = array_values(array_unique(array_map('intval', $filters['employee_ids'] ?? [])));
        $search = trim((string) ($filters['search'] ?? ''));

        $leaves = $user->can('leaves.view')
            ? EmployeeLeaveRequest::query()
                ->whereIn('branch_id', $branchIds)
                ->when($filters['branch_id'] ?? null, fn (Builder $q, int $id) => $q->where('branch_id', $id))
                ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
                ->when($employeeIds !== [], fn (Builder $q) => $q->whereIn('employee_id', $employeeIds))
                ->whereHas('employee', function (Builder $q) use ($user, $search): void {
                    $q->visibleTo($user)->when($search !== '', fn (Builder $e) => $e->where(fn (Builder $i) => $i->where('full_name', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%")));
                })
                ->with(['employee:id,employee_code,full_name', 'leaveType:id,name,is_paid', 'branch:id,name'])
                ->orderByDesc('starts_on')
                ->limit(300)
                ->get()
            : collect();

        $advances = $user->can('advances.view')
            ? EmployeeAdvance::query()
                ->whereIn('branch_id', $branchIds)
                ->when($filters['branch_id'] ?? null, fn (Builder $q, int $id) => $q->where('branch_id', $id))
                ->when($filters['status'] ?? null, fn (Builder $q, string $s) => $q->where('status', $s))
                ->when($employeeIds !== [], fn (Builder $q) => $q->whereIn('employee_id', $employeeIds))
                ->whereHas('employee', function (Builder $q) use ($user, $search): void {
                    $q->visibleTo($user)->when($search !== '', fn (Builder $e) => $e->where(fn (Builder $i) => $i->where('full_name', 'like', "%{$search}%")->orWhere('employee_code', 'like', "%{$search}%")));
                })
                ->with(['employee:id,employee_code,full_name', 'branch:id,name', 'repayments'])
                ->orderByDesc('created_at')
                ->limit(300)
                ->get()
            : collect();

        return view('people-operations.print', [
            'leaves' => $leaves,
            'advances' => $advances,
            'appliedFilters' => array_filter([
                'Branch' => ! empty($filters['branch_id']) ? Branch::find($filters['branch_id'])?->name : null,
                'Status' => ! empty($filters['status']) ? ucfirst($filters['status']) : null,
                'Search' => $search ?: null,
                'Selected' => $employeeIds !== [] ? count($employeeIds).' employee(s)' : null,
            ]),
            'backUrl' => route('people-operations.index'),
        ]);
    }

    public function index(Request $request): View
    {
        abort_unless(
            $request->user()->can('leaves.view') || $request->user()->can('advances.view'),
            403
        );

        $user = $request->user();
        $branchIds = $user->visibleBranchIds();
        $leaveRequests = $user->can('leaves.view')
            ? EmployeeLeaveRequest::query()->whereIn('branch_id', $branchIds)
                ->with(['employee:id,employee_code,full_name', 'branch:id,name', 'leaveType:id,name'])
                ->orderByDesc('starts_on')->paginate(15, ['*'], 'leaves')->withQueryString()
            : null;
        $advances = $user->can('advances.view')
            ? EmployeeAdvance::query()->whereIn('branch_id', $branchIds)
                ->with(['employee:id,employee_code,full_name', 'branch:id,name', 'repayments'])
                ->orderByDesc('created_at')->paginate(15, ['*'], 'advances')->withQueryString()
            : null;

        foreach ($leaveRequests ?? [] as $leave) {
            $this->audit($request, 'leave.request_viewed', $leave, ['employee_id' => $leave->employee_id]);
        }
        foreach ($advances ?? [] as $advance) {
            $this->audit($request, 'advance.request_viewed', $advance, ['employee_id' => $advance->employee_id]);
        }

        return view('people-operations.index', [
            'branches' => $this->availableBranches($user),
            'leaveTypes' => $user->can('leaves.view')
                ? EmployeeLeaveType::query()
                    ->whereIn('branch_id', $branchIds)->where('is_active', true)
                    ->with('branch:id,name')
                    ->orderBy('name')->get()
                : collect(),
            'leaveRequests' => $leaveRequests,
            'holidays' => $user->can('leaves.view')
                ? BranchHoliday::query()->whereIn('branch_id', $branchIds)->where('is_active', true)
                    ->with('branch:id,name')->orderByDesc('holiday_date')->paginate(15, ['*'], 'holidays')->withQueryString()
                : null,
            'advances' => $advances,
            'employees' => $user->can('leaves.create') || $user->can('advances.create')
                ? Employee::query()->visibleTo($user)->where('status', 'active')->whereNull('archived_at')
                    ->with('branch:id,name')->orderBy('employee_code')
                    ->get(['id', 'employee_code', 'full_name', 'branch_id'])
                : collect(),
        ]);
    }

    public function storeLeaveType(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('leaves.update'), 403);
        $request->merge([
            'code' => is_string($request->input('code')) ? Str::upper(trim($request->input('code'))) : $request->input('code'),
        ]);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'code' => [
                'required',
                'string',
                'max:32',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('employee_leave_types', 'code')->where(fn ($query) => $query->where('branch_id', $request->input('branch_id'))),
            ],
            'name' => ['required', 'string', 'max:255'],
            'is_paid' => ['required', 'boolean'],
            'annual_allowance_days' => ['nullable', 'numeric', 'gt:0', 'max:9999.99', 'decimal:0,2'],
            'accrual_enabled' => ['required', 'boolean'],
        ]);
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        if ($data['accrual_enabled'] && empty($data['annual_allowance_days'])) {
            throw ValidationException::withMessages([
                'annual_allowance_days' => 'An annual allowance is required to enable accrual.',
            ]);
        }

        $type = EmployeeLeaveType::query()->create([
            ...$data,
            'code' => Str::upper($data['code']),
            'created_by' => $request->user()->id,
        ]);
        $this->audit($request, 'leave.type_created', $type, ['branch_id' => $type->branch_id]);

        return back()->with('status', 'Leave type saved. Accrual is a configured policy and does not change balances automatically.');
    }

    public function storeLeaveRequest(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('leaves.create'), 403);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'leave_type_id' => ['required', 'integer', 'exists:employee_leave_types,id'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $employee = Employee::query()->visibleTo($request->user())
            ->where('status', 'active')->whereNull('archived_at')
            ->findOrFail($data['employee_id']);
        $leaveType = EmployeeLeaveType::query()
            ->whereKey($data['leave_type_id'])
            ->where('is_active', true)
            ->where('branch_id', $employee->branch_id)
            ->firstOrFail();

        $leave = DB::transaction(function () use ($request, $data, $employee, $leaveType): EmployeeLeaveRequest {
            Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $overlap = EmployeeLeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('starts_on', '<=', $data['ends_on'])
                ->whereDate('ends_on', '>=', $data['starts_on'])
                ->lockForUpdate()
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages([
                    'starts_on' => 'This date range overlaps a pending or approved leave request.',
                ]);
            }

            $leave = EmployeeLeaveRequest::query()->create([
                'employee_id' => $employee->id,
                'branch_id' => $employee->branch_id,
                'leave_type_id' => $leaveType->id,
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
                'reason' => trim($data['reason']),
                'status' => 'pending',
                'submitted_by' => $request->user()->id,
            ]);
            $leave->events()->create([
                'actor_id' => $request->user()->id,
                'event' => 'submitted',
                'note' => trim($data['reason']),
                'created_at' => now(),
            ]);
            $this->audit($request, 'leave.request_submitted', $leave, [
                'employee_id' => $employee->id,
                'starts_on' => $leave->starts_on->format('Y-m-d'),
                'ends_on' => $leave->ends_on->format('Y-m-d'),
            ]);

            return $leave;
        });

        return redirect()->route('people-operations.index')->with('status', 'Leave request submitted for review.');
    }

    public function decideLeave(Request $request, EmployeeLeaveRequest $leave): RedirectResponse
    {
        abort_unless($request->user()->can('leaves.approve'), 403);
        $this->authorizeBranch($request->user(), $leave->branch_id);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $leave, $data): void {
            $locked = EmployeeLeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Only pending leave requests can be decided.']);
            }
            $locked->update([
                'status' => $data['decision'],
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ]);
            $locked->events()->create([
                'actor_id' => $request->user()->id,
                'event' => $data['decision'],
                'note' => isset($data['note']) ? trim($data['note']) : null,
                'created_at' => now(),
            ]);
            $this->audit($request, 'leave.request_'.$data['decision'], $locked, [
                'employee_id' => $locked->employee_id,
            ]);
        });

        return back()->with('status', 'Leave request decision recorded.');
    }

    public function cancelLeave(Request $request, EmployeeLeaveRequest $leave): RedirectResponse
    {
        abort_unless($request->user()->can('leaves.update'), 403);
        $this->authorizeBranch($request->user(), $leave->branch_id);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);

        DB::transaction(function () use ($request, $leave, $data): void {
            $locked = EmployeeLeaveRequest::query()->whereKey($leave->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['pending', 'approved'], true)) {
                throw ValidationException::withMessages(['status' => 'This leave request can no longer be cancelled.']);
            }
            $locked->update(['status' => 'cancelled']);
            $locked->events()->create([
                'actor_id' => $request->user()->id,
                'event' => 'cancelled',
                'note' => isset($data['note']) ? trim($data['note']) : null,
                'created_at' => now(),
            ]);
            $this->audit($request, 'leave.request_cancelled', $locked, ['employee_id' => $locked->employee_id]);
        });

        return back()->with('status', 'Leave request cancelled.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('leaves.update'), 403);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'holiday_date' => ['required', 'date_format:Y-m-d'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'in:organization,public,weekly_off'],
        ]);
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);

        $holiday = DB::transaction(function () use ($request, $data): BranchHoliday {
            Branch::query()->whereKey($data['branch_id'])->lockForUpdate()->firstOrFail();
            $holiday = BranchHoliday::query()
                ->where('branch_id', $data['branch_id'])
                ->whereDate('holiday_date', $data['holiday_date'])
                ->where('name', $data['name'])
                ->lockForUpdate()
                ->first();

            if ($holiday?->is_active) {
                throw ValidationException::withMessages([
                    'name' => 'This branch calendar date is already recorded.',
                ]);
            }

            if ($holiday) {
                $holiday->update([
                    'category' => $data['category'],
                    'is_active' => true,
                ]);
                $event = 'holiday.reactivated';
            } else {
                $holiday = BranchHoliday::query()->create([
                    ...$data,
                    'created_by' => $request->user()->id,
                ]);
                $event = 'holiday.created';
            }

            $this->audit($request, $event, $holiday, [
                'branch_id' => $holiday->branch_id,
                'holiday_date' => $holiday->holiday_date->format('Y-m-d'),
                'category' => $holiday->category,
            ]);

            return $holiday;
        });

        return back()->with('status', 'Branch calendar date added.');
    }

    public function deactivateHoliday(Request $request, BranchHoliday $holiday): RedirectResponse
    {
        abort_unless($request->user()->can('leaves.update'), 403);
        $this->authorizeBranch($request->user(), $holiday->branch_id);
        $this->audit($request, 'holiday.deactivated', $holiday, [
            'branch_id' => $holiday->branch_id,
            'holiday_date' => $holiday->holiday_date->format('Y-m-d'),
        ]);
        $holiday->update(['is_active' => false]);

        return back()->with('status', 'Branch calendar date deactivated; its audit history is retained.');
    }

    public function storeAdvance(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('advances.create'), 403);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'requested_amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'currency_code' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'reason' => ['required', 'string', 'max:2000'],
            'requested_disbursement_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $employee = Employee::query()->visibleTo($request->user())
            ->where('status', 'active')->whereNull('archived_at')
            ->findOrFail($data['employee_id']);

        $advance = DB::transaction(function () use ($request, $data, $employee): EmployeeAdvance {
            $advance = EmployeeAdvance::query()->create([
                'employee_id' => $employee->id,
                'branch_id' => $employee->branch_id,
                'requested_amount' => $data['requested_amount'],
                'currency_code' => Str::upper($data['currency_code']),
                'reason' => trim($data['reason']),
                'status' => 'pending',
                'requested_disbursement_date' => $data['requested_disbursement_date'] ?? null,
                'submitted_by' => $request->user()->id,
            ]);
            $advance->events()->create([
                'actor_id' => $request->user()->id,
                'event' => 'submitted',
                'note' => trim($data['reason']),
                'created_at' => now(),
            ]);
            $this->audit($request, 'advance.request_submitted', $advance, ['employee_id' => $employee->id]);

            return $advance;
        });

        return redirect()->route('people-operations.index')->with('status', 'Advance request submitted for review.');
    }

    public function decideAdvance(Request $request, EmployeeAdvance $advance): RedirectResponse
    {
        abort_unless($request->user()->can('advances.approve'), 403);
        $this->authorizeBranch($request->user(), $advance->branch_id);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'approved_amount' => ['required_if:decision,approved', 'nullable', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($data['decision'] === 'approved' && $this->minorUnits($data['approved_amount']) > $this->minorUnits($advance->requested_amount)) {
            throw ValidationException::withMessages(['approved_amount' => 'Approved amount cannot exceed the requested amount.']);
        }

        DB::transaction(function () use ($request, $advance, $data): void {
            $locked = EmployeeAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Only pending advance requests can be decided.']);
            }
            $locked->update([
                'status' => $data['decision'],
                'approved_amount' => $data['decision'] === 'approved' ? $data['approved_amount'] : null,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ]);
            $locked->events()->create([
                'actor_id' => $request->user()->id,
                'event' => $data['decision'],
                'note' => isset($data['note']) ? trim($data['note']) : null,
                'created_at' => now(),
            ]);
            $this->audit($request, 'advance.request_'.$data['decision'], $locked, [
                'employee_id' => $locked->employee_id,
            ]);
        });

        return back()->with('status', 'Advance request decision recorded.');
    }

    public function disburseAdvance(Request $request, EmployeeAdvance $advance): RedirectResponse
    {
        abort_unless($request->user()->can('advances.disburse'), 403);
        $this->authorizeBranch($request->user(), $advance->branch_id);
        $data = $request->validate([
            'disbursed_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $advance, $data): void {
            $locked = EmployeeAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['status' => 'Only approved advances can be disbursed.']);
            }
            $locked->update(['status' => 'disbursed', 'disbursed_on' => $data['disbursed_on']]);
            $locked->events()->create([
                'actor_id' => $request->user()->id,
                'event' => 'disbursed',
                'note' => isset($data['note']) ? trim($data['note']) : null,
                'created_at' => now(),
            ]);
            $this->audit($request, 'advance.disbursed', $locked, ['employee_id' => $locked->employee_id]);
        });

        return back()->with('status', 'Advance disbursement recorded.');
    }

    public function storeRepayment(Request $request, EmployeeAdvance $advance): RedirectResponse
    {
        abort_unless($request->user()->can('advances.repay'), 403);
        $this->authorizeBranch($request->user(), $advance->branch_id);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'repaid_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $advance, $data): void {
            $locked = EmployeeAdvance::query()->whereKey($advance->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'disbursed') {
                throw ValidationException::withMessages(['status' => 'Repayment entries require a disbursed advance.']);
            }
            $paidMinorUnits = $locked->repayments()->lockForUpdate()->get()
                ->sum(fn (EmployeeAdvanceRepayment $repayment): int => $this->minorUnits($repayment->amount));
            $outstandingMinorUnits = $this->minorUnits($locked->approved_amount) - $paidMinorUnits;
            if ($this->minorUnits($data['amount']) > $outstandingMinorUnits) {
                throw ValidationException::withMessages(['amount' => 'Repayment exceeds the outstanding approved amount.']);
            }

            $repayment = $locked->repayments()->create([
                'amount' => $data['amount'],
                'repaid_on' => $data['repaid_on'],
                'reference' => isset($data['reference']) ? trim($data['reference']) : null,
                'note' => isset($data['note']) ? trim($data['note']) : null,
                'recorded_by' => $request->user()->id,
            ]);
            $remaining = $outstandingMinorUnits - $this->minorUnits($data['amount']);
            if ($remaining === 0) {
                $locked->update(['status' => 'repaid']);
            }
            $locked->events()->create([
                'actor_id' => $request->user()->id,
                'event' => 'repayment_recorded',
                'note' => $repayment->reference,
                'created_at' => now(),
            ]);
            $this->audit($request, 'advance.repayment_recorded', $locked, [
                'repayment_id' => $repayment->id,
                'employee_id' => $locked->employee_id,
            ]);
        });

        return back()->with('status', 'Advance repayment recorded. No payroll deduction was created.');
    }

    /**
     * @return array<int>
     */

    /**
     * @return Collection<int, Branch>
     */
    private function availableBranches(User $user)
    {
        return Branch::query()->whereIn('id', $user->visibleBranchIds())->orderBy('name')->get();
    }

    private function authorizeBranch(User $user, int $branchId): void
    {
        abort_unless(in_array($branchId, $user->visibleBranchIds(), true), 404);
    }

    private function minorUnits(string|int|float|null $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw new \InvalidArgumentException('Amount must be a non-negative decimal with at most two places.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');
        $fraction = str_pad($fraction, 2, '0');

        return ((int) $whole * 100) + (int) $fraction;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function audit(Request $request, string $event, object $subject, array $properties = []): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
