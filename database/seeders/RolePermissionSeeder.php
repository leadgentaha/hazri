<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'dashboard.view',
            'employees.view',
            'employees.create',
            'employees.update',
            'employees.archive',
            'employees.offboard',
            'employees.rehire',
            'employees.history.view',
            'employees.account.manage',
            'employees.export',
            'employees.import',
            'employees.print',
            'employees.sensitive.export',
            'employees.sensitive.print',
            'employees.sensitive.view',
            'hiring.sensitive.view', 'hiring.documents.view', 'hiring.documents.manage',
            'employees.salary.view',
            'employees.salary.manage',
            'employees.salary.print',
            'employees.bank.view',
            'employees.bank.manage',
            'employees.bank.print',
            'employees.photo.view',
            'employees.photo.manage',
            'employees.documents.view',
            'employees.documents.manage',
            'employees.documents.archive',
            'organization.manage',
            'attendance.view',
            'attendance.create',
            'attendance.update',
            'attendance.review',
            'attendance.submit',
            'attendance.export',
            'attendance.print',
            'attendance.policy.manage',
            'shifts.view',
            'shifts.manage',
            'leaves.view',
            'leaves.create',
            'leaves.update',
            'leaves.approve',
            'advances.view',
            'advances.create',
            'advances.approve',
            'advances.disburse',
            'advances.repay',
            'payroll.view',
            'payroll.create',
            'payroll.review',
            'payroll.approve',
            'payroll.finalize',
            'payroll.mark-paid',
            'payroll.export',
            'payroll.print',
            'payroll.policy.manage',
            'hiring.view',
            'hiring.manage',
            'hiring.sensitive.view',
            'hiring.documents.view',
            'hiring.documents.manage',
            'hiring-budget.view',
            'hiring-budget.manage',
            'hiring-budget.approve',
            'letters.view',
            'letters.create',
            'letters.issue',
            'letters.download',
            'letters.revoke',
            'settings.view',
            'settings.manage',
            'users.view',
            'users.manage',
            'roles.manage',
            'audit.view',
        ];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $readPermissions = array_values(array_filter(
            $permissions,
            static fn (string $permission): bool => str_ends_with($permission, '.view')
                && ! in_array($permission, [
                    'employees.sensitive.view',
                    'hiring.sensitive.view',
                    'hiring.documents.view',
                    'hiring.documents.manage',
                    'employees.history.view',
                    'employees.photo.view',
                    'employees.documents.view',
                    'employees.salary.view',
                    'employees.bank.view',
                ], true)
        ));

        $roles = [
            'super-admin' => $permissions,
            'hr-admin' => [
                'dashboard.view',
                'employees.view', 'employees.create', 'employees.update', 'employees.archive',
                'employees.export', 'employees.print',
                'employees.import', 'employees.sensitive.export', 'employees.sensitive.print',
                'employees.sensitive.view',
                'hiring.sensitive.view', 'hiring.documents.view', 'hiring.documents.manage',
                'employees.salary.view', 'employees.salary.manage', 'employees.salary.print',
                'employees.bank.view', 'employees.bank.manage', 'employees.bank.print',
                'employees.offboard', 'employees.rehire', 'employees.history.view', 'employees.account.manage',
                'employees.photo.view', 'employees.photo.manage',
                'employees.documents.view', 'employees.documents.manage', 'employees.documents.archive',
                'organization.manage',
                'attendance.view', 'shifts.view',
                'shifts.manage', 'attendance.policy.manage', 'attendance.export', 'attendance.print',
                'leaves.view', 'leaves.create', 'leaves.update', 'leaves.approve',
                'advances.view', 'advances.create', 'advances.approve', 'advances.disburse', 'advances.repay',
                'hiring.view', 'hiring.manage',
                'hiring-budget.view', 'hiring-budget.manage',
                'hiring-budget.approve',
                'letters.view', 'letters.create', 'letters.issue', 'letters.download', 'letters.revoke',
                'settings.view',
            ],
            'branch-manager' => [
                'dashboard.view',
                'employees.view',
                'attendance.view', 'attendance.review', 'attendance.export', 'attendance.print',
                'shifts.view',
                'leaves.view', 'leaves.create', 'leaves.approve',
                'advances.view',
                'hiring.view',
            ],
            'payroll-officer' => [
                'dashboard.view',
                'employees.view',
                'employees.salary.view', 'employees.salary.print',
                'employees.bank.view', 'employees.bank.print',
                'attendance.view',
                'advances.view', 'advances.disburse', 'advances.repay',
                'employees.salary.print',
                'payroll.view', 'payroll.create', 'payroll.review', 'payroll.approve',
                'payroll.finalize', 'payroll.mark-paid', 'payroll.export', 'payroll.print',
            ],
            'attendance-operator' => [
                'dashboard.view', 'employees.view',
                'attendance.view', 'attendance.create', 'attendance.update', 'attendance.submit',
            ],
            'read-only-auditor' => [
                ...$readPermissions,
                'audit.view',
            ],
            'read-only-attendance-updater' => [
                ...$readPermissions,
                'attendance.create', 'attendance.update',
            ],
        ];

        foreach ($roles as $name => $rolePermissions) {
            Role::findOrCreate($name, 'web')->syncPermissions($rolePermissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
