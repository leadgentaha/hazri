<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeBankDetail;
use App\Models\EmployeeCompensationRecord;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class EmployeeFinancialRecordsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_financial_records_are_effective_dated_encrypted_where_sensitive_and_audited(): void
    {
        [$branch, $employee] = $this->createEmployee();
        $hrAdmin = User::factory()->create();
        $hrAdmin->assignRole('hr-admin');

        $this->actingAs($hrAdmin)
            ->post(route('employees.compensation.store', $employee), [
                'basic_salary' => '150000.00',
                'currency_code' => 'pkr',
                'allowances' => [
                    ['name' => 'Housing', 'amount' => '25000.00'],
                    ['name' => '', 'amount' => ''],
                ],
                'effective_from' => '2024-01-15',
            ])
            ->assertRedirect(route('employees.show', $employee));

        $firstCompensation = EmployeeCompensationRecord::query()->firstOrFail();
        $this->assertSame('PKR', $firstCompensation->currency_code);
        $this->assertSame('Housing', $firstCompensation->allowances[0]['name']);
        $storedAllowances = DB::table('employee_compensation_records')->where('id', $firstCompensation->id)->value('allowances');
        $this->assertIsString($storedAllowances);
        $this->assertStringNotContainsString('Housing', $storedAllowances);

        $this->actingAs($hrAdmin)
            ->post(route('employees.compensation.store', $employee), [
                'basic_salary' => '160000',
                'currency_code' => 'PKR',
                'allowances' => [],
                'effective_from' => '2025-01-01',
            ])
            ->assertRedirect(route('employees.show', $employee));
        $this->assertSame('2024-12-31', $firstCompensation->fresh()->effective_until->format('Y-m-d'));
        $this->actingAs($hrAdmin)
            ->from(route('employees.show', $employee))
            ->post(route('employees.compensation.store', $employee), [
                'basic_salary' => '155000',
                'currency_code' => 'PKR',
                'allowances' => [],
                'effective_from' => '2024-06-01',
            ])
            ->assertSessionHasErrors('effective_from');
        $this->assertDatabaseCount('employee_compensation_records', 2);

        $this->actingAs($hrAdmin)
            ->post(route('employees.bank-details.store', $employee), [
                'bank_name' => 'Example Bank',
                'account_holder' => 'North Employee',
                'account_number' => '123456789012',
                'iban' => 'PK00EXAMPLE123456789012',
                'effective_from' => '2024-01-15',
            ])
            ->assertRedirect(route('employees.show', $employee));

        $bankDetail = EmployeeBankDetail::query()->firstOrFail();
        $storedBankDetail = DB::table('employee_bank_details')->where('id', $bankDetail->id)->first();
        $this->assertIsString($storedBankDetail->bank_name);
        $this->assertIsString($storedBankDetail->account_holder);
        $this->assertIsString($storedBankDetail->account_number);
        $this->assertIsString($storedBankDetail->iban);
        $this->assertStringNotContainsString('Example Bank', $storedBankDetail->bank_name);
        $this->assertStringNotContainsString('North Employee', $storedBankDetail->account_holder);
        $this->assertStringNotContainsString('123456789012', $storedBankDetail->account_number);
        $this->assertStringNotContainsString('PK00EXAMPLE123456789012', $storedBankDetail->iban);
        $this->assertSame('123456789012', $bankDetail->account_number);

        $this->actingAs($hrAdmin)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertSee('PKR 160,000.00')
            ->assertSee('Example Bank')
            ->assertSee('123456789012');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.salary_viewed',
            'subject_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.bank_viewed',
            'subject_id' => $employee->id,
        ]);

        $this->actingAs($hrAdmin)
            ->get(route('employees.print', $employee))
            ->assertOk()
            ->assertSee('Compensation history')
            ->assertSee('Bank details')
            ->assertSee('123456789012');
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.salary_printed',
            'subject_id' => $employee->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'employee.bank_printed',
            'subject_id' => $employee->id,
        ]);
    }

    public function test_financial_records_are_hidden_from_users_without_explicit_permissions(): void
    {
        [$branch, $employee] = $this->createEmployee();
        $employee->compensationRecords()->create([
            'basic_salary' => '150000.00',
            'currency_code' => 'PKR',
            'allowances' => [],
            'effective_from' => '2024-01-15',
        ]);
        $employee->bankDetails()->create([
            'bank_name' => 'Secret Bank',
            'account_holder' => 'North Employee',
            'account_number' => 'private-account-number',
            'iban' => null,
            'effective_from' => '2024-01-15',
        ]);
        $role = Role::query()->create(['name' => 'employee-record-reader', 'guard_name' => 'web']);
        $role->givePermissionTo('employees.view');
        $reader = User::factory()->create();
        $reader->assignRole($role);
        $reader->branches()->attach($branch);

        $this->actingAs($reader)
            ->get(route('employees.show', $employee))
            ->assertOk()
            ->assertDontSee('150,000')
            ->assertDontSee('Secret Bank')
            ->assertDontSee('private-account-number');
        $this->actingAs($reader)
            ->post(route('employees.compensation.store', $employee), [
                'basic_salary' => '200000',
                'currency_code' => 'PKR',
                'allowances' => [],
                'effective_from' => '2025-01-01',
            ])
            ->assertForbidden();
    }

    /**
     * @return array{Branch, Employee}
     */
    private function createEmployee(): array
    {
        $branch = Branch::query()->create(['code' => 'NORTH', 'name' => 'North Branch', 'is_active' => true]);
        $department = Department::query()->create([
            'branch_id' => $branch->id,
            'name' => 'Operations',
            'is_active' => true,
        ]);
        $designation = Designation::query()->create(['name' => 'Officer', 'is_active' => true]);
        $employee = Employee::query()->create([
            'employee_code' => 'N-001',
            'full_name' => 'North Employee',
            'joining_date' => '2024-01-15',
            'employment_type' => 'Full-time',
            'status' => 'active',
            'branch_id' => $branch->id,
            'department_id' => $department->id,
            'designation_id' => $designation->id,
        ]);

        return [$branch, $employee];
    }
}
