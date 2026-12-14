<?php

namespace App\Services\Payroll;

use App\Models\AttendanceRecord;
use App\Models\BranchHoliday;
use App\Models\BranchPayrollPolicy;
use App\Models\Employee;
use App\Models\EmployeeCompensationRecord;
use App\Models\EmployeeLeaveRequest;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Works out one employee's monthly attendance outcome and the resulting
 * payroll lines, using the branch payroll policy the owner confirmed:
 * salary covers 30 days with a monthly allowance of off days (4 by default);
 * off days beyond the allowance, days before joining and late arrivals are
 * deducted at the day rate. Manual payroll lines are handled by the caller.
 *
 * All money is handled in minor units (paisa/cents) as integers.
 */
class AttendancePayrollCalculator
{
    /**
     * @return array{
     *     summary: array<string, mixed>,
     *     earnings: list<array{name: string, amount: int, notes: string}>,
     *     deductions: list<array{name: string, amount: int, notes: string}>
     * }
     */
    public function calculate(Employee $employee, CarbonInterface $periodStart, CarbonInterface $periodEnd, BranchPayrollPolicy $policy): array
    {
        $start = CarbonImmutable::parse($periodStart->toDateString());
        $end = CarbonImmutable::parse($periodEnd->toDateString());
        if (! $start->isSameDay($start->startOfMonth()) || ! $end->isSameDay($start->endOfMonth())) {
            throw ValidationException::withMessages([
                'calculation' => 'Automatic calculation needs a payroll period covering exactly one calendar month.',
            ]);
        }

        $compensation = EmployeeCompensationRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('effective_from', '<=', $end)
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $end))
            ->orderByDesc('effective_from')->first();
        if (! $compensation) {
            throw ValidationException::withMessages([
                'calculation' => 'This employee has no salary record for the period. Add one under the employee profile first.',
            ]);
        }

        $attendance = $this->attendanceOutcome($employee, $start, $end, $policy);

        $basic = $this->minorUnits($compensation->basic_salary);
        $divisor = max(1, (int) $policy->daily_rate_divisor);
        $dayAmount = fn (int|float $days): int => (int) round($basic * $days / $divisor);

        $earnings = [[
            'name' => 'Basic salary',
            'amount' => $basic,
            'notes' => 'From salary record effective '.$compensation->effective_from->toDateString().'.',
        ]];
        foreach ((array) $compensation->allowances as $allowance) {
            $amount = $this->minorUnits($allowance['amount'] ?? 0);
            if ($amount > 0) {
                $earnings[] = [
                    'name' => mb_substr('Allowance: '.($allowance['name'] ?? 'Allowance'), 0, 100),
                    'amount' => $amount,
                    'notes' => 'From salary record.',
                ];
            }
        }

        $deductions = [];
        $rateNote = "Day rate = basic salary / {$divisor}.";
        $allowedOff = (float) $policy->allowed_off_days_per_month;
        $extraOff = max(0, $attendance['off_days'] - $allowedOff);
        if ($extraOff > 0) {
            $deductions[] = [
                'name' => 'Off days beyond allowance ('.$this->formatDays($extraOff).' day(s))',
                'amount' => $dayAmount($extraOff),
                'notes' => $rateNote." {$attendance['off_days']} off day(s) in the month, ".$this->formatDays($allowedOff).' allowed. '
                    ."Absent/off {$attendance['marked_off_days']}, leave {$attendance['leave_days']}, weekly off {$attendance['weekly_off_days']}, no entry {$attendance['unmarked_off_days']}.",
            ];
        }
        if ($attendance['pre_joining_days'] > 0) {
            $deductions[] = [
                'name' => "Before joining date ({$attendance['pre_joining_days']} day(s))",
                'amount' => $dayAmount($attendance['pre_joining_days']),
                'notes' => $rateNote.' Days in the month before the employee joined are not paid.',
            ];
        }

        $lateDays = 0;
        if ($policy->late_deduction_enabled && $policy->lates_per_deducted_day > 0) {
            $lateDays = intdiv($attendance['late_count'], (int) $policy->lates_per_deducted_day);
        }
        if ($lateDays > 0) {
            $deductions[] = [
                'name' => "Late ({$attendance['late_count']} late = {$lateDays} day(s))",
                'amount' => $dayAmount($lateDays),
                'notes' => $rateNote." Every {$policy->lates_per_deducted_day} late arrivals deduct one day.",
            ];
        }

        return [
            'summary' => [
                ...$attendance,
                'allowed_off_days' => $this->formatDays($allowedOff),
                'extra_off_days' => $this->formatDays($extraOff),
                'late_deducted_days' => $lateDays,
                'policy' => [
                    'auto_absent_enabled' => (bool) $policy->auto_absent_enabled,
                    'off_status_codes' => $policy->off_status_codes,
                    'late_deduction_enabled' => (bool) $policy->late_deduction_enabled,
                    'lates_per_deducted_day' => (int) $policy->lates_per_deducted_day,
                    'allowed_off_days_per_month' => $this->formatDays($allowedOff),
                    'daily_rate_divisor' => $divisor,
                ],
                'salary_record_effective_from' => $compensation->effective_from->toDateString(),
                'currency_code' => $compensation->currency_code,
                'calculated_at' => now()->toIso8601String(),
            ],
            'earnings' => $earnings,
            'deductions' => $deductions,
        ];
    }

    /**
     * Day-by-day outcome for the month. A day counts as worked when it has an
     * attendance record whose status is not an off status. Every other day,
     * except a paid branch holiday, is an off day: an off/absent status, approved
     * leave, a weekly-off entry or, when auto-absent is on, no entry at all.
     * Days after today with no entry have not happened yet: they are counted
     * as future days, never as off days, so a mid-month calculation does not
     * deduct the rest of the month.
     *
     * @return array{days_in_period: int, worked_days: int, off_days: int, marked_off_days: int,
     *     leave_days: int, weekly_off_days: int, unmarked_off_days: int, unmarked_days: int,
     *     holiday_days: int, pre_joining_days: int, late_count: int, late_minutes: int,
     *     unreviewed_records: int, future_days: int, off_dates: list<string>, late_dates: list<string>}
     */
    public function attendanceOutcome(Employee $employee, CarbonImmutable $start, CarbonImmutable $end, BranchPayrollPolicy $policy): array
    {
        $holidays = BranchHoliday::query()
            ->where('branch_id', $employee->branch_id)
            ->where('is_active', true)
            ->whereDate('holiday_date', '>=', $start->toDateString())
            ->whereDate('holiday_date', '<=', $end->toDateString())
            ->get()
            ->mapWithKeys(fn ($holiday) => [$holiday->holiday_date->toDateString() => $holiday->category]);

        $leaveDates = [];
        EmployeeLeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('starts_on', '<=', $end)
            ->whereDate('ends_on', '>=', $start)
            ->get()
            ->each(function ($leave) use (&$leaveDates, $start, $end): void {
                $day = CarbonImmutable::parse($leave->starts_on->toDateString())->max($start);
                $last = CarbonImmutable::parse($leave->ends_on->toDateString())->min($end);
                for (; $day->lte($last); $day = $day->addDay()) {
                    $leaveDates[$day->toDateString()] = true;
                }
            });

        $records = AttendanceRecord::query()
            ->with(['statusOption:id,code', 'shift:id,starts_at,grace_period_minutes'])
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $start->toDateString())
            ->whereDate('work_date', '<=', $end->toDateString())
            ->orderBy('check_in')
            ->get()
            ->groupBy(fn ($record) => $record->work_date->toDateString());

        $joinedOn = $employee->joining_date ? CarbonImmutable::parse($employee->joining_date->toDateString()) : null;
        $offCodes = $policy->offStatusCodes();
        $today = CarbonImmutable::today();

        $result = [
            'days_in_period' => 0, 'worked_days' => 0, 'off_days' => 0, 'marked_off_days' => 0,
            'leave_days' => 0, 'weekly_off_days' => 0, 'unmarked_off_days' => 0, 'unmarked_days' => 0,
            'holiday_days' => 0, 'pre_joining_days' => 0, 'late_count' => 0, 'late_minutes' => 0,
            'unreviewed_records' => 0, 'future_days' => 0, 'off_dates' => [], 'late_dates' => [],
        ];

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $result['days_in_period']++;
            $date = $day->toDateString();
            if ($joinedOn && $day->lt($joinedOn)) {
                $result['pre_joining_days']++;

                continue;
            }

            $holidayCategory = $holidays->get($date);
            if ($holidayCategory !== null && $holidayCategory !== 'weekly_off') {
                $result['holiday_days']++;

                continue;
            }

            $dayRecords = $records->get($date, collect());
            if ($dayRecords->isEmpty() && $day->gt($today)) {
                $result['future_days']++;

                continue;
            }
            $result['unreviewed_records'] += $dayRecords->where('workflow_state', '!=', 'reviewed')->count();
            $worked = $dayRecords->first(
                fn ($record) => ! in_array(strtolower((string) $record->statusOption?->code), $offCodes, true)
            );

            if ($worked) {
                $result['worked_days']++;
                $minutesLate = $this->minutesLate(
                    $worked->check_in,
                    $worked->shift?->starts_at,
                    (int) $worked->shift?->grace_period_minutes,
                );
                if ($minutesLate > 0) {
                    $result['late_count']++;
                    $result['late_minutes'] += $minutesLate;
                    $result['late_dates'][] = $date;
                }

                continue;
            }

            if ($dayRecords->isNotEmpty()) {
                $result['marked_off_days']++;
            } elseif (isset($leaveDates[$date])) {
                $result['leave_days']++;
            } elseif ($holidayCategory === 'weekly_off') {
                $result['weekly_off_days']++;
            } elseif ($policy->auto_absent_enabled) {
                $result['unmarked_off_days']++;
            } else {
                $result['unmarked_days']++;

                continue;
            }
            $result['off_days']++;
            $result['off_dates'][] = $date;
        }

        return $result;
    }

    /**
     * Minutes after shift start plus grace. A missing check-in is not late.
     */
    public function minutesLate(?string $checkIn, ?string $shiftStart, int $graceMinutes): int
    {
        if (! $checkIn || ! $shiftStart) {
            return 0;
        }
        $arrived = $this->secondsOfDay($checkIn);
        $allowed = $this->secondsOfDay($shiftStart) + max(0, $graceMinutes) * 60;
        if ($arrived <= $allowed) {
            return 0;
        }

        // Minutes counted from the shift start, as on the desktop version.
        return intdiv($arrived - $this->secondsOfDay($shiftStart) + 59, 60);
    }

    private function secondsOfDay(string $time): int
    {
        $parts = array_map('intval', explode(':', $time) + [0, 0, 0]);

        return $parts[0] * 3600 + $parts[1] * 60 + $parts[2];
    }

    private function minorUnits(string|int|float|null $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            return (int) round(((float) $value) * 100);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function formatDays(float $days): string
    {
        return rtrim(rtrim(number_format($days, 2, '.', ''), '0'), '.');
    }
}
