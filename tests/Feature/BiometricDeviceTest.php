<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceStatusOption;
use App\Models\BiometricAttendanceLog;
use App\Models\BiometricDevice;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeShiftAssignment;
use App\Models\Shift;
use App\Models\User;
use App\Services\Biometric\ZKTecoClient;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BiometricDeviceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_device_configuration_crud_and_bridge_script_download(): void
    {
        $branch = Branch::query()->create(['code' => 'LHR', 'name' => 'Lahore HQ', 'is_active' => true]);
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        $this->actingAs($admin)->get(route('attendance.devices.index'))->assertOk();

        $this->actingAs($admin)->post(route('attendance.devices.store'), [
            'branch_id' => $branch->id,
            'name' => 'Main Gate K40',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'comm_key' => '0',
            'connection_mode' => 'bridge',
            'auto_create_attendance' => '1',
        ])->assertRedirect(route('attendance.devices.index'));

        $device = BiometricDevice::query()->firstOrFail();
        $this->assertSame('192.168.1.201', $device->ip_address);
        $this->assertSame(4370, $device->port);

        $this->actingAs($admin)->patch(route('attendance.devices.update', $device), [
            'branch_id' => $branch->id,
            'name' => 'Main Gate ZKTeco',
            'ip_address' => '192.168.1.202',
            'port' => 4370,
            'protocol' => 'udp',
            'comm_key' => '1234',
            'connection_mode' => 'direct',
            'auto_create_attendance' => '1',
            'is_active' => '1',
        ])->assertRedirect(route('attendance.devices.index'));

        $this->assertSame('Main Gate ZKTeco', $device->fresh()->name);
        $this->assertSame('udp', $device->fresh()->protocol);

        $this->actingAs($admin)
            ->get(route('attendance.devices.bridge-script'))
            ->assertOk()
            ->assertDownload('hazri-zkteco-bridge.mjs');

        $this->actingAs($admin)->delete(route('attendance.devices.destroy', $device))
            ->assertRedirect(route('attendance.devices.index'));
        $this->assertDatabaseMissing('biometric_devices', ['id' => $device->id]);
    }

    public function test_ingest_matches_employees_creates_present_and_late_attendance_and_deduplicates(): void
    {
        $branch = Branch::query()->create(['code' => 'LHR', 'name' => 'Lahore HQ', 'is_active' => true]);
        $otherBranch = Branch::query()->create(['code' => 'KHI', 'name' => 'Karachi', 'is_active' => true]);
        $dept = Department::query()->firstOrCreate(['name' => 'Ops'], ['is_active' => true]);
        $desig = Designation::query()->create(['name' => 'Officer', 'is_active' => true]);

        $emp1 = Employee::query()->create([
            'employee_code' => 'LHR-011',
            'full_name' => 'Ayesha Khan',
            'joining_date' => '2025-01-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
        ]);
        $emp2 = Employee::query()->create([
            'employee_code' => 'LHR-012',
            'full_name' => 'Bilal Ahmed',
            'joining_date' => '2025-01-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $dept->id,
            'designation_id' => $desig->id,
        ]);

        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => 'DAY',
            'name' => 'Day Shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'grace_period_minutes' => 15,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6],
            'is_active' => true,
        ]);
        EmployeeShiftAssignment::query()->create(['employee_id' => $emp1->id, 'shift_id' => $shift->id, 'effective_from' => '2025-01-01']);
        EmployeeShiftAssignment::query()->create(['employee_id' => $emp2->id, 'shift_id' => $shift->id, 'effective_from' => '2025-01-01']);

        $present = AttendanceStatusOption::query()->create(['branch_id' => $branch->id, 'code' => 'present', 'label' => 'Present', 'is_active' => true]);
        $late = AttendanceStatusOption::query()->create(['branch_id' => $branch->id, 'code' => 'late', 'label' => 'Late', 'is_active' => true]);

        $device = BiometricDevice::query()->create([
            'branch_id' => $branch->id,
            'name' => 'Gate 1',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'connection_mode' => 'bridge',
            'auto_create_attendance' => true,
            'is_active' => true,
        ]);

        $operator = User::factory()->create();
        $operator->assignRole('attendance-operator');
        $operator->branches()->attach($branch);

        // Pull punches: emp1 (PIN 11) on time + checkout; emp2 (PIN LHR-012) late; unknown PIN 999
        $payload = [
            'serial_number' => 'ZK-12345',
            'punches' => [
                ['device_user_id' => '11', 'punched_at' => '2026-12-18 08:55:00', 'punch_state' => 0],
                ['device_user_id' => '11', 'punched_at' => '2026-12-18 17:05:00', 'punch_state' => 1],
                ['device_user_id' => 'LHR-012', 'punched_at' => '2026-12-18 09:30:00', 'punch_state' => 0],
                ['device_user_id' => '999', 'punched_at' => '2026-12-18 09:00:00', 'punch_state' => 0],
            ],
        ];

        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $device), $payload)
            ->assertOk()
            ->assertJsonPath('summary.received', 4)
            ->assertJsonPath('summary.matched_employees', 2)
            ->assertJsonPath('summary.attendance_created', 2);

        $this->assertSame('ZK-12345', $device->fresh()->serial_number);
        $this->assertSame(4, BiometricAttendanceLog::query()->count());

        $rec1 = AttendanceRecord::query()->where('employee_id', $emp1->id)->firstOrFail();
        $this->assertSame($present->id, $rec1->status_option_id);
        $this->assertSame('08:55:00', $rec1->check_in);
        $this->assertSame('17:05:00', $rec1->check_out);
        $this->assertSame('reviewed', $rec1->workflow_state);
        $this->assertStringContainsString('On time', (string) $rec1->note);
        $this->assertStringContainsString('Checked out on time', (string) $rec1->note);

        $rec2 = AttendanceRecord::query()->where('employee_id', $emp2->id)->firstOrFail();
        $this->assertSame($late->id, $rec2->status_option_id);
        $this->assertSame('09:30:00', $rec2->check_in);
        $this->assertNull($rec2->check_out);
        $this->assertSame('reviewed', $rec2->workflow_state);
        $this->assertStringContainsString('Late (30m late)', (string) $rec2->note);

        // Subsequent early checkout punch in a later sync updates check_out and auto-note
        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $device), [
                'punches' => [
                    ['device_user_id' => 'LHR-012', 'punched_at' => '2026-12-18 16:30:00', 'punch_state' => 1],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('summary.attendance_updated', 1);
        $this->assertSame('16:30:00', $rec2->fresh()->check_out);
        $this->assertStringContainsString('Checked out early (30m early)', (string) $rec2->fresh()->note);

        // Re-sending the exact same punches is idempotent
        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $device), $payload)
            ->assertOk()
            ->assertJsonPath('summary.attendance_created', 0);
        $this->assertSame(5, BiometricAttendanceLog::query()->count());

        // Cross-branch device ingest is blocked
        $otherDevice = BiometricDevice::query()->create([
            'branch_id' => $otherBranch->id,
            'name' => 'KHI Gate',
            'ip_address' => '192.168.2.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'connection_mode' => 'bridge',
        ]);
        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $otherDevice), $payload)
            ->assertNotFound();
    }

    public function test_zkteco_client_decodes_40_byte_binary_attendance_payload(): void
    {
        // Encode 2026-12-18 09:15:30 in ZKTeco packed 32-bit format
        $t = ((((26 * 12) + 11) * 31 + 17) * 24 + 9) * 60 * 60 + (15 * 60) + 30;
        $record = pack('v', 1).str_pad("104\x00", 24, "\x00").chr(1).pack('V', $t).chr(0).str_repeat("\x00", 8);
        $payload = pack('V', 40).$record;

        $client = new ZKTecoClient('127.0.0.1');
        $parsed = $client->parseAttendancePayload($payload);

        $this->assertCount(1, $parsed);
        $this->assertSame('104', $parsed[0]['device_user_id']);
        $this->assertSame('2026-12-18 09:15:30', $parsed[0]['punched_at']);
        $this->assertSame(0, $parsed[0]['punch_state']);
        $this->assertSame(1, $parsed[0]['verify_mode']);
    }

    public function test_ingest_matches_present_status_by_label_when_code_is_custom_and_promotes_submitted_records(): void
    {
        $branch = Branch::query()->create(['code' => 'HO', 'name' => 'Headoffice', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Staff', 'is_active' => true]);
        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'name' => 'Headoffice Shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'grace_period_minutes' => 15,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'is_active' => true,
        ]);

        $emp = Employee::query()->create([
            'employee_code' => '1001',
            'full_name' => 'M Abdullah',
            'joining_date' => '2026-01-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'designation_id' => $designation->id,
        ]);
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'effective_from' => '2026-01-01',
        ]);

        // Custom code 'HO' with label 'Present' (no 'late' option configured)
        $present = AttendanceStatusOption::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'label' => 'Present',
            'is_active' => true,
        ]);

        $operator = User::factory()->create();
        $operator->assignRole('attendance-operator');
        $operator->branches()->attach($branch);

        // Pre-existing submitted record without check_in/out
        $existing = AttendanceRecord::query()->create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'status_option_id' => $present->id,
            'work_date' => '2026-12-21',
            'workflow_state' => 'submitted',
            'entered_by' => $operator->id,
        ]);

        $device = BiometricDevice::query()->create([
            'branch_id' => $branch->id,
            'name' => 'ZKTeco k50',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'connection_mode' => 'bridge',
            'auto_create_attendance' => true,
            'is_active' => true,
        ]);

        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $device), [
                'punches' => [
                    ['device_user_id' => '1001', 'punched_at' => '2026-12-21 09:05:00'],
                    ['device_user_id' => '1001', 'punched_at' => '2026-12-21 17:10:00'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('summary.attendance_updated', 1);

        $fresh = $existing->fresh();
        $this->assertSame('09:05:00', $fresh->check_in);
        $this->assertSame('17:10:00', $fresh->check_out);
        $this->assertSame('reviewed', $fresh->workflow_state);
        $this->assertStringContainsString('On time', (string) $fresh->note);
    }

    public function test_adms_cloud_push_receives_punches_without_pc_bridge(): void
    {
        $branch = Branch::query()->create(['code' => 'HO', 'name' => 'Headoffice', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Staff', 'is_active' => true]);
        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'name' => 'Headoffice Shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'grace_period_minutes' => 15,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'is_active' => true,
        ]);
        $emp = Employee::query()->create([
            'employee_code' => '1005',
            'full_name' => 'Khawar Ali',
            'joining_date' => '2026-01-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'designation_id' => $designation->id,
        ]);
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'effective_from' => '2026-01-01',
        ]);
        AttendanceStatusOption::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'label' => 'Present',
            'is_active' => true,
        ]);

        $creator = User::factory()->create();
        BiometricDevice::query()->create([
            'branch_id' => $branch->id,
            'name' => 'ZKTeco k50',
            'serial_number' => 'K50-SN-999',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'connection_mode' => 'direct',
            'auto_create_attendance' => true,
            'is_active' => true,
            'created_by' => $creator->id,
        ]);

        $this->get('/iclock/cdata?SN=K50-SN-999&options=all')
            ->assertOk()
            ->assertSee('GET OPTION FROM: K50-SN-999');

        $payload = "1005\t2026-12-21 09:02:00\t0\t1\n1005\t2026-12-21 17:05:00\t1\t1\n";
        $this->call('POST', '/iclock/cdata?SN=K50-SN-999&table=ATTLOG', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $payload)
            ->assertOk()
            ->assertSee('OK: 2');

        $record = AttendanceRecord::query()->where('employee_id', $emp->id)->firstOrFail();
        $this->assertSame('09:02:00', $record->check_in);
        $this->assertSame('17:05:00', $record->check_out);
        $this->assertSame('reviewed', $record->workflow_state);
    }

    public function test_ingest_ignores_punches_before_december_first_or_before_joining_date(): void
    {
        $branch = Branch::query()->create(['code' => 'HO', 'name' => 'Headoffice', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Staff', 'is_active' => true]);
        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'name' => 'Headoffice Shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'grace_period_minutes' => 15,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'is_active' => true,
        ]);
        $emp = Employee::query()->create([
            'employee_code' => '1020',
            'full_name' => 'Taha',
            'joining_date' => '2026-12-05',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'designation_id' => $designation->id,
        ]);
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'effective_from' => '2026-12-01',
        ]);
        AttendanceStatusOption::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'label' => 'Present',
            'is_active' => true,
        ]);

        $operator = User::factory()->create();
        $operator->assignRole('attendance-operator');
        $operator->branches()->attach($branch);

        $device = BiometricDevice::query()->create([
            'branch_id' => $branch->id,
            'name' => 'ZKTeco k50',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'connection_mode' => 'bridge',
            'auto_create_attendance' => true,
            'is_active' => true,
        ]);

        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $device), [
                'punches' => [
                    ['device_user_id' => '1020', 'punched_at' => '2026-09-15 09:00:00'],
                    ['device_user_id' => '1020', 'punched_at' => '2026-12-02 09:00:00'],
                    ['device_user_id' => '1020', 'punched_at' => '2026-12-10 09:05:00'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('summary.stored', 1)
            ->assertJsonPath('summary.attendance_created', 1);

        $this->assertSame(1, BiometricAttendanceLog::query()->count());
        $this->assertSame('2026-12-10', AttendanceRecord::query()->where('employee_id', $emp->id)->firstOrFail()->work_date->format('Y-m-d'));
    }

    public function test_punches_before_half_shift_are_not_counted_as_checkout(): void
    {
        $branch = Branch::query()->create(['code' => 'HO', 'name' => 'Headoffice', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Staff', 'is_active' => true]);
        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'name' => 'Headoffice Shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00', // 8 hours -> half day = 4 hours
            'grace_period_minutes' => 15,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'is_active' => true,
        ]);
        $emp = Employee::query()->create([
            'employee_code' => '1005',
            'full_name' => 'Khawar Ali',
            'joining_date' => '2026-12-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'designation_id' => $designation->id,
        ]);
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'effective_from' => '2026-12-01',
        ]);
        AttendanceStatusOption::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'label' => 'Present',
            'is_active' => true,
        ]);

        $operator = User::factory()->create();
        $operator->assignRole('attendance-operator');
        $operator->branches()->attach($branch);

        $device = BiometricDevice::query()->create([
            'branch_id' => $branch->id,
            'name' => 'ZKTeco k50',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'connection_mode' => 'bridge',
            'auto_create_attendance' => true,
            'is_active' => true,
        ]);

        // Punches at 09:00 and 10:49 (1h49m < 4h half-shift) -> check_out must stay null
        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $device), [
                'punches' => [
                    ['device_user_id' => '1005', 'punched_at' => '2026-12-21 09:00:00'],
                    ['device_user_id' => '1005', 'punched_at' => '2026-12-21 10:49:00'],
                ],
            ])
            ->assertOk();

        $record = AttendanceRecord::query()->where('employee_id', $emp->id)->firstOrFail();
        $this->assertSame('09:00:00', $record->check_in);
        $this->assertNull($record->check_out);

        // Punch after half-shift (13:30 = 4h30m >= 4h) -> check_out is recorded
        $this->actingAs($operator)
            ->postJson(route('attendance.devices.ingest', $device), [
                'punches' => [
                    ['device_user_id' => '1005', 'punched_at' => '2026-12-21 13:30:00'],
                ],
            ])
            ->assertOk();

        $this->assertSame('13:30:00', $record->fresh()->check_out);
    }

    public function test_auto_ingest_endpoint_authenticates_with_device_sync_token(): void
    {
        $branch = Branch::query()->create(['code' => 'HO', 'name' => 'Headoffice', 'is_active' => true]);
        $designation = Designation::query()->create(['name' => 'Staff', 'is_active' => true]);
        $shift = Shift::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'name' => 'Headoffice Shift',
            'starts_at' => '09:00:00',
            'ends_at' => '17:00:00',
            'grace_period_minutes' => 15,
            'scheduled_weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'is_active' => true,
        ]);
        $emp = Employee::query()->create([
            'employee_code' => '1005',
            'full_name' => 'Khawar Ali',
            'joining_date' => '2026-12-01',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'designation_id' => $designation->id,
        ]);
        EmployeeShiftAssignment::query()->create([
            'employee_id' => $emp->id,
            'shift_id' => $shift->id,
            'effective_from' => '2026-12-01',
        ]);
        AttendanceStatusOption::query()->create([
            'branch_id' => $branch->id,
            'code' => 'HO',
            'label' => 'Present',
            'is_active' => true,
        ]);

        $creator = User::factory()->create();
        $device = BiometricDevice::query()->create([
            'branch_id' => $branch->id,
            'name' => 'ZKTeco k50',
            'ip_address' => '192.168.1.201',
            'port' => 4370,
            'protocol' => 'tcp',
            'connection_mode' => 'bridge',
            'auto_create_attendance' => true,
            'is_active' => true,
            'created_by' => $creator->id,
        ]);
        $token = $device->ensureSyncToken();

        $payload = [
            'punches' => [
                ['device_user_id' => '1005', 'punched_at' => '2026-12-21 09:05:00'],
            ],
        ];

        $this->postJson(route('biometric.auto-ingest', $device), $payload)
            ->assertForbidden();

        $this->postJson(route('biometric.auto-ingest', $device), $payload, ['X-Hazri-Device-Token' => $token])
            ->assertOk()
            ->assertJsonPath('summary.attendance_created', 1);
    }

    public function test_ingest_accepts_over_ten_thousand_punches_and_empty_filtered_batch(): void
    {
        $branch = Branch::query()->create(['code' => 'GT', 'name' => 'Garden Town', 'is_active' => true]);
        $user = User::factory()->create();
        $user->assignRole('super-admin');
        $user->branches()->attach($branch);

        $device = BiometricDevice::query()->create([
            'branch_id' => $branch->id,
            'name' => 'ZKTeco K50',
            'ip_address' => '192.168.60.161',
            'port' => 4370,
            'protocol' => 'tcp',
            'is_active' => true,
            'auto_create_attendance' => false,
        ]);

        // Empty batch after client-side pre-2026-12-01 filtering should succeed
        $this->actingAs($user)
            ->postJson(route('attendance.devices.ingest', $device), [
                'serial_number' => 'K50-SERIAL-1',
                'punches' => [],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Payload > 10,000 items (e.g. 10,005 items from an older cached bridge) should also pass validation
        $punches = [];
        for ($i = 0; $i < 10005; $i++) {
            $punches[] = [
                'device_user_id' => '9999',
                'punched_at' => '2026-11-01 09:00:00',
            ];
        }

        $this->actingAs($user)
            ->postJson(route('attendance.devices.ingest', $device), [
                'serial_number' => 'K50-SERIAL-1',
                'punches' => $punches,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);
    }
}
