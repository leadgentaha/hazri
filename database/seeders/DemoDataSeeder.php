<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\AttendanceStatusOption;
use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\Candidate;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeCompensationRecord;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\EmployeeShiftAssignment;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fictional demo data for local testing only. Run against an empty, separate
 * database: `php artisan db:seed --class=DemoDataSeeder`. Refuses to run in
 * production or when employees already exist, so real data is never mixed in.
 *
 * The demo super-admin's password comes from DEMO_ADMIN_PASSWORD, or a random
 * one is generated and printed once.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Demo data must never be seeded in production.');
        }
        if (Employee::query()->exists()) {
            throw new RuntimeException('Demo data is only seeded into an empty database.');
        }

        $this->call(RolePermissionSeeder::class);

        $password = (string) (env('DEMO_ADMIN_PASSWORD') ?: Str::password(16, symbols: false));
        $admin = User::query()->create([
            'name' => 'Demo Admin',
            'email' => 'admin@demo.test',
            'password' => Hash::make($password),
            'is_active' => true,
        ]);
        $admin->assignRole('super-admin');
        $this->command?->info('Demo super-admin: admin@demo.test');
        if (! env('DEMO_ADMIN_PASSWORD')) {
            $this->command?->warn("Generated password: {$password}");
        }

        $designations = collect(['Officer', 'Supervisor', 'Accountant', 'Sales Associate'])
            ->map(fn ($name) => Designation::query()->create(['name' => $name, 'is_active' => true]));

        $month = CarbonImmutable::now()->startOfMonth();
        $names = [
            'Ayesha Khan', 'Bilal Ahmed', 'Sana Malik', 'Usman Tariq', 'Hina Raza', 'Faisal Iqbal',
            'Zara Hussain', 'Omar Sheikh', 'Nida Javed', 'Kamran Ali', 'Mehwish Butt', 'Adeel Siddiqui',
        ];

        foreach ([['LHR', 'Lahore Head Office'], ['KHI', 'Karachi Branch']] as $b => [$code, $branchName]) {
            $branch = Branch::query()->create(['code' => $code, 'name' => $branchName, 'is_active' => true]);
            $departments = collect(['Operations', 'Finance', 'Sales'])
                ->map(fn ($name) => Department::query()->create(['branch_id' => $branch->id, 'name' => $name, 'is_active' => true]));
            $shift = Shift::query()->create([
                'branch_id' => $branch->id, 'code' => 'DAY', 'name' => 'Day shift',
                'starts_at' => '09:00:00', 'ends_at' => '17:00:00', 'grace_period_minutes' => 10,
                'scheduled_weekdays' => [1, 2, 3, 4, 5, 6], 'is_active' => true,
            ]);
            $present = AttendanceStatusOption::query()->create(['branch_id' => $branch->id, 'code' => 'present', 'label' => 'Present', 'is_active' => true]);
            $absent = AttendanceStatusOption::query()->create(['branch_id' => $branch->id, 'code' => 'absent', 'label' => 'Absent', 'is_active' => true]);
            AttendanceStatusOption::query()->create(['branch_id' => $branch->id, 'code' => 'leave', 'label' => 'On leave', 'is_active' => true]);
            $leaveType = EmployeeLeaveType::query()->create(['branch_id' => $branch->id, 'code' => 'CASUAL', 'name' => 'Casual leave', 'is_paid' => true, 'is_active' => true]);
            EmployeeLeaveType::query()->create(['branch_id' => $branch->id, 'code' => 'SICK', 'name' => 'Sick leave', 'is_paid' => true, 'is_active' => true]);
            BranchHoliday::query()->create([
                'branch_id' => $branch->id, 'holiday_date' => $month->addDays(24)->toDateString(),
                'name' => 'Demo public holiday', 'category' => 'public', 'is_active' => true,
            ]);

            for ($i = 0; $i < 6; $i++) {
                $n = $b * 6 + $i;
                $employee = Employee::query()->create([
                    'employee_code' => sprintf('%s-%03d', $code, $i + 1),
                    'full_name' => $names[$n],
                    'email' => Str::slug($names[$n], '.').'@demo.test',
                    'phone' => '0300000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
                    'joining_date' => $i === 5 ? $month->addDays(4)->toDateString() : '2024-03-01',
                    'employment_type' => 'Full-time',
                    'status' => 'active',
                    'branch_id' => $branch->id,
                    'department_id' => $departments[$i % 3]->id,
                    'designation_id' => $designations[$i % 4]->id,
                ]);
                EmployeeCompensationRecord::query()->create([
                    'employee_id' => $employee->id, 'basic_salary' => (string) (40000 + $n * 2500),
                    'currency_code' => 'PKR', 'allowances' => [['name' => 'Transport', 'amount' => '3000']],
                    'effective_from' => '2024-03-01', 'created_by' => $admin->id,
                ]);
                EmployeeShiftAssignment::query()->create([
                    'employee_id' => $employee->id, 'shift_id' => $shift->id,
                    'effective_from' => $employee->joining_date->toDateString(),
                ]);

                // Attendance for working days so far this month, with a few lates and absences.
                for ($day = $month; $day->lt(CarbonImmutable::today()); $day = $day->addDay()) {
                    if ($day->isSunday() || $day->lt($employee->joining_date)) {
                        continue;
                    }
                    $isAbsent = ($day->day + $n) % 11 === 0;
                    $isLate = ! $isAbsent && ($day->day + $n) % 5 === 0;
                    AttendanceRecord::query()->create([
                        'employee_id' => $employee->id, 'shift_id' => $shift->id,
                        'status_option_id' => $isAbsent ? $absent->id : $present->id,
                        'work_date' => $day->toDateString(),
                        'check_in' => $isAbsent ? null : ($isLate ? '09:25:00' : '08:55:00'),
                        'check_out' => $isAbsent ? null : '17:05:00',
                        'workflow_state' => $day->lt(CarbonImmutable::today()->subDays(3)) ? 'reviewed' : 'entered',
                    ]);
                }

                if ($i === 1) {
                    EmployeeLeaveRequest::query()->create([
                        'employee_id' => $employee->id, 'branch_id' => $branch->id, 'leave_type_id' => $leaveType->id,
                        'starts_on' => CarbonImmutable::today()->addDays(3)->toDateString(),
                        'ends_on' => CarbonImmutable::today()->addDays(4)->toDateString(),
                        'reason' => 'Family event', 'status' => 'pending', 'submitted_by' => $admin->id,
                    ]);
                }
                if ($i === 2) {
                    EmployeeAdvance::query()->create([
                        'employee_id' => $employee->id, 'branch_id' => $branch->id, 'requested_amount' => '15000.00',
                        'currency_code' => 'PKR', 'reason' => 'Medical expense', 'status' => 'pending',
                        'submitted_by' => $admin->id,
                    ]);
                }
            }

            Candidate::query()->create([
                'branch_id' => $branch->id, 'department_id' => $departments[2]->id, 'designation_id' => $designations[3]->id,
                'full_name' => $b === 0 ? 'Rabia Noor' : 'Hamza Qureshi', 'applied_on' => CarbonImmutable::today()->subDays(5)->toDateString(),
                'source' => 'Referral', 'status' => 'applied', 'created_by' => $admin->id,
            ]);
        }
    }
}
