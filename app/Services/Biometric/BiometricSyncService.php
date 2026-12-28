<?php

namespace App\Services\Biometric;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordVersion;
use App\Models\AttendanceStatusOption;
use App\Models\AuditLog;
use App\Models\BiometricAttendanceLog;
use App\Models\BiometricDevice;
use App\Models\Employee;
use App\Models\Shift;
use App\Services\Payroll\AttendancePayrollCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BiometricSyncService
{
    private const MIN_PUNCH_DATE = '2026-12-01';

    public function __construct(
        private readonly AttendancePayrollCalculator $calculator,
    ) {}

    /**
     * Store raw punches idempotently and, if enabled, create/update attendance records.
     *
     * @param  list<array{device_user_id: string, punched_at: string, punch_state?: int, verify_mode?: int}>  $punches
     * @return array{received: int, stored: int, matched_employees: int, attendance_created: int, attendance_updated: int}
     */
    public function ingest(BiometricDevice $device, array $punches, int $actorId, ?string $ipAddress = null): array
    {
        $employees = Employee::query()
            ->where('branch_id', $device->branch_id)
            ->where('status', 'active')
            ->whereNull('archived_at')
            ->get(['id', 'employee_code', 'branch_id', 'department_id', 'joining_date']);

        $lookup = [];
        foreach ($employees as $emp) {
            $lookup[strtolower(trim($emp->employee_code))] = $emp;
            $lookup[(string) $emp->id] = $emp;
            if (preg_match('/(\d+)$/', $emp->employee_code, $m)) {
                $lookup[ltrim($m[1], '0') ?: '0'] = $emp;
                $lookup[$m[1]] = $emp;
            }
        }

        $storedLogs = [];
        $matchedEmpIds = [];

        DB::transaction(function () use ($device, $punches, $lookup, &$storedLogs, &$matchedEmpIds): void {
            foreach ($punches as $punch) {
                $uid = trim((string) ($punch['device_user_id'] ?? ''));
                $parsedAt = CarbonImmutable::parse($punch['punched_at']);
                $punchedDate = $parsedAt->format('Y-m-d');
                $punchedAt = $parsedAt->format('Y-m-d H:i:s');
                if ($uid === '' || $punchedDate < self::MIN_PUNCH_DATE) {
                    continue;
                }

                $emp = $lookup[strtolower($uid)] ?? $lookup[ltrim($uid, '0') ?: '0'] ?? null;
                if ($emp && $emp->joining_date && $punchedDate < $emp->joining_date->format('Y-m-d')) {
                    continue;
                }
                if ($emp) {
                    $matchedEmpIds[$emp->id] = true;
                }

                $existing = BiometricAttendanceLog::query()
                    ->where('biometric_device_id', $device->id)
                    ->where('device_user_id', $uid)
                    ->where('punched_at', $punchedAt)
                    ->first();

                if ($existing) {
                    if ($emp && ! $existing->employee_id) {
                        $existing->update(['employee_id' => $emp->id]);
                    }
                    $storedLogs[] = $existing;

                    continue;
                }

                $storedLogs[] = BiometricAttendanceLog::query()->create([
                    'biometric_device_id' => $device->id,
                    'employee_id' => $emp?->id,
                    'device_user_id' => $uid,
                    'punched_at' => $punchedAt,
                    'punch_state' => (int) ($punch['punch_state'] ?? 0),
                    'verify_mode' => (int) ($punch['verify_mode'] ?? 1),
                    'created_at' => now(),
                ]);
            }
        });

        $created = 0;
        $updated = 0;

        if ($device->auto_create_attendance) {
            $unlinkedLogs = BiometricAttendanceLog::query()
                ->where('biometric_device_id', $device->id)
                ->whereNull('attendance_record_id')
                ->whereNotNull('employee_id')
                ->get();
            $logsToSync = collect($storedLogs)->merge($unlinkedLogs)->unique('id')->values()->all();
            [$created, $updated] = $this->syncLogsToAttendance($device, $logsToSync, $actorId);
        }

        $device->update([
            'last_synced_at' => now(),
            'last_sync_status' => 'ok',
            'last_sync_message' => count($punches).' punch(es) processed; '.$created.' attendance created, '.$updated.' updated.',
        ]);

        AuditLog::query()->create([
            'actor_id' => $actorId,
            'event' => 'biometric.device_synced',
            'subject_type' => BiometricDevice::class,
            'subject_id' => $device->id,
            'properties' => [
                'received' => count($punches),
                'attendance_created' => $created,
                'attendance_updated' => $updated,
            ],
            'ip_address' => $ipAddress,
            'created_at' => now(),
        ]);

        return [
            'received' => count($punches),
            'stored' => count($storedLogs),
            'matched_employees' => count($matchedEmpIds),
            'attendance_created' => $created,
            'attendance_updated' => $updated,
        ];
    }

    /**
     * @param  list<BiometricAttendanceLog>  $logs
     * @return array{0: int, 1: int}
     */
    public function syncLogsToAttendance(BiometricDevice $device, array $logs, int $actorId): array
    {
        $branchOptions = AttendanceStatusOption::query()
            ->where('branch_id', $device->branch_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $presentOption = $branchOptions->first(fn (AttendanceStatusOption $o) => strtolower($o->code) === 'present')
            ?? $branchOptions->first(fn (AttendanceStatusOption $o) => strtolower($o->label) === 'present')
            ?? $branchOptions->first(fn (AttendanceStatusOption $o) => strtolower($o->code) === 'p' || str_starts_with(strtolower($o->label), 'present'))
            ?? $branchOptions->first(fn (AttendanceStatusOption $o) => ! in_array(strtolower($o->code), ['absent', 'leave', 'off', 'late'], true) && ! str_contains(strtolower($o->label), 'absent'))
            ?? $branchOptions->first();

        if (! $presentOption) {
            return [0, 0];
        }

        $lateOption = $branchOptions->first(fn (AttendanceStatusOption $o) => strtolower($o->code) === 'late')
            ?? $branchOptions->first(fn (AttendanceStatusOption $o) => strtolower($o->label) === 'late' || str_starts_with(strtolower($o->label), 'late'));

        $grouped = collect($logs)
            ->filter(fn (BiometricAttendanceLog $log) => $log->employee_id !== null)
            ->groupBy(fn (BiometricAttendanceLog $log) => $log->employee_id.'|'.$log->punched_at->format('Y-m-d'));

        $fallbackShift = $device->defaultShift
            ?? Shift::query()->forBranches([$device->branch_id])->where('is_active', true)->orderByRaw('branch_id is null')->orderBy('id')->first();

        $created = 0;
        $updated = 0;

        foreach ($grouped as $key => $dayLogs) {
            [$employeeId, $workDate] = explode('|', $key);
            $allDayLogs = BiometricAttendanceLog::query()
                ->where('employee_id', (int) $employeeId)
                ->whereDate('punched_at', $workDate)
                ->orderBy('punched_at')
                ->get();

            if ($allDayLogs->isEmpty()) {
                continue;
            }

            $shift = $assignment?->shift ?? $fallbackShift;
            if (! $shift || ! $shift->is_active) {
                continue;
            }

            $firstPunch = $allDayLogs->first()->punched_at;
            $halfTime = $this->shiftHalfTime($workDate, $shift->starts_at, $shift->ends_at);
            $lastRawPunch = $allDayLogs->count() > 1 ? $allDayLogs->last()->punched_at : null;
            $lastPunch = $lastRawPunch && $lastRawPunch->gt($firstPunch) && (! $halfTime || $lastRawPunch->gte($halfTime))
                ? $lastRawPunch
                : null;

            $checkIn = $firstPunch->format('H:i:s');
            $checkOut = $lastPunch?->format('H:i:s');

            $lateMinutes = $this->calculator->minutesLate($checkIn, $shift->starts_at, (int) $shift->grace_period_minutes);
            $isLate = $lateOption !== null && $lateMinutes > 0;
            $statusOption = $isLate ? $lateOption : $presentOption;
            $autoNote = $this->buildAutoNote($device, $lateMinutes, $checkOut, $shift->starts_at, $shift->ends_at);

            DB::transaction(function () use ($employeeId, $shift, $workDate, $checkIn, $checkOut, $statusOption, $autoNote, $allDayLogs, $actorId, &$created, &$updated): void {
                $record = AttendanceRecord::query()
                    ->where('employee_id', (int) $employeeId)
                    ->where('shift_id', $shift->id)
                    ->whereDate('work_date', $workDate)
                    ->lockForUpdate()
                    ->first();

                if (! $record) {
                    $record = AttendanceRecord::query()->create([
                        'employee_id' => (int) $employeeId,
                        'shift_id' => $shift->id,
                        'status_option_id' => $statusOption->id,
                        'work_date' => $workDate,
                        'check_in' => $checkIn,
                        'check_out' => $checkOut,
                        'note' => $autoNote,
                        'workflow_state' => 'reviewed',
                        'entered_by' => $actorId,
                        'reviewed_by' => $actorId,
                        'reviewed_at' => now(),
                    ]);
                    AttendanceRecordVersion::query()->create([
                        'attendance_record_id' => $record->id,
                        'version_number' => 1,
                        'action' => 'created',
                        'snapshot' => [
                            'employee_id' => $record->employee_id,
                            'shift_id' => $record->shift_id,
                            'work_date' => $workDate,
                            'status_option_id' => $record->status_option_id,
                            'check_in' => $record->check_in,
                            'check_out' => $record->check_out,
                            'note' => $record->note,
                            'workflow_state' => 'reviewed',
                        ],
                        'actor_id' => $actorId,
                        'created_at' => now(),
                    ]);
                    $created++;
                } else {
                    $updates = [];
                    if (! $record->check_in || $checkIn < $record->check_in) {
                        $updates['check_in'] = $checkIn;
                        $updates['status_option_id'] = $statusOption->id;
                    }
                    if ($checkOut && (! $record->check_out || $checkOut > $record->check_out)) {
                        $updates['check_out'] = $checkOut;
                    }
                    if (in_array($record->workflow_state, ['entered', 'submitted', 'returned'], true)) {
                        $updates['workflow_state'] = 'reviewed';
                        $updates['reviewed_by'] = $actorId;
                        $updates['reviewed_at'] = now();
                    }
                    if ($updates !== [] || ($record->note !== $autoNote && str_contains((string) $record->note, 'Synced from ZKTeco:'))) {
                        $updates['note'] = $autoNote;
                    }
                    if ($updates !== []) {
                        $record->update($updates);
                        $updated++;
                    }
                }

                BiometricAttendanceLog::query()
                    ->whereIn('id', $allDayLogs->pluck('id'))
                    ->whereNull('attendance_record_id')
                    ->update(['attendance_record_id' => $record->id]);
            });
        }

        return [$created, $updated];
    }

    private function buildAutoNote(BiometricDevice $device, int $lateMinutes, ?string $checkOut, ?string $shiftStart, ?string $shiftEnd): string
    {
        $parts = [$lateMinutes > 0 ? "Late ({$lateMinutes}m late)" : 'On time'];

        if ($checkOut && $shiftEnd) {
            $earlyMinutes = $this->minutesEarly($checkOut, $shiftStart, $shiftEnd);
            $parts[] = $earlyMinutes > 0
                ? "Checked out early ({$earlyMinutes}m early)"
                : 'Checked out on time';
        }

        $parts[] = 'Synced from ZKTeco: '.$device->name;

        return implode(' · ', $parts);
    }

    private function minutesEarly(string $checkOut, ?string $shiftStart, string $shiftEnd): int
    {
        $toSeconds = static function (string $time): int {
            $parts = array_map('intval', explode(':', $time) + [0, 0, 0]);

            return $parts[0] * 3600 + $parts[1] * 60 + $parts[2];
        };

        $outSec = $toSeconds($checkOut);
        $endSec = $toSeconds($shiftEnd);
        $startSec = $shiftStart ? $toSeconds($shiftStart) : null;

        if ($startSec !== null && $endSec <= $startSec) {
            $endSec += 86400;
            if ($outSec < $startSec) {
                $outSec += 86400;
            }
        }

        if ($outSec >= $endSec) {
            return 0;
        }

        return intdiv($endSec - $outSec + 59, 60);
    }

    private function shiftHalfTime(string $workDate, ?string $shiftStart, ?string $shiftEnd): ?CarbonImmutable
    {
        if (! $shiftStart || ! $shiftEnd) {
            return null;
        }

        $start = CarbonImmutable::parse($workDate.' '.$shiftStart);
        $end = CarbonImmutable::parse($workDate.' '.$shiftEnd);
        if ($end->lte($start)) {
            $end = $end->addDay();
        }

        return $start->addSeconds(intdiv($end->getTimestamp() - $start->getTimestamp(), 2));
    }
}
