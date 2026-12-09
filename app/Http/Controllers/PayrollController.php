<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeCompensationRecord;
use App\Models\PayrollAdjustment;
use App\Models\PayrollComponent;
use App\Models\PayrollEvent;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PayrollController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('payroll.view'), 403);
        $branchIds = $this->visibleBranchIds($request->user());

        return view('payroll.index', [
            'branches' => Branch::query()->whereIn('id', $branchIds)->orderBy('name')->get(),
            'runs' => PayrollRun::query()->whereIn('branch_id', $branchIds)
                ->with('branch:id,name')
                ->withCount('items')->orderByDesc('period_starts_on')->paginate(15),
        ]);
    }

    public function show(Request $request, PayrollRun $run): View
    {
        abort_unless($request->user()->can('payroll.view') && $request->user()->can('employees.salary.view'), 403);
        $run = $this->visibleRun($request, $run)->load('branch:id,name')->loadCount('items');

        return view('payroll.show', [
            'run' => $run,
            'items' => $run->items()->with([
                'employee:id,employee_code,full_name',
                'components',
                'adjustments',
            ])->orderBy('id')->paginate(25),
        ]);
    }

    public function storeRun(Request $request): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'period_starts_on' => ['required', 'date_format:Y-m-d'],
            'period_ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_starts_on'],
        ]);
        $this->authorizeBranch($request, (int) $data['branch_id']);
        DB::transaction(function () use ($data, $request): void {
            Branch::query()->lockForUpdate()->findOrFail($data['branch_id']);
            if (PayrollRun::query()->where('branch_id', $data['branch_id'])
                ->whereDate('period_starts_on', $data['period_starts_on'])
                ->whereDate('period_ends_on', $data['period_ends_on'])->exists()) {
                throw ValidationException::withMessages([
                    'period_starts_on' => 'A payroll run already exists for this branch and period.',
                ]);
            }
            $run = PayrollRun::query()->create([
                ...$data,
                'created_by' => $request->user()->id,
            ]);
            $this->recordEvent($request, $run, 'created');
        });

        return back()->with('status', 'Draft payroll run created. No salary, attendance, leave, advance, tax, or overtime rules are calculated automatically.');
    }

    public function storeItem(Request $request, PayrollRun $run): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        $data = $request->validate([
            'employee_code' => ['required', 'string', 'max:64'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        DB::transaction(function () use ($data, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $employee = Employee::query()->visibleTo($request->user())
                ->where('employee_code', $data['employee_code'])
                ->where('branch_id', $run->branch_id)->firstOrFail();
            if ($run->items()->where('employee_id', $employee->id)->exists()) {
                throw ValidationException::withMessages([
                    'employee_code' => 'This employee is already included in the payroll period.',
                ]);
            }
            $compensation = EmployeeCompensationRecord::query()
                ->where('employee_id', $employee->id)
                ->whereDate('effective_from', '<=', $run->period_ends_on)
                ->where(fn ($query) => $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $run->period_ends_on))
                ->orderByDesc('effective_from')->first();
            if ($compensation && strtoupper($data['currency_code']) !== $compensation->currency_code) {
                throw ValidationException::withMessages([
                    'currency_code' => 'The payroll item currency must match the employee salary record currency.',
                ]);
            }
            $attendance = $employee->attendanceRecords()
                ->with('statusOption:id,code,name')
                ->whereBetween('work_date', [$run->period_starts_on, $run->period_ends_on])
                ->where('workflow_state', 'reviewed')
                ->orderBy('work_date')->get()
                ->map(fn ($record) => [
                    'work_date' => $record->work_date->toDateString(),
                    'status' => $record->statusOption?->code,
                    'check_in' => $record->check_in,
                    'check_out' => $record->check_out,
                    'reviewed_at' => $record->reviewed_at?->toIso8601String(),
                ])->all();

            PayrollItem::query()->create([
                'payroll_run_id' => $run->id,
                'employee_id' => $employee->id,
                'currency_code' => strtoupper($data['currency_code']),
                'employee_snapshot' => [
                    'employee_code' => $employee->employee_code,
                    'full_name' => $employee->full_name,
                    'branch_name' => $run->branch()->value('name'),
                ],
                'salary_snapshot' => $compensation ? [
                    'basic_salary' => $compensation->basic_salary,
                    'currency_code' => $compensation->currency_code,
                    'allowances' => $compensation->allowances,
                    'effective_from' => $compensation->effective_from->toDateString(),
                    'effective_until' => $compensation->effective_until?->toDateString(),
                ] : null,
                'attendance_snapshot' => $attendance,
            ]);
            $this->recordEvent($request, $run, 'employee_added', 'employee_id='.$employee->id);
        });

        return back()->with('status', 'Employee added with salary and reviewed-attendance snapshots. Enter each earning and deduction manually.');
    }

    public function storeComponent(Request $request, PayrollRun $run, PayrollItem $item): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless($run->status === 'draft' && (int) $item->payroll_run_id === (int) $run->id, 404);
        $data = $request->validate([
            'component_type' => ['required', Rule::in(['earning', 'deduction'])],
            'name' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($data, $item, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $item = PayrollItem::query()->lockForUpdate()->findOrFail($item->id);
            PayrollComponent::query()->create([
                ...$data,
                'payroll_item_id' => $item->id,
                'created_by' => $request->user()->id,
            ]);
            [$earnings, $deductions] = $this->componentTotals($item);
            if ($deductions > $earnings) {
                throw ValidationException::withMessages([
                    'amount' => 'Total deductions cannot exceed total earnings. Correct the draft components before continuing.',
                ]);
            }
            $item->update([
                'earnings_total' => $this->formatMinorUnits($earnings),
                'deductions_total' => $this->formatMinorUnits($deductions),
                'net_total' => $this->formatMinorUnits($earnings - $deductions),
            ]);
            $this->recordEvent($request, $run, 'component_added', 'payroll_item_id='.$item->id);
        });

        return back()->with('status', 'Manual payroll component saved. Totals only sum explicitly entered components.');
    }

    public function deleteComponent(Request $request, PayrollRun $run, PayrollItem $item, PayrollComponent $component): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless($run->status === 'draft' && (int) $item->payroll_run_id === (int) $run->id
            && (int) $component->payroll_item_id === (int) $item->id, 404);

        DB::transaction(function () use ($component, $item, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            abort_unless($run->status === 'draft', 409);
            $component->delete();
            [$earnings, $deductions] = $this->componentTotals($item);
            if ($deductions > $earnings) {
                throw ValidationException::withMessages([
                    'component' => 'This earning cannot be removed while deductions exceed remaining earnings.',
                ]);
            }
            $item->update([
                'earnings_total' => $this->formatMinorUnits($earnings),
                'deductions_total' => $this->formatMinorUnits($deductions),
                'net_total' => $this->formatMinorUnits($earnings - $deductions),
            ]);
            $this->recordEvent($request, $run, 'component_removed', 'payroll_item_id='.$item->id);
        });

        return back()->with('status', 'Draft component removed and totals recalculated.');
    }

    public function transition(Request $request, PayrollRun $run, string $action): RedirectResponse
    {
        $permission = [
            'review' => 'payroll.review',
            'approve' => 'payroll.approve',
            'finalize' => 'payroll.finalize',
            'paid' => 'payroll.mark-paid',
        ][$action] ?? null;
        abort_unless(
            $permission && $request->user()->can($permission) && $request->user()->can('employees.salary.view'),
            403
        );
        $run = $this->visibleRun($request, $run);

        DB::transaction(function () use ($action, $request, $run): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            if ($action === 'review') {
                abort_unless($run->status === 'draft' && $run->items()->exists(), 409);
                abort_unless((int) $run->created_by !== (int) $request->user()->id, 403);
                $run->update(['status' => 'reviewed', 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
            } elseif ($action === 'approve') {
                abort_unless($run->status === 'reviewed', 409);
                abort_unless((int) $run->created_by !== (int) $request->user()->id
                    && (int) $run->reviewed_by !== (int) $request->user()->id, 403);
                $run->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
            } elseif ($action === 'finalize') {
                abort_unless($run->status === 'approved' && (int) $run->approved_by !== (int) $request->user()->id, 409);
                $run->update(['status' => 'finalized', 'finalized_by' => $request->user()->id, 'finalized_at' => now()]);
            } else {
                abort_unless($run->status === 'finalized', 409);
                $data = $request->validate(['paid_on' => ['required', 'date_format:Y-m-d']]);
                $run->update(['status' => 'paid', 'paid_on' => $data['paid_on']]);
            }
            $this->recordEvent($request, $run, $action);
        });

        return back()->with('status', 'Payroll run status updated.');
    }

    public function storeAdjustment(Request $request, PayrollRun $run, PayrollItem $item): RedirectResponse
    {
        $this->authorizePayrollManagement($request);
        $run = $this->visibleRun($request, $run);
        abort_unless(in_array($run->status, ['finalized', 'paid'], true)
            && (int) $item->payroll_run_id === (int) $run->id, 404);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        PayrollAdjustment::query()->create([
            ...$data,
            'payroll_item_id' => $item->id,
            'currency_code' => $item->currency_code,
            'created_by' => $request->user()->id,
            'created_at' => now(),
        ]);
        $this->recordEvent($request, $run, 'adjustment_recorded', 'payroll_item_id='.$item->id);

        return back()->with('status', 'Adjustment recorded separately; the finalized payroll was not changed.');
    }

    public function slip(Request $request, PayrollRun $run, PayrollItem $item): Response
    {
        abort_unless($request->user()->can('payroll.print')
            && $request->user()->can('employees.salary.view')
            && $request->user()->can('employees.salary.print'), 403);
        $run = $this->visibleRun($request, $run);
        abort_unless((int) $item->payroll_run_id === (int) $run->id
            && in_array($run->status, ['finalized', 'paid'], true), 404);
        $item->load(['employee.branch', 'components', 'adjustments']);

        return Pdf::loadView('payroll.slip', compact('run', 'item'))
            ->setPaper('a4')
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false])
            ->download('payslip-'.($item->employee_snapshot['employee_code'] ?? $item->employee->employee_code).'-'.$run->period_starts_on->format('Y-m-d').'.pdf');
    }

    private function visibleRun(Request $request, PayrollRun $run): PayrollRun
    {
        $this->authorizeBranch($request, (int) $run->branch_id);

        return $run;
    }

    private function authorizePayrollManagement(Request $request): void
    {
        abort_unless($request->user()->can('payroll.create')
            && $request->user()->can('employees.salary.view'), 403);
    }

    private function visibleBranchIds($user): array
    {
        if ($user->hasAnyRole(['super-admin', 'hr-admin'])) {
            return Branch::query()->pluck('id')->all();
        }

        return $user->branches()->pluck('branches.id')->all();
    }

    private function authorizeBranch(Request $request, int $branchId): void
    {
        abort_unless(in_array($branchId, $this->visibleBranchIds($request->user()), true), 404);
    }

    private function recordEvent(Request $request, PayrollRun $run, string $event, ?string $note = null): void
    {
        PayrollEvent::query()->create([
            'payroll_run_id' => $run->id,
            'actor_id' => $request->user()->id,
            'event' => $event,
            'note' => $note,
            'created_at' => now(),
        ]);
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => 'payroll.'.$event,
            'subject_type' => PayrollRun::class,
            'subject_id' => $run->id,
            'properties' => ['branch_id' => $run->branch_id],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    private function minorUnits(string|int|float|null $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw new \InvalidArgumentException('Amount must be a non-negative decimal with at most two places.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    /**
     * @return array{int, int}
     */
    private function componentTotals(PayrollItem $item): array
    {
        $earnings = 0;
        $deductions = 0;
        foreach ($item->components()->get(['component_type', 'amount']) as $component) {
            if ($component->component_type === 'earning') {
                $earnings += $this->minorUnits($component->amount);
            } else {
                $deductions += $this->minorUnits($component->amount);
            }
        }

        return [$earnings, $deductions];
    }

    private function formatMinorUnits(int $amount): string
    {
        return intdiv($amount, 100).'.'.str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }
}
