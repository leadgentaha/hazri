<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\SystemStatusController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\ApprovalsController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\BiometricDeviceController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeeFinancialController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\EmployeePhotoController;
use App\Http\Controllers\HiringController;
use App\Http\Controllers\HrLetterController;
use App\Http\Controllers\LeaveCalendarController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PeopleOperationsController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ZktecoAdmsController;
use Illuminate\Support\Facades\Route;

Route::prefix('iclock')->group(function (): void {
    Route::match(['get', 'post'], '/cdata', [ZktecoAdmsController::class, 'cdata'])->name('zkteco.adms.cdata');
    Route::get('/getrequest', [ZktecoAdmsController::class, 'getrequest'])->name('zkteco.adms.getrequest');
    Route::post('/devicecmd', [ZktecoAdmsController::class, 'devicecmd'])->name('zkteco.adms.devicecmd');
});

Route::post('/biometric/devices/{device}/auto-ingest', [BiometricDeviceController::class, 'autoIngest'])
    ->middleware('throttle:heavy')
    ->name('biometric.auto-ingest');

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:password-reset')
        ->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware(['auth', 'active-user'])->group(function (): void {
    Route::get('/account', [AccountController::class, 'show'])->name('account.show');
    Route::get('/approvals', ApprovalsController::class)->name('approvals.index');
    Route::get('/approvals/print', [ApprovalsController::class, 'print'])->name('approvals.print');
    Route::get('/admin/audit', [AuditLogController::class, 'index'])
        ->middleware('can:audit.view')
        ->name('admin.audit.index');
    Route::get('/admin/audit/export', [AuditLogController::class, 'export'])
        ->middleware(['can:audit.view', 'throttle:heavy'])
        ->name('admin.audit.export');
    Route::get('/admin/audit/print', [AuditLogController::class, 'print'])
        ->middleware('can:audit.view')
        ->name('admin.audit.print');
    Route::delete('/admin/audit/clear', [AuditLogController::class, 'clear'])
        ->middleware(['can:audit.view', 'can:settings.manage'])
        ->name('admin.audit.clear');
    Route::get('/admin/system', SystemStatusController::class)
        ->middleware('can:settings.manage')
        ->name('admin.system.index');
    Route::put('/account/password', [AccountController::class, 'updatePassword'])
        ->middleware('throttle:password-change')
        ->name('account.password.update');
    Route::get('/dashboard', DashboardController::class)
        ->middleware('can:dashboard.view')
        ->name('dashboard');
    Route::get('/dashboard/print', [DashboardController::class, 'print'])
        ->middleware('can:dashboard.view')
        ->name('dashboard.print');
    Route::prefix('people-operations')->name('people-operations.')->group(function (): void {
        Route::get('/', [PeopleOperationsController::class, 'index'])->name('index');
        Route::get('/print', [PeopleOperationsController::class, 'print'])->name('print');
        Route::get('/calendar', LeaveCalendarController::class)
            ->middleware('can:leaves.view')
            ->name('calendar');
        Route::post('/leave-types', [PeopleOperationsController::class, 'storeLeaveType'])
            ->middleware('can:leaves.update')
            ->name('leave-types.store');
        Route::post('/leave-requests', [PeopleOperationsController::class, 'storeLeaveRequest'])
            ->middleware('can:leaves.create')
            ->name('leave-requests.store');
        Route::post('/leave-requests/{leave}/decision', [PeopleOperationsController::class, 'decideLeave'])
            ->middleware('can:leaves.approve')
            ->name('leave-requests.decision');
        Route::post('/leave-requests/{leave}/cancel', [PeopleOperationsController::class, 'cancelLeave'])
            ->middleware('can:leaves.update')
            ->name('leave-requests.cancel');
        Route::post('/holidays', [PeopleOperationsController::class, 'storeHoliday'])
            ->middleware('can:leaves.update')
            ->name('holidays.store');
        Route::patch('/holidays/{holiday}/deactivate', [PeopleOperationsController::class, 'deactivateHoliday'])
            ->middleware('can:leaves.update')
            ->name('holidays.deactivate');
        Route::post('/advances', [PeopleOperationsController::class, 'storeAdvance'])
            ->middleware('can:advances.create')
            ->name('advances.store');
        Route::post('/advances/{advance}/decision', [PeopleOperationsController::class, 'decideAdvance'])
            ->middleware('can:advances.approve')
            ->name('advances.decision');
        Route::post('/advances/{advance}/disburse', [PeopleOperationsController::class, 'disburseAdvance'])
            ->middleware('can:advances.disburse')
            ->name('advances.disburse');
        Route::post('/advances/{advance}/repayments', [PeopleOperationsController::class, 'storeRepayment'])
            ->middleware('can:advances.repay')
            ->name('advances.repayments.store');
    });
    Route::prefix('hiring')->name('hiring.')->group(function (): void {
        Route::get('/', [HiringController::class, 'index'])->name('index');
        Route::get('/print', [HiringController::class, 'print'])->name('print');
        Route::get('/candidates/export', [HiringController::class, 'exportCandidates'])->middleware(['can:hiring.view', 'throttle:heavy'])->name('candidates.export');
        Route::post('/candidates/bulk', [HiringController::class, 'bulkCandidates'])->middleware('can:hiring.manage')->name('candidates.bulk');
        Route::post('/candidates', [HiringController::class, 'storeCandidate'])->middleware('can:hiring.manage')->name('candidates.store');
        Route::get('/candidates/{candidate}', [HiringController::class, 'showCandidate'])->middleware('can:hiring.view')->name('candidates.show');
        Route::patch('/candidates/{candidate}', [HiringController::class, 'updateCandidate'])->middleware('can:hiring.manage')->name('candidates.update');
        Route::patch('/candidates/{candidate}/status', [HiringController::class, 'updateCandidateStatus'])->middleware('can:hiring.manage')->name('candidates.status');
        Route::post('/candidates/{candidate}/interviews', [HiringController::class, 'storeInterview'])->middleware('can:hiring.manage')->name('candidates.interviews.store');
        Route::post('/candidates/{candidate}/documents', [HiringController::class, 'uploadCandidateDocument'])->middleware('can:hiring.documents.manage')->name('candidates.documents.store');
        Route::get('/candidates/{candidate}/documents/{document}', [HiringController::class, 'downloadCandidateDocument'])->middleware('can:hiring.documents.view')->name('candidates.documents.download');
        Route::post('/candidates/{candidate}/convert', [HiringController::class, 'convertCandidate'])->middleware(['can:hiring.manage', 'can:employees.create'])->name('candidates.convert');
        Route::post('/budgets', [HiringController::class, 'storeBudget'])->middleware('can:hiring-budget.manage')->name('budgets.store');
        Route::post('/budgets/{budget}/decision', [HiringController::class, 'decideBudget'])->middleware('can:hiring-budget.approve')->name('budgets.decision');
        Route::post('/budgets/{budget}/expenses', [HiringController::class, 'storeBudgetExpense'])->middleware('can:hiring-budget.manage')->name('budgets.expenses.store');
        Route::post('/budgets/{budget}/expenses/{expense}/decision', [HiringController::class, 'decideBudgetExpense'])->middleware('can:hiring-budget.approve')->name('budgets.expenses.decision');
    });
    Route::prefix('hr-letters')->name('letters.')->group(function (): void {
        Route::get('/', [HrLetterController::class, 'index'])->middleware('can:letters.view')->name('index');
        Route::get('/export', [HrLetterController::class, 'export'])->middleware('throttle:heavy')->middleware('can:letters.view')->name('export');
        Route::get('/print', [HrLetterController::class, 'printRegister'])->middleware('can:letters.download')->name('register.print');
        Route::get('/templates', [HrLetterController::class, 'templates'])->middleware('can:letters.view')->name('templates');
        Route::post('/templates', [HrLetterController::class, 'storeTemplate'])->middleware('can:letters.create')->name('templates.store');
        Route::post('/templates/{template}/status', [HrLetterController::class, 'updateTemplateStatus'])->middleware('can:letters.create')->name('templates.status');
        Route::delete('/templates/{template}', [HrLetterController::class, 'destroyTemplate'])->middleware('can:letters.create')->name('templates.destroy');
        Route::post('/preview', [HrLetterController::class, 'preview'])->middleware('throttle:60,1')->middleware('can:letters.issue')->name('preview');
        Route::post('/', [HrLetterController::class, 'issue'])->middleware('can:letters.issue')->name('issue');
        Route::get('/{letter}/pdf', [HrLetterController::class, 'downloadPdf'])->middleware('throttle:heavy')->middleware('can:letters.download')->name('pdf');
        Route::get('/{letter}/print', [HrLetterController::class, 'print'])->middleware('can:letters.download')->name('print');
        Route::post('/{letter}/revoke', [HrLetterController::class, 'revoke'])->middleware('can:letters.revoke')->name('revoke');
    });
    Route::prefix('payroll')->name('payroll.')->group(function (): void {
        Route::get('/', [PayrollController::class, 'index'])->middleware('can:payroll.view')->name('index');
        Route::get('/rules', [PayrollController::class, 'rules'])->middleware('can:payroll.view')->name('rules');
        Route::get('/runs/{run}', [PayrollController::class, 'show'])->middleware('can:payroll.view')->name('runs.show');
        Route::post('/runs', [PayrollController::class, 'storeRun'])->middleware('can:payroll.create')->name('runs.store');
        Route::post('/runs/{run}/items', [PayrollController::class, 'storeItem'])->middleware('can:payroll.create')->name('items.store');
        Route::post('/runs/{run}/items/all', [PayrollController::class, 'storeAllItems'])->middleware('throttle:heavy')->middleware('can:payroll.create')->name('items.store-all');
        Route::post('/runs/{run}/items/selected', [PayrollController::class, 'storeSelectedItems'])->middleware('throttle:heavy')->middleware('can:payroll.create')->name('items.store-selected');
        Route::post('/runs/{run}/items/{item}/components', [PayrollController::class, 'storeComponent'])->middleware('can:payroll.create')->name('components.store');
        Route::delete('/runs/{run}/items/{item}/components/{component}', [PayrollController::class, 'deleteComponent'])->middleware('can:payroll.create')->name('components.destroy');
        Route::post('/runs/{run}/items/{item}/adjustments', [PayrollController::class, 'storeAdjustment'])->middleware('can:payroll.create')->name('adjustments.store');
        Route::post('/runs/{run}/calculate', [PayrollController::class, 'calculateRun'])->middleware('throttle:heavy')->middleware('can:payroll.create')->name('runs.calculate');
        Route::post('/runs/{run}/items/{item}/advance-deductions', [PayrollController::class, 'storeAdvanceDeduction'])->middleware('can:payroll.create')->name('items.advance-deductions.store');
        Route::post('/runs/{run}/items/{item}/calculate', [PayrollController::class, 'calculateItem'])->middleware('throttle:heavy')->middleware('can:payroll.create')->name('items.calculate');
        Route::put('/policies/{branch}', [PayrollController::class, 'updatePolicy'])->middleware('can:payroll.policy.manage')->name('policies.update');
        Route::post('/runs/{run}/transition/{action}', [PayrollController::class, 'transition'])->name('runs.transition');
        Route::get('/runs/{run}/print', [PayrollController::class, 'printRun'])->middleware('throttle:heavy')->middleware('can:payroll.print')->name('runs.print');
        Route::get('/runs/{run}/slips/print', [PayrollController::class, 'printSlips'])->middleware('throttle:heavy')->middleware('can:payroll.print')->name('runs.slips.print');
        Route::get('/runs/{run}/items/{item}/slip', [PayrollController::class, 'slip'])->middleware('throttle:heavy')->middleware('can:payroll.print')->name('slip');
    });
    Route::prefix('organization')->name('organization.')->middleware('can:organization.manage')->group(function (): void {
        Route::get('/', [OrganizationController::class, 'index'])->name('index');
        Route::get('/print', [OrganizationController::class, 'print'])->name('print');
        Route::post('/branches', [OrganizationController::class, 'storeBranch'])->name('branches.store');
        Route::patch('/branches/{branch}', [OrganizationController::class, 'updateBranch'])->name('branches.update');
        Route::patch('/branches/{branch}/status', [OrganizationController::class, 'updateBranchStatus'])->name('branches.status');
        Route::post('/departments', [OrganizationController::class, 'storeDepartment'])->name('departments.store');
        Route::patch('/departments/{department}', [OrganizationController::class, 'updateDepartment'])->name('departments.update');
        Route::patch('/departments/{department}/status', [OrganizationController::class, 'updateDepartmentStatus'])->name('departments.status');
        Route::post('/designations', [OrganizationController::class, 'storeDesignation'])->name('designations.store');
        Route::patch('/designations/{designation}', [OrganizationController::class, 'updateDesignation'])->name('designations.update');
        Route::patch('/designations/{designation}/status', [OrganizationController::class, 'updateDesignationStatus'])->name('designations.status');
    });
    Route::prefix('shifts')->name('shifts.')->group(function (): void {
        Route::get('/', [ShiftController::class, 'index'])->middleware('can:shifts.view')->name('index');
        Route::get('/print', [ShiftController::class, 'print'])->middleware('can:shifts.view')->name('print');
        Route::get('/assignments', [ShiftController::class, 'assignments'])->middleware('can:shifts.view')->name('assignments');
        Route::get('/assignments/export', [ShiftController::class, 'exportAssignments'])->middleware('can:shifts.view')->name('assignments.export');
        Route::get('/roster', [ShiftController::class, 'roster'])->middleware('can:shifts.view')->name('roster');
        Route::get('/policy', [ShiftController::class, 'policy'])->middleware('can:shifts.view')->name('policy');
        Route::post('/', [ShiftController::class, 'store'])->middleware('can:shifts.manage')->name('store');
        Route::put('/{shift}', [ShiftController::class, 'update'])->middleware('can:shifts.manage')->name('update');
        Route::post('/{shift}/duplicate', [ShiftController::class, 'duplicate'])->middleware('can:shifts.manage')->name('duplicate');
        Route::patch('/{shift}/status', [ShiftController::class, 'updateShiftStatus'])
            ->middleware('can:shifts.manage')
            ->name('status');
        Route::post('/assignments', [ShiftController::class, 'assign'])
            ->middleware('can:shifts.manage')
            ->name('assignments.store');
        Route::post('/assignments/bulk', [ShiftController::class, 'bulkAssign'])
            ->middleware('can:shifts.manage')
            ->name('assignments.bulk');
        Route::patch('/assignments/{assignment}/end', [ShiftController::class, 'endAssignment'])
            ->middleware('can:shifts.manage')
            ->name('assignments.end');
        Route::patch('/assignments/{assignment}/reassign', [ShiftController::class, 'reassign'])
            ->middleware('can:shifts.manage')
            ->name('assignments.reassign');
    });
    Route::prefix('attendance/status-options')->name('attendance.status-options.')->group(function (): void {
        Route::post('/', [ShiftController::class, 'storeStatus'])
            ->middleware('can:attendance.policy.manage')
            ->name('store');
        Route::patch('/{status}', [ShiftController::class, 'updateStatus'])
            ->middleware('can:attendance.policy.manage')
            ->name('update');
    });
    Route::prefix('attendance/devices')->name('attendance.devices.')->group(function (): void {
        Route::get('/', [BiometricDeviceController::class, 'index'])->middleware('can:attendance.view')->name('index');
        Route::get('/print', [BiometricDeviceController::class, 'printLogs'])->middleware('can:attendance.print')->name('print');
        Route::get('/bridge-script', [BiometricDeviceController::class, 'bridgeScript'])->middleware('can:attendance.view')->name('bridge-script');
        Route::get('/windows-installer', [BiometricDeviceController::class, 'windowsInstaller'])->middleware('can:attendance.view')->name('windows-installer');
        Route::post('/', [BiometricDeviceController::class, 'store'])->middleware('can:attendance.policy.manage')->name('store');
        Route::patch('/{device}', [BiometricDeviceController::class, 'update'])->middleware('can:attendance.policy.manage')->name('update');
        Route::delete('/{device}', [BiometricDeviceController::class, 'destroy'])->middleware('can:attendance.policy.manage')->name('destroy');
        Route::post('/{device}/test', [BiometricDeviceController::class, 'test'])->middleware('can:attendance.create')->name('test');
        Route::post('/{device}/pull', [BiometricDeviceController::class, 'pull'])->middleware('can:attendance.create')->middleware('throttle:heavy')->name('pull');
        Route::post('/{device}/ingest', [BiometricDeviceController::class, 'ingest'])->middleware('can:attendance.create')->middleware('throttle:heavy')->name('ingest');
    });
    Route::prefix('attendance')->name('attendance.')->group(function (): void {
        Route::get('/', [AttendanceController::class, 'index'])->middleware('can:attendance.view')->name('index');
        Route::get('/print', [AttendanceController::class, 'printDaily'])->middleware(['can:attendance.view', 'can:attendance.print'])->name('print');
        Route::get('/reports/monthly', [AttendanceController::class, 'monthly'])
            ->middleware('can:attendance.view')
            ->name('reports.monthly');
        Route::get('/reports/employee/{employee}', [AttendanceController::class, 'employeeCard'])
            ->middleware('can:attendance.view')
            ->name('employee-card');
        Route::get('/reports/monthly/export', [AttendanceController::class, 'exportMonthly'])->middleware('throttle:heavy')
            ->middleware(['can:attendance.view', 'can:attendance.export'])
            ->name('reports.monthly.export');
        Route::get('/reports/monthly/print', [AttendanceController::class, 'printMonthly'])->middleware('throttle:heavy')
            ->middleware(['can:attendance.view', 'can:attendance.print'])
            ->name('reports.monthly.print');
        Route::post('/', [AttendanceController::class, 'store'])
            ->middleware('can:attendance.create')
            ->name('store');
        Route::post('/mark-present', [AttendanceController::class, 'storePresent'])->middleware('throttle:heavy')
            ->middleware('can:attendance.create')
            ->name('present.store');
        Route::post('/bulk-adjust', [AttendanceController::class, 'bulkAdjust'])->middleware('throttle:heavy')
            ->middleware('can:attendance.update')
            ->name('bulk-adjust');
        Route::post('/bulk/{action}', [AttendanceController::class, 'bulkTransition'])->middleware('throttle:heavy')
            ->whereIn('action', ['submit', 'review'])
            ->name('bulk');
        Route::get('/{record}', [AttendanceController::class, 'show'])
            ->middleware('can:attendance.view')
            ->name('show');
        Route::put('/{record}', [AttendanceController::class, 'update'])
            ->middleware('can:attendance.update')
            ->name('update');
        Route::post('/{record}/submit', [AttendanceController::class, 'submit'])
            ->middleware('can:attendance.submit')
            ->name('submit');
        Route::post('/{record}/review', [AttendanceController::class, 'review'])
            ->middleware('can:attendance.review')
            ->name('review');
        Route::post('/{record}/reopen', [AttendanceController::class, 'reopen'])
            ->middleware('can:attendance.review')
            ->name('reopen');
    });
    Route::prefix('employees')->name('employees.')->group(function (): void {
        Route::get('/', [EmployeeController::class, 'index'])->middleware('can:employees.view')->name('index');
        Route::get('/export', [EmployeeController::class, 'export'])->middleware('throttle:heavy')
            ->middleware(['can:employees.view', 'can:employees.export'])
            ->name('export');
        Route::get('/print', [EmployeeController::class, 'printDirectory'])
            ->middleware(['can:employees.view', 'can:employees.print'])
            ->name('directory.print');
        Route::post('/bulk-action', [EmployeeController::class, 'bulkAction'])
            ->name('bulk-action');
        Route::get('/import', [EmployeeImportController::class, 'create'])
            ->middleware('can:employees.import')
            ->name('imports.create');
        Route::get('/import/template', [EmployeeImportController::class, 'template'])
            ->middleware('can:employees.import')
            ->name('imports.template');
        Route::post('/import/preview', [EmployeeImportController::class, 'preview'])->middleware('throttle:heavy')
            ->middleware('can:employees.import')
            ->name('imports.preview');
        Route::get('/import/{batch}', [EmployeeImportController::class, 'show'])
            ->middleware('can:employees.import')
            ->name('imports.show');
        Route::get('/import/{batch}/errors', [EmployeeImportController::class, 'errors'])
            ->middleware('can:employees.import')
            ->name('imports.errors');
        Route::post('/import/{batch}/commit', [EmployeeImportController::class, 'commit'])->middleware('throttle:heavy')
            ->middleware('can:employees.import')
            ->name('imports.commit');
        Route::get('/create', [EmployeeController::class, 'create'])->middleware('can:employees.create')->name('create');
        Route::post('/', [EmployeeController::class, 'store'])->name('store');
        Route::get('/{employee}', [EmployeeController::class, 'show'])->middleware('can:employees.view')->name('show');
        Route::get('/{employee}/drawer', [EmployeeController::class, 'drawer'])->middleware('can:employees.view')->name('drawer');
        Route::post('/{employee}/offboard', [EmployeeController::class, 'offboard'])
            ->middleware('can:employees.offboard')
            ->name('offboard');
        Route::post('/{employee}/compensation', [EmployeeFinancialController::class, 'storeCompensation'])
            ->middleware('can:employees.salary.manage')
            ->name('compensation.store');
        Route::post('/{employee}/bank-details', [EmployeeFinancialController::class, 'storeBankDetails'])
            ->middleware('can:employees.bank.manage')
            ->name('bank-details.store');
        Route::post('/{employee}/rehire', [EmployeeController::class, 'rehire'])
            ->middleware('can:employees.rehire')
            ->name('rehire');
        Route::get('/{employee}/photo', [EmployeePhotoController::class, 'show'])
            ->middleware('can:employees.photo.view')
            ->name('photo.show');
        Route::post('/{employee}/photo', [EmployeePhotoController::class, 'store'])
            ->middleware('can:employees.photo.manage')
            ->name('photo.store');
        Route::post('/{employee}/documents', [EmployeeDocumentController::class, 'store'])
            ->middleware('can:employees.documents.manage')
            ->name('documents.store');
        Route::get('/{employee}/documents/{document}', [EmployeeDocumentController::class, 'download'])
            ->middleware('can:employees.documents.view')
            ->name('documents.download');
        Route::patch('/{employee}/documents/{document}/archive', [EmployeeDocumentController::class, 'archive'])
            ->middleware('can:employees.documents.archive')
            ->name('documents.archive');
        Route::get('/{employee}/edit', [EmployeeController::class, 'edit'])->middleware('can:employees.update')->name('edit');
        Route::get('/{employee}/print', [EmployeeController::class, 'print'])
            ->middleware(['can:employees.view', 'can:employees.print'])
            ->name('print');
        Route::put('/{employee}', [EmployeeController::class, 'update'])->name('update');
        Route::patch('/{employee}/archive', [EmployeeController::class, 'archive'])->name('archive');
        Route::patch('/{employee}/restore', [EmployeeController::class, 'restore'])->middleware('can:employees.archive')->name('restore');
        Route::delete('/{employee}', [EmployeeController::class, 'destroy'])->middleware('can:employees.archive')->name('destroy');
    });
    Route::prefix('admin/users')->name('admin.users.')->group(function (): void {
        Route::get('/', [UserController::class, 'index'])
            ->middleware('can:users.view')
            ->name('index');
        Route::get('/print', [UserController::class, 'print'])
            ->middleware('can:users.view')
            ->name('print');
        Route::get('/create', [UserController::class, 'create'])
            ->middleware('can:users.manage')
            ->name('create');
        Route::post('/', [UserController::class, 'store'])
            ->middleware('can:users.manage')
            ->name('store');
        Route::patch('/{user}/roles', [UserController::class, 'updateRoles'])
            ->middleware('can:roles.manage')
            ->name('roles.update');
        Route::patch('/{user}/status', [UserController::class, 'updateStatus'])
            ->middleware('can:users.manage')
            ->name('status.update');
    });
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
