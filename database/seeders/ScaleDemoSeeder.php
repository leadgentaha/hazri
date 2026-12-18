<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\AttendanceStatusOption;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\BranchPayrollPolicy;
use App\Models\Candidate;
use App\Models\CandidateInterview;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\EmployeeBankDetail;
use App\Models\EmployeeCompensationRecord;
use App\Models\EmployeeLeaveRequest;
use App\Models\EmployeeLeaveType;
use App\Models\EmployeeLetter;
use App\Models\EmployeeShiftAssignment;
use App\Models\HiringBudget;
use App\Models\HrLetterTemplate;
use App\Models\PayrollItem;
use App\Models\PayrollRun;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Rich, realistic scale dataset (50-100+ entries per module) for local testing.
 * Safe to run alongside existing accounts; refuses to run in production.
 */
class ScaleDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('ScaleDemoSeeder must never run in production.');
        }

        $this->call(RolePermissionSeeder::class);

        $admin = User::query()->first();
        if (! $admin) {
            $this->call(TestAdminSeeder::class);
            $admin = User::query()->firstOrFail();
        }

        DB::transaction(function () use ($admin): void {
            // 1. Designations (10)
            $designationNames = [
                'Software Engineer', 'Senior Accountant', 'HR Executive', 'Branch Supervisor',
                'Sales Associate', 'Operations Coordinator', 'QA Analyst', 'Payroll Specialist',
                'Office Manager', 'Customer Support',
            ];
            $designations = collect($designationNames)->map(
                fn (string $name) => Designation::query()->firstOrCreate(['name' => $name], ['is_active' => true])
            );

            // 2. Branches (4), Departments, Shifts, Status Options, Leave Types, Holidays, Policies
            $branchSpecs = [
                ['LHR', 'Lahore Gulberg HQ', '042-35761200', '42-B Main Boulevard, Gulberg III, Lahore'],
                ['KHI', 'Karachi Clifton', '021-35874100', 'Plot 14-C, Block 4 Clifton, Karachi'],
                ['ISB', 'Islamabad Blue Area', '051-2804400', 'Jinnah Avenue, Sector F-6, Islamabad'],
                ['MUL', 'Multan Cantt', '061-4501122', 'Abdali Road, Multan Cantt'],
            ];

            $deptNames = ['Operations', 'Finance', 'Sales', 'Engineering', 'HR & Admin'];
            $firstNames = [
                'Ayesha', 'Bilal', 'Sana', 'Usman', 'Hina', 'Faisal', 'Zara', 'Omar', 'Nida', 'Kamran',
                'Mehwish', 'Adeel', 'Hamza', 'Rabia', 'Saad', 'Fatima', 'Taha', 'Mariam', 'Danish', 'Anum',
                'Hassan', 'Maham', 'Farhan', 'Iqra', 'Salman', 'Sadia', 'Zain', 'Kiran', 'Waqas', 'Noor',
            ];
            $lastNames = [
                'Khan', 'Ahmed', 'Malik', 'Tariq', 'Raza', 'Iqbal', 'Hussain', 'Sheikh', 'Javed', 'Ali',
                'Butt', 'Siddiqui', 'Qureshi', 'Chaudhry', 'Mirza', 'Farooq', 'Ansari', 'Gillani', 'Nawaz', 'Bhatti',
            ];
            $banks = ['HBL', 'Meezan Bank', 'UBL', 'MCB', 'Alfalah'];
            $today = CarbonImmutable::today();
            $currentMonthStart = $today->startOfMonth();
            $historyStart = $currentMonthStart->subMonths(2);

            $branches = collect();
            $allEmployees = collect();
            $branchMeta = [];

            foreach ($branchSpecs as $bIdx => [$code, $name, $phone, $address]) {
                $branch = Branch::query()->firstOrCreate(
                    ['code' => $code],
                    ['name' => $name, 'phone' => $phone, 'address' => $address, 'is_active' => true]
                );
                $branches->push($branch);

                BranchPayrollPolicy::query()->firstOrCreate(
                    ['branch_id' => $branch->id],
                    BranchPayrollPolicy::DEFAULTS
                );

                $depts = collect($deptNames)->map(
                    fn (string $dName) => Department::query()->firstOrCreate(
                        ['branch_id' => $branch->id, 'name' => $dName],
                        ['is_active' => true]
                    )
                );

                $dayShift = Shift::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'DAY'],
                    [
                        'name' => 'Day Shift',
                        'starts_at' => '09:00:00',
                        'ends_at' => '17:00:00',
                        'grace_period_minutes' => 15,
                        'scheduled_weekdays' => [1, 2, 3, 4, 5, 6],
                        'is_active' => true,
                    ]
                );
                $mornShift = Shift::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'MORN'],
                    [
                        'name' => 'Morning Shift',
                        'starts_at' => '08:00:00',
                        'ends_at' => '16:00:00',
                        'grace_period_minutes' => 10,
                        'scheduled_weekdays' => [1, 2, 3, 4, 5, 6],
                        'is_active' => true,
                    ]
                );
                $eveShift = Shift::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'EVE'],
                    [
                        'name' => 'Evening Shift',
                        'starts_at' => '14:00:00',
                        'ends_at' => '22:00:00',
                        'grace_period_minutes' => 15,
                        'scheduled_weekdays' => [1, 2, 3, 4, 5, 6],
                        'is_active' => true,
                    ]
                );
                $shifts = [$dayShift, $mornShift, $eveShift];

                $present = AttendanceStatusOption::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'present'],
                    ['label' => 'Present', 'is_active' => true]
                );
                $late = AttendanceStatusOption::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'late'],
                    ['label' => 'Late', 'is_active' => true]
                );
                $leaveOpt = AttendanceStatusOption::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'leave'],
                    ['label' => 'On leave', 'is_active' => true]
                );
                $absent = AttendanceStatusOption::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'absent'],
                    ['label' => 'Absent', 'is_active' => true]
                );

                $casual = EmployeeLeaveType::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'CASUAL'],
                    ['name' => 'Casual leave', 'is_paid' => true, 'is_active' => true]
                );
                $sick = EmployeeLeaveType::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'SICK'],
                    ['name' => 'Sick leave', 'is_paid' => true, 'is_active' => true]
                );
                $annual = EmployeeLeaveType::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => 'ANNUAL'],
                    ['name' => 'Annual leave', 'is_paid' => true, 'is_active' => true]
                );

                BranchHoliday::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'holiday_date' => $today->addDays(12)->toDateString()],
                    ['name' => 'Founders Day', 'category' => 'public', 'is_active' => true]
                );

                $branchMeta[$branch->id] = [
                    'depts' => $depts,
                    'shifts' => $shifts,
                    'statuses' => compact('present', 'late', 'leaveOpt', 'absent'),
                    'leaveTypes' => [$casual, $sick, $annual],
                ];

                // 19 employees per branch => 76 employees total (plus any existing)
                for ($i = 1; $i <= 19; $i++) {
                    $globalIdx = $bIdx * 19 + $i;
                    $empCode = sprintf('%s-%03d', $code, $i + 10);
                    if (Employee::query()->where('employee_code', $empCode)->exists()) {
                        continue;
                    }

                    $fName = $firstNames[($globalIdx * 3) % count($firstNames)];
                    $lName = $lastNames[($globalIdx * 5) % count($lastNames)];
                    $fullName = $fName.' '.$lName;
                    $isInactive = $i === 18;
                    $isArchived = $i === 19;
                    $joining = $today->subMonths(6 + ($globalIdx % 30))->startOfMonth()->addDays($globalIdx % 15);

                    $employee = Employee::query()->create([
                        'employee_code' => $empCode,
                        'full_name' => $fullName,
                        'email' => Str::slug($fullName, '.').'.'.strtolower($empCode).'@hazri.test',
                        'phone' => '03'.str_pad((string) (10 + ($globalIdx % 39)), 2, '0', STR_PAD_LEFT).str_pad((string) (1000000 + $globalIdx * 7919), 7, '0', STR_PAD_LEFT),
                        'address' => 'House '.($globalIdx + 10).', Street '.(($globalIdx % 12) + 1).', '.$name,
                        'emergency_contact_name' => $lastNames[($globalIdx + 2) % count($lastNames)].' Family',
                        'emergency_contact_phone' => '0300'.str_pad((string) (5000000 + $globalIdx * 123), 7, '0', STR_PAD_LEFT),
                        'joining_date' => $joining->toDateString(),
                        'employment_type' => $i % 5 === 0 ? 'Contract' : 'Full-time',
                        'status' => $isInactive ? 'inactive' : 'active',
                        'branch_id' => $branch->id,
                        'department_id' => $depts[$i % $depts->count()]->id,
                        'designation_id' => $designations[$i % $designations->count()]->id,
                        'created_by' => $admin->id,
                        'archived_at' => $isArchived ? $today->subDays(20) : null,
                    ]);

                    $basicSalary = 45000 + (($globalIdx % 12) * 12500);
                    EmployeeCompensationRecord::query()->create([
                        'employee_id' => $employee->id,
                        'basic_salary' => number_format($basicSalary, 2, '.', ''),
                        'currency_code' => 'PKR',
                        'allowances' => [
                            ['name' => 'House rent', 'amount' => (string) round($basicSalary * 0.25)],
                            ['name' => 'Transport', 'amount' => '5000'],
                        ],
                        'effective_from' => $joining->toDateString(),
                        'created_by' => $admin->id,
                    ]);

                    EmployeeBankDetail::query()->create([
                        'employee_id' => $employee->id,
                        'bank_name' => $banks[$globalIdx % count($banks)],
                        'account_holder' => $fullName,
                        'account_number' => '01'.str_pad((string) (100000000000 + $globalIdx * 98765), 12, '0', STR_PAD_LEFT),
                        'iban' => 'PK'.str_pad((string) (10 + ($globalIdx % 89)), 2, '0', STR_PAD_LEFT).'HABB000'.str_pad((string) (1000000000000 + $globalIdx * 4321), 13, '0', STR_PAD_LEFT),
                        'effective_from' => $joining->toDateString(),
                        'created_by' => $admin->id,
                    ]);

                    $assignedShift = $shifts[$i % count($shifts)];
                    if (! $isInactive && ! $isArchived) {
                        EmployeeShiftAssignment::query()->create([
                            'employee_id' => $employee->id,
                            'shift_id' => $assignedShift->id,
                            'effective_from' => $joining->toDateString(),
                            'created_by' => $admin->id,
                        ]);

                        // Seed 2.5 months of attendance (up to yesterday, leaving today ready to mark!)
                        for ($day = $historyStart; $day->lt($today); $day = $day->addDay()) {
                            if ($day->isSunday() || $day->lt($joining)) {
                                continue;
                            }
                            $hash = ($day->day * 7 + $globalIdx * 13) % 29;
                            if ($hash === 0) {
                                $opt = $absent;
                                $in = null;
                                $out = null;
                            } elseif ($hash === 1) {
                                $opt = $leaveOpt;
                                $in = null;
                                $out = null;
                            } elseif ($hash <= 4) {
                                $opt = $late;
                                $in = $assignedShift->code === 'MORN' ? '08:28:00' : ($assignedShift->code === 'EVE' ? '14:25:00' : '09:32:00');
                                $out = $assignedShift->code === 'MORN' ? '16:10:00' : ($assignedShift->code === 'EVE' ? '22:05:00' : '17:15:00');
                            } else {
                                $opt = $present;
                                $in = $assignedShift->code === 'MORN' ? '07:55:00' : ($assignedShift->code === 'EVE' ? '13:55:00' : '08:54:00');
                                $out = $assignedShift->code === 'MORN' ? '16:02:00' : ($assignedShift->code === 'EVE' ? '22:00:00' : '17:04:00');
                            }

                            $state = $day->lt($today->subDays(4))
                                ? 'reviewed'
                                : ($day->lt($today->subDays(1)) ? 'submitted' : 'entered');

                            AttendanceRecord::query()->create([
                                'employee_id' => $employee->id,
                                'shift_id' => $assignedShift->id,
                                'status_option_id' => $opt->id,
                                'work_date' => $day->toDateString(),
                                'check_in' => $in,
                                'check_out' => $out,
                                'workflow_state' => $state,
                                'entered_by' => $admin->id,
                                'submitted_at' => in_array($state, ['submitted', 'reviewed'], true) ? $day->setTime(18, 0) : null,
                                'reviewed_by' => $state === 'reviewed' ? $admin->id : null,
                                'reviewed_at' => $state === 'reviewed' ? $day->addDay()->setTime(10, 0) : null,
                            ]);
                        }
                    }

                    $allEmployees->push($employee);
                }
            }

            // Ensure any pre-existing active employees without a shift get assigned to LHR Day shift so Attendance works immediately
            $defaultLhr = $branches->first();
            $defaultShift = $branchMeta[$defaultLhr->id]['shifts'][0];
            Employee::query()->where('status', 'active')->whereNull('archived_at')
                ->whereDoesntHave('shiftAssignments')
                ->get()
                ->each(function (Employee $emp) use ($branchMeta, $defaultShift, $admin): void {
                    $shift = $branchMeta[$emp->branch_id]['shifts'][0] ?? $defaultShift;
                    EmployeeShiftAssignment::query()->create([
                        'employee_id' => $emp->id,
                        'shift_id' => $shift->id,
                        'effective_from' => ($emp->joining_date ?? CarbonImmutable::today()->subMonth())->toDateString(),
                        'created_by' => $admin->id,
                    ]);
                });

            // 3. Leave Requests (55) & Salary Advances (55)
            $activePool = Employee::query()->where('status', 'active')->whereNull('archived_at')->get();
            if ($activePool->isNotEmpty() && EmployeeLeaveRequest::query()->count() < 50) {
                $leaveStatuses = ['pending', 'approved', 'approved', 'rejected'];
                $leaveReasons = ['Family commitment', 'Medical checkup', 'Annual vacation', 'Personal errand', 'Out of city'];
                for ($i = 0; $i < 55; $i++) {
                    $emp = $activePool[$i % $activePool->count()];
                    $types = $branchMeta[$emp->branch_id]['leaveTypes'] ?? $branchMeta[$defaultLhr->id]['leaveTypes'];
                    $st = $leaveStatuses[$i % count($leaveStatuses)];
                    $start = $st === 'pending' ? $today->addDays(2 + ($i % 10)) : $today->subDays(5 + ($i % 40));
                    EmployeeLeaveRequest::query()->create([
                        'employee_id' => $emp->id,
                        'branch_id' => $emp->branch_id,
                        'leave_type_id' => $types[$i % count($types)]->id,
                        'starts_on' => $start->toDateString(),
                        'ends_on' => $start->addDays($i % 3)->toDateString(),
                        'reason' => $leaveReasons[$i % count($leaveReasons)],
                        'status' => $st,
                        'submitted_by' => $admin->id,
                        'decided_by' => $st !== 'pending' ? $admin->id : null,
                        'decided_at' => $st !== 'pending' ? $start->subDay() : null,
                    ]);
                }
            }

            if ($activePool->isNotEmpty() && EmployeeAdvance::query()->count() < 50) {
                $advStatuses = ['pending', 'approved', 'disbursed', 'repaid', 'rejected'];
                $advReasons = ['Medical emergency', 'Home repair', 'Education fee', 'Relocation support', 'Family wedding'];
                for ($i = 0; $i < 55; $i++) {
                    $emp = $activePool[($i * 3) % $activePool->count()];
                    $st = $advStatuses[$i % count($advStatuses)];
                    $reqAmt = 10000 + (($i % 8) * 5000);
                    EmployeeAdvance::query()->create([
                        'employee_id' => $emp->id,
                        'branch_id' => $emp->branch_id,
                        'requested_amount' => number_format($reqAmt, 2, '.', ''),
                        'approved_amount' => in_array($st, ['approved', 'disbursed', 'repaid'], true) ? number_format($reqAmt, 2, '.', '') : null,
                        'currency_code' => 'PKR',
                        'reason' => $advReasons[$i % count($advReasons)],
                        'status' => $st,
                        'submitted_by' => $admin->id,
                        'decided_by' => $st !== 'pending' ? $admin->id : null,
                        'decided_at' => $st !== 'pending' ? $today->subDays(3 + ($i % 25)) : null,
                    ]);
                }
            }

            // 4. Hiring: 60 Candidates + Interviews + 12 Hiring Budgets
            if (Candidate::query()->count() < 50) {
                $stages = ['applied', 'screening', 'interview', 'offer', 'hired', 'rejected'];
                $sources = ['LinkedIn', 'Referral', 'Job portal', 'Walk-in', 'University fair'];
                for ($i = 1; $i <= 60; $i++) {
                    $branch = $branches[$i % $branches->count()];
                    $depts = $branchMeta[$branch->id]['depts'];
                    $fName = $firstNames[($i * 7) % count($firstNames)];
                    $lName = $lastNames[($i * 3) % count($lastNames)];
                    $stage = $stages[$i % count($stages)];
                    $candidate = Candidate::query()->create([
                        'branch_id' => $branch->id,
                        'department_id' => $depts[$i % $depts->count()]->id,
                        'designation_id' => $designations[$i % $designations->count()]->id,
                        'full_name' => $fName.' '.$lName,
                        'email' => Str::slug($fName.'.'.$lName, '.').".cand{$i}@mail.test",
                        'phone' => '0321'.str_pad((string) (1000000 + $i * 3571), 7, '0', STR_PAD_LEFT),
                        'applied_on' => $today->subDays($i % 45)->toDateString(),
                        'source' => $sources[$i % count($sources)],
                        'status' => $stage,
                        'notes' => 'Strong communication skills and relevant domain background.',
                        'created_by' => $admin->id,
                    ]);

                    if (in_array($stage, ['interview', 'offer', 'hired'], true)) {
                        CandidateInterview::query()->create([
                            'candidate_id' => $candidate->id,
                            'stage' => 'Technical & HR Panel',
                            'scheduled_at' => $today->subDays(($i % 10))->setTime(11 + ($i % 5), 0),
                            'rating' => 3 + ($i % 3),
                            'outcome' => $stage === 'interview' ? 'pending' : 'passed',
                            'notes' => 'Panel reviewed problem-solving and team fit.',
                            'interviewer_id' => $admin->id,
                            'created_by' => $admin->id,
                        ]);
                    }
                }
            }

            if (HiringBudget::query()->count() < 10) {
                $bStatuses = ['pending', 'approved', 'approved', 'rejected'];
                for ($i = 1; $i <= 12; $i++) {
                    $branch = $branches[$i % $branches->count()];
                    $depts = $branchMeta[$branch->id]['depts'];
                    $st = $bStatuses[$i % count($bStatuses)];
                    $req = 250000 + ($i * 75000);
                    HiringBudget::query()->create([
                        'branch_id' => $branch->id,
                        'department_id' => $depts[$i % $depts->count()]->id,
                        'designation_id' => $designations[$i % $designations->count()]->id,
                        'period_starts_on' => $currentMonthStart->toDateString(),
                        'period_ends_on' => $currentMonthStart->addMonths(3)->endOfMonth()->toDateString(),
                        'requested_amount' => number_format($req, 2, '.', ''),
                        'approved_amount' => $st === 'approved' ? number_format($req, 2, '.', '') : null,
                        'currency_code' => 'PKR',
                        'status' => $st,
                        'notes' => 'Quarterly headcount expansion budget.',
                        'created_by' => $admin->id,
                        'decided_by' => $st !== 'pending' ? $admin->id : null,
                        'decided_at' => $st !== 'pending' ? $today->subDays($i) : null,
                    ]);
                }
            }

            // 5. HR Letters: 5 Templates + 60 Issued Letters
            $tplSpecs = [
                ['Experience confirmation', 'experience', "TO WHOM IT MAY CONCERN\n\nThis is to certify that {{employee_name}} ({{employee_code}}) has been employed with {{organization_name}} since {{joining_date}} as {{designation}} in {{department}} at our {{branch}} branch ({{service_length}} of service)."],
                ['Salary certificate', 'salary', "TO WHOM IT MAY CONCERN\n\nThis is to confirm that {{employee_name}} ({{employee_code}}) serves as {{designation}} at {{branch}} and draws a monthly basic salary of {{currency_code}} {{salary}}."],
                ['Employment verification', 'employment', "TO WHOM IT MAY CONCERN\n\nThis verifies that {{employee_name}} ({{employee_code}}) is a {{employment_type}} employee of {{organization_name}}, working at {{branch}} since {{joining_date}}."],
                ['Appointment letter', 'appointment', "Dear {{employee_name}},\n\nWe are pleased to confirm your appointment as {{designation}} in {{department}} at {{branch}}, effective {{joining_date}} (code {{employee_code}})."],
                ['Branch transfer confirmation', 'other', "Dear {{employee_name}},\n\nThis confirms your assignment at our {{branch}} branch in the {{department}} department as {{designation}}."],
            ];
            $templates = collect($tplSpecs)->map(function (array $spec) use ($admin) {
                return HrLetterTemplate::query()->firstOrCreate(
                    ['name' => $spec[0], 'version' => 1],
                    [
                        'letter_type' => $spec[1],
                        'body' => $spec[2],
                        'signatory_name' => 'Taha Faisal',
                        'signatory_title' => 'Head of Human Resources',
                        'is_active' => true,
                        'created_by' => $admin->id,
                    ]
                );
            });

            if (EmployeeLetter::query()->count() < 50 && $activePool->isNotEmpty()) {
                $prefixes = ['EXP', 'SAL', 'EMP', 'APT', 'LTR'];
                for ($i = 1; $i <= 60; $i++) {
                    $emp = $activePool[$i % $activePool->count()];
                    $tpl = $templates[$i % $templates->count()];
                    $docNum = sprintf('%s-%s-%04d', $prefixes[$i % count($prefixes)], $today->year, $i + 100);
                    if (EmployeeLetter::query()->where('document_number', $docNum)->exists()) {
                        continue;
                    }
                    $revoked = $i % 12 === 0;
                    $issuedOn = $today->subDays($i % 60);
                    $body = str_replace(
                        ['{{employee_name}}', '{{employee_code}}', '{{organization_name}}', '{{joining_date}}', '{{designation}}', '{{department}}', '{{branch}}', '{{service_length}}', '{{currency_code}}', '{{salary}}', '{{employment_type}}'],
                        [$emp->full_name, $emp->employee_code, config('app.name'), $emp->joining_date?->format('j F Y') ?? '', $emp->designation?->name ?? 'Staff', $emp->department?->name ?? 'Operations', $emp->branch?->name ?? 'HQ', '2 years', 'PKR', '85,000.00', $emp->employment_type],
                        $tpl->body
                    );
                    EmployeeLetter::query()->create([
                        'employee_id' => $emp->id,
                        'template_id' => $tpl->id,
                        'template_name' => $tpl->name,
                        'template_version' => $tpl->version,
                        'document_number' => $docNum,
                        'title' => $tpl->name,
                        'rendered_body' => $body,
                        'contains_salary' => $tpl->letter_type === 'salary',
                        'issued_on' => $issuedOn->toDateString(),
                        'status' => $revoked ? 'revoked' : 'issued',
                        'issued_by' => $admin->id,
                        'revoked_by' => $revoked ? $admin->id : null,
                        'revoked_at' => $revoked ? $issuedOn->addDay() : null,
                        'revocation_reason' => $revoked ? 'Replaced by corrected letter' : null,
                    ]);
                }
            }

            // 6. Payroll Runs (8)
            if (PayrollRun::query()->count() < 6) {
                $runConfigs = [
                    [$branches[0], $currentMonthStart->subMonths(2), 'paid'],
                    [$branches[1], $currentMonthStart->subMonths(2), 'paid'],
                    [$branches[0], $currentMonthStart->subMonth(), 'finalized'],
                    [$branches[1], $currentMonthStart->subMonth(), 'approved'],
                    [$branches[2], $currentMonthStart->subMonth(), 'reviewed'],
                    [$branches[3], $currentMonthStart->subMonth(), 'draft'],
                    [$branches[0], $currentMonthStart, 'draft'],
                    [$branches[2], $currentMonthStart, 'reviewed'],
                ];
                foreach ($runConfigs as [$br, $mStart, $st]) {
                    $mEnd = $mStart->endOfMonth();
                    $run = PayrollRun::query()->firstOrCreate(
                        ['branch_id' => $br->id, 'period_starts_on' => $mStart->toDateString(), 'period_ends_on' => $mEnd->toDateString()],
                        [
                            'status' => $st,
                            'created_by' => $admin->id,
                            'reviewed_by' => in_array($st, ['reviewed', 'approved', 'finalized', 'paid'], true) ? $admin->id : null,
                            'reviewed_at' => in_array($st, ['reviewed', 'approved', 'finalized', 'paid'], true) ? $mEnd->addDay() : null,
                            'approved_by' => in_array($st, ['approved', 'finalized', 'paid'], true) ? $admin->id : null,
                            'approved_at' => in_array($st, ['approved', 'finalized', 'paid'], true) ? $mEnd->addDays(2) : null,
                            'finalized_by' => in_array($st, ['finalized', 'paid'], true) ? $admin->id : null,
                            'finalized_at' => in_array($st, ['finalized', 'paid'], true) ? $mEnd->addDays(3) : null,
                            'paid_on' => $st === 'paid' ? $mEnd->addDays(4)->toDateString() : null,
                        ]
                    );
                    if ($run->items()->count() === 0) {
                        $brEmps = Employee::query()->where('branch_id', $br->id)->where('status', 'active')->whereNull('archived_at')->limit(12)->get();
                        foreach ($brEmps as $e) {
                            $net = 65000 + (($e->id % 10) * 9000);
                            PayrollItem::query()->create([
                                'payroll_run_id' => $run->id,
                                'employee_id' => $e->id,
                                'currency_code' => 'PKR',
                                'earnings_total' => number_format($net + 3000, 2, '.', ''),
                                'deductions_total' => '3000.00',
                                'net_total' => number_format($net, 2, '.', ''),
                                'employee_snapshot' => ['full_name' => $e->full_name, 'employee_code' => $e->employee_code, 'branch_name' => $br->name],
                                'salary_snapshot' => ['basic_salary' => (string) $net],
                                'attendance_snapshot' => ['worked_days' => 24, 'off_days' => 2, 'allowed_off_days' => 4, 'extra_off_days' => 0, 'late_count' => 1],
                                'calculation_snapshot' => ['late_count' => 1],
                            ]);
                        }
                    }
                }
            }

            // 7. Audit Logs (120+ entries across 24h, 30d, and >90d so pagination & cleanup work nicely)
            if (AuditLog::query()->count() < 100) {
                $events = [
                    'employee.created', 'employee.updated', 'attendance.created', 'attendance.submitted',
                    'attendance.reviewed', 'leave.approved', 'advance.approved', 'letter.issued',
                    'payroll.calculated', 'shift.assigned', 'candidate.updated', 'branch.updated',
                ];
                for ($i = 1; $i <= 120; $i++) {
                    $ageHours = $i <= 25 ? $i : ($i <= 90 ? $i * 12 : 24 * (95 + ($i % 30)));
                    AuditLog::query()->create([
                        'actor_id' => $admin->id,
                        'event' => $events[$i % count($events)],
                        'subject_type' => Employee::class,
                        'subject_id' => ($i % 50) + 1,
                        'properties' => ['demo_entry' => $i, 'source' => 'scale_seeder'],
                        'ip_address' => '127.0.0.1',
                        'created_at' => now()->subHours($ageHours),
                    ]);
                }
            }
        });
    }
}
