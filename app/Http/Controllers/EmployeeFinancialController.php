<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmployeeBankDetailsRequest;
use App\Http\Requests\StoreEmployeeCompensationRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeBankDetail;
use App\Models\EmployeeCompensationRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeFinancialController extends Controller
{
    public function storeCompensation(
        StoreEmployeeCompensationRequest $request,
        Employee $employee,
    ): RedirectResponse {
        $employee = $this->visibleEmployee($request->user(), $employee->id);
        $data = $request->validated();

        DB::transaction(function () use ($request, $employee, $data): void {
            $employee = Employee::query()
                ->visibleTo($request->user())
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->closeCurrentPeriod($employee->compensationRecords()->lockForUpdate()->get(), $data['effective_from']);

            $record = EmployeeCompensationRecord::query()->create([
                'employee_id' => $employee->id,
                'basic_salary' => $data['basic_salary'],
                'currency_code' => $data['currency_code'],
                'allowances' => $data['allowances'] ?? [],
                'effective_from' => $data['effective_from'],
                'created_by' => $request->user()->id,
            ]);
            $this->recordAudit($request, 'employee.compensation_created', $employee, [
                'record_id' => $record->id,
                'effective_from' => $record->effective_from->format('Y-m-d'),
                'currency_code' => $record->currency_code,
                'fields' => ['basic_salary', 'allowances'],
            ]);
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Compensation record added to effective-dated history.');
    }

    public function storeBankDetails(
        StoreEmployeeBankDetailsRequest $request,
        Employee $employee,
    ): RedirectResponse {
        $employee = $this->visibleEmployee($request->user(), $employee->id);
        $data = $request->validated();

        DB::transaction(function () use ($request, $employee, $data): void {
            $employee = Employee::query()
                ->visibleTo($request->user())
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->firstOrFail();
            $this->closeCurrentPeriod($employee->bankDetails()->lockForUpdate()->get(), $data['effective_from']);

            $record = EmployeeBankDetail::query()->create([
                'employee_id' => $employee->id,
                'bank_name' => $data['bank_name'],
                'account_holder' => $data['account_holder'],
                'account_number' => $data['account_number'],
                'iban' => $data['iban'] ?? null,
                'effective_from' => $data['effective_from'],
                'created_by' => $request->user()->id,
            ]);
            $this->recordAudit($request, 'employee.bank_details_created', $employee, [
                'record_id' => $record->id,
                'effective_from' => $record->effective_from->format('Y-m-d'),
                'fields' => ['bank_name', 'account_holder', 'account_number', 'iban'],
            ]);
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Bank details added to effective-dated history.');
    }

    private function visibleEmployee(User $user, int $employeeId): Employee
    {
        return Employee::query()->visibleTo($user)->findOrFail($employeeId);
    }

    /**
     * @param  Collection<int, EmployeeCompensationRecord|EmployeeBankDetail>  $records
     */
    private function closeCurrentPeriod($records, string $effectiveFrom): void
    {
        foreach ($records as $record) {
            $recordStart = $record->effective_from->format('Y-m-d');
            $recordEnd = $record->effective_until?->format('Y-m-d');
            if ($recordStart >= $effectiveFrom) {
                throw ValidationException::withMessages([
                    'effective_from' => 'The new effective date overlaps or precedes an existing financial record.',
                ]);
            }
            if ($recordEnd === null) {
                $record->update([
                    'effective_until' => CarbonImmutable::createFromFormat('Y-m-d', $effectiveFrom)
                        ->subDay()
                        ->format('Y-m-d'),
                ]);
            } elseif ($recordEnd >= $effectiveFrom) {
                throw ValidationException::withMessages([
                    'effective_from' => 'The new effective date overlaps an existing financial record.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordAudit(
        Request $request,
        string $event,
        Employee $employee,
        array $properties,
    ): void {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => Employee::class,
            'subject_id' => $employee->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
