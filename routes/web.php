<?php

declare(strict_types=1);

use App\Http\Controllers\Landlord\AuthController as LandlordAuthController;
use App\Http\Controllers\Landlord\BillingController;
use App\Http\Controllers\Landlord\DashboardController as LandlordDashboardController;
use App\Http\Controllers\Landlord\PlanController as LandlordPlanController;
use App\Http\Controllers\Landlord\SubscriptionController;
use App\Http\Controllers\Landlord\TenantController as LandlordTenantController;
use App\Http\Controllers\Tenant\AdministrationAccountController;
use App\Http\Controllers\Tenant\AssetController;
use App\Http\Controllers\Tenant\AttendanceBreakController;
use App\Http\Controllers\Tenant\AttendanceController;
use App\Http\Controllers\Tenant\AttendanceCorrectionController;
use App\Http\Controllers\Tenant\AttendanceOvertimeController;
use App\Http\Controllers\Tenant\AttendanceVerificationController;
use App\Http\Controllers\Tenant\AuditLogController;
use App\Http\Controllers\Tenant\AuthController;
use App\Http\Controllers\Tenant\BranchController;
use App\Http\Controllers\Tenant\CompanySettingsController;
use App\Http\Controllers\Tenant\DepartmentController;
use App\Http\Controllers\Tenant\DesignationController;
use App\Http\Controllers\Tenant\EmployeeController;
use App\Http\Controllers\Tenant\EmployeeDocumentController;
use App\Http\Controllers\Tenant\EmployeeEssController;
use App\Http\Controllers\Tenant\ImportController;
use App\Http\Controllers\Tenant\LeaveController;
use App\Http\Controllers\Tenant\PayrollController;
use App\Http\Controllers\Tenant\ProfileController;
use App\Http\Controllers\Tenant\ReportController;
use App\Http\Controllers\Tenant\RolePermissionController;
use App\Http\Controllers\Tenant\SalaryStructureController;
use App\Http\Controllers\Tenant\SubscriptionStatusController;
use App\Http\Controllers\Tenant\V1HomeController;
use App\Http\Controllers\Tenant\WorkScheduleController;
use App\Http\Middleware\EnsureTenantSession;
use App\Http\Middleware\VerifyPlanAgreement;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Landing / Home Route
|--------------------------------------------------------------------------
*/
Route::get('/demo', function () {
    abort_unless(app()->environment('local') && config('portfolio.enabled'), 404);

    return view('portfolio-demo');
});

Route::get('/', fn () => redirect()->route('landlord.login'))->name('home');

/*
|--------------------------------------------------------------------------
| Super Admin / Landlord Platform Routes
|--------------------------------------------------------------------------
*/
Route::prefix('landlord')->name('landlord.')->group(function () {
    // Guest Auth Routes
    Route::middleware('guest:landlord')->group(function () {
        Route::get('/login', [LandlordAuthController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [LandlordAuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('login.post');
    });

    // Authenticated Super Admin Protected Routes
    Route::middleware(['auth:landlord', 'landlord.super_admin'])->group(function () {
        Route::post('/logout', [LandlordAuthController::class, 'logout'])->name('logout');
        Route::get('/dashboard', [LandlordDashboardController::class, 'index'])->name('dashboard');

        Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
        Route::get('/billing/settings', [BillingController::class, 'settings'])->name('billing.settings');
        Route::put('/billing/settings/{country}', [BillingController::class, 'saveSettings'])->name('billing.settings.update');
        Route::get('/billing/settings/{country}/qr', [BillingController::class, 'qr'])->name('billing.settings.qr');
        Route::get('/billing/invoices/{invoice}', [BillingController::class, 'invoice'])->name('billing.invoice');
        Route::post('/billing/payments/{submission}/review', [BillingController::class, 'review'])->name('billing.review');
        Route::get('/billing/payments/{submission}/receipt', [BillingController::class, 'receipt'])->name('billing.receipt');
        Route::post('/tenants/{tenant}/access-extension', [BillingController::class, 'extend'])->name('billing.extend');

        // Tenant Management
        Route::get('/tenants', [LandlordTenantController::class, 'index'])->name('tenants.index');
        Route::get('/tenants/create', [LandlordTenantController::class, 'create'])->name('tenants.create');
        Route::post('/tenants', [LandlordTenantController::class, 'store'])->name('tenants.store');
        Route::get('/tenants/{tenant}/edit', [LandlordTenantController::class, 'edit'])->name('tenants.edit');
        Route::put('/tenants/{tenant}', [LandlordTenantController::class, 'update'])->name('tenants.update');
        Route::put('/tenants/{tenant}/admin-password', [LandlordTenantController::class, 'resetAdminPassword'])->name('tenants.admin-password.update');
        Route::get('/tenants/{tenant}', [LandlordTenantController::class, 'show'])->name('tenants.show');
        Route::post('/tenants/{tenant}/approve', [LandlordTenantController::class, 'approve'])->name('tenants.approve');
        Route::post('/tenants/{tenant}/status', [LandlordTenantController::class, 'toggleStatus'])->name('tenants.status');
        Route::put('/tenants/{tenant}/subscription', [LandlordTenantController::class, 'updateSubscription'])->name('tenants.subscription.update');

        // Pricing Plans Management
        Route::get('/plans', [LandlordPlanController::class, 'index'])->name('plans.index');
        Route::get('/plans/{plan}/features', [LandlordPlanController::class, 'features'])->name('plans.features');
        Route::put('/plans/{plan}/features', [LandlordPlanController::class, 'updateFeatures'])->name('plans.features.update');
        Route::put('/plans/{plan}/availability', [LandlordPlanController::class, 'updateAvailability'])->name('plans.availability.update');
        Route::put('/plans/{plan}/countries/{country}/price', [LandlordPlanController::class, 'updateCountryPrice'])->name('plans.country-price.update');
    });
});

/*
|--------------------------------------------------------------------------
| Tenant Operational Portal Routes
|--------------------------------------------------------------------------
*/
Route::domain('{tenant_slug}.'.config('tenancy.base_domain'))->middleware(['identify-tenant', 'verify-subscription'])->group(function () {
    // 1. Guest Authentication Routes
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('tenant.login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('tenant.login.post');

    // 2. Protected Routes (Must be logged in to workspace)
    Route::middleware(['auth:web', EnsureTenantSession::class, VerifyPlanAgreement::class])->group(function () {
        Route::middleware('tenant.auth:manage_billing')->prefix('billing')->name('tenant.billing.')->group(function (): void {
            Route::get('/', [App\Http\Controllers\Tenant\BillingController::class, 'index'])->name('index');
            Route::post('/requests', [App\Http\Controllers\Tenant\BillingController::class, 'prepare'])->middleware('throttle:20,1')->name('prepare');
            Route::get('/invoices/{invoice}', [App\Http\Controllers\Tenant\BillingController::class, 'invoice'])->name('invoice');
            Route::post('/invoices/{invoice}/payments', [App\Http\Controllers\Tenant\BillingController::class, 'submit'])->middleware('throttle:10,1')->name('submit');
            Route::get('/invoices/{invoice}/qr', [App\Http\Controllers\Tenant\BillingController::class, 'qr'])->name('qr');
            Route::get('/payments/{submission}/receipt', [App\Http\Controllers\Tenant\BillingController::class, 'receipt'])->name('receipt');
            Route::post('/changes', [App\Http\Controllers\Tenant\BillingController::class, 'schedule'])->name('schedule');
            Route::delete('/changes/{change}', [App\Http\Controllers\Tenant\BillingController::class, 'cancel'])->name('cancel');
        });
        Route::middleware('tenant.auth:manage_administration_accounts')->group(function (): void {
            Route::get('settings/administration-accounts', [AdministrationAccountController::class, 'index'])->name('tenant.accounts.index');
            Route::post('settings/administration-accounts', [AdministrationAccountController::class, 'store'])->name('tenant.accounts.store');
            Route::put('settings/administration-accounts/{account}', [AdministrationAccountController::class, 'update'])->name('tenant.accounts.update');
            Route::put('settings/administration-accounts/{account}/detach', [AdministrationAccountController::class, 'detach'])->name('tenant.accounts.detach');
        });
        Route::post('/logout', [AuthController::class, 'logout'])->name('tenant.logout');
        Route::get('settings/company', [CompanySettingsController::class, 'index'])->middleware('tenant.auth:manage_settings')->name('tenant.settings.index');
        Route::put('settings/company', [CompanySettingsController::class, 'update'])->middleware('tenant.auth:manage_settings')->name('tenant.settings.update');
        Route::put('settings/company/display', [CompanySettingsController::class, 'updateDisplay'])->middleware('tenant.auth:manage_settings')->name('tenant.settings.display.update');
        Route::put('settings/leave-policies/{leaveType}', [CompanySettingsController::class, 'leavePolicy'])->middleware('tenant.auth:manage_settings')->name('tenant.settings.leave-policy');
        Route::post('settings/leave-balances', [CompanySettingsController::class, 'openingBalance'])->middleware('tenant.auth:manage_settings')->name('tenant.settings.leave-balances');
        Route::get('imports/{kind}', [ImportController::class, 'index'])->name('tenant.imports.index');
        Route::get('imports/{kind}/template', [ImportController::class, 'template'])->name('tenant.imports.template');
        Route::post('imports/{kind}/preview', [ImportController::class, 'preview'])->name('tenant.imports.preview');
        Route::post('imports/{kind}/commit', [ImportController::class, 'commit'])->name('tenant.imports.commit');

        // Dashboard Home Screen
        Route::get('/', [V1HomeController::class, 'index'])->name('tenant.dashboard');

        // Employee Self-Service Profile & Password Update
        Route::get('my-profile', [ProfileController::class, 'show'])
            ->name('tenant.profile.show');
        Route::put('my-profile/password', [ProfileController::class, 'updatePassword'])
            ->name('tenant.profile.password.update');

        // Self-service downloads use document ownership checks, independently of company-wide profile access.
        Route::get('employees/{employee}/documents/{document}/download', [EmployeeDocumentController::class, 'download'])
            ->name('tenant.employees.documents.download');

        // Employee self-service salary slips are intentionally separate from company payroll access.
        Route::get('payroll/my-slips', [PayrollController::class, 'mySlips'])
            ->middleware('tenant.auth:view_own_payslips,view_payroll')
            ->name('tenant.payroll.my_slips');
        Route::get('payroll/slips/{slip}/print', [PayrollController::class, 'printSlip'])
            ->middleware('tenant.auth:view_own_payslips,view_payroll')
            ->name('tenant.payroll.print_slip');
        Route::get('payroll/slips/{slip}/breakdown', [PayrollController::class, 'breakdown'])
            ->middleware('tenant.auth:view_own_payslips,view_payroll')
            ->name('tenant.payroll.breakdown');

        // Salary management keeps its existing payroll permissions.
        Route::get('employees/salary-benefits', [SalaryStructureController::class, 'index'])
            ->middleware(['tenant.auth:view_payroll', 'tenant.auth:manage_salary_structures,process_payroll'])
            ->name('tenant.salary_structures.index');

        // Employee Lifecycle & Document Vault (Requires 'view_employees' permission)
        Route::middleware(['tenant.auth:view_employees'])->group(function () {
            Route::get('employees/ess', [EmployeeEssController::class, 'index'])
                ->middleware('tenant.auth:manage_employee_credentials,manage_employees')->name('tenant.employee_ess.index');
            Route::get('employees/ess/{employee}', [EmployeeEssController::class, 'show'])
                ->middleware('tenant.auth:manage_employee_credentials,manage_employees')->name('tenant.employee_ess.show');
            Route::resource('employees', EmployeeController::class, ['as' => 'tenant']);

            Route::put('employees/{employee}/leaving', [EmployeeController::class, 'recordLeaving'])
                ->middleware('tenant.auth:edit_employees,manage_employees')
                ->name('tenant.employees.record_leaving');

            // Credentials & Portal Access Management
            Route::post('employees/{employee}/reset-password', [EmployeeController::class, 'resetPassword'])
                ->middleware('tenant.auth:manage_employee_credentials,manage_employees')
                ->name('tenant.employees.reset_password');
            Route::post('employees/{employee}/toggle-access', [EmployeeController::class, 'toggleAccess'])
                ->middleware('tenant.auth:manage_employee_credentials,manage_employees')
                ->name('tenant.employees.toggle_access');

            // Document Vault routes
            Route::post('employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])
                ->name('tenant.employees.documents.store');
            Route::delete('employees/{employee}/documents/{document}', [EmployeeDocumentController::class, 'destroy'])
                ->name('tenant.employees.documents.destroy');
        });

        // Attendance & Time Tracking
        Route::middleware('tenant.auth:manage_settings')->group(function () {
            Route::get('attendance/settings', [AttendanceVerificationController::class, 'index'])->name('tenant.attendance.settings');
            Route::put('attendance/settings', [AttendanceVerificationController::class, 'save'])->name('tenant.attendance.settings.update');
            Route::put('attendance/settings/branches/{branch}', [AttendanceVerificationController::class, 'branch'])->name('tenant.attendance.settings.branch');
            Route::post('attendance/settings/branches/{branch}/test', [AttendanceVerificationController::class, 'test'])->middleware('throttle:20,1')->name('tenant.attendance.settings.test');
            Route::post('attendance/settings/arrangements', [AttendanceVerificationController::class, 'arrangement'])->name('tenant.attendance.arrangements.store');
            Route::delete('attendance/settings/arrangements/{arrangement}', [AttendanceVerificationController::class, 'removeArrangement'])->name('tenant.attendance.arrangements.destroy');
        });
        Route::post('attendance/punch-challenge', [AttendanceVerificationController::class, 'challenge'])->middleware(['tenant.auth:clock_own_attendance', 'throttle:30,1'])->name('tenant.attendance.challenge');
        Route::get('attendance/corrections', [AttendanceCorrectionController::class, 'index'])->middleware('tenant.auth:view_own_attendance,manage_attendance')->name('tenant.attendance.corrections.index');
        Route::middleware(['tenant.auth:view_own_attendance', 'throttle:10,1'])->group(function () {
            Route::post('attendance/corrections', [AttendanceCorrectionController::class, 'store'])->name('tenant.attendance.corrections.store');
            Route::put('attendance/corrections/{correction}', [AttendanceCorrectionController::class, 'update'])->name('tenant.attendance.corrections.update');
            Route::delete('attendance/corrections/{correction}', [AttendanceCorrectionController::class, 'cancel'])->name('tenant.attendance.corrections.cancel');
        });
        Route::post('attendance/corrections/{correction}/review', [AttendanceCorrectionController::class, 'review'])->middleware('tenant.auth:manage_attendance')->name('tenant.attendance.corrections.review');
        Route::get('attendance/{attendance}/verification', [AttendanceVerificationController::class, 'evidence'])->middleware('tenant.auth:view_own_attendance,manage_attendance')->name('tenant.attendance.verification');
        Route::put('attendance/{attendance}/overtime', [AttendanceOvertimeController::class, 'update'])
            ->middleware('tenant.auth:manage_attendance,process_payroll')->name('tenant.attendance.overtime.update');
        Route::post('attendance/overtime/confirm', [AttendanceOvertimeController::class, 'bulk'])
            ->middleware('tenant.auth:manage_attendance,process_payroll')->name('tenant.attendance.overtime.bulk');
        Route::get('attendance/break-requests', [AttendanceBreakController::class, 'index'])
            ->middleware('tenant.auth:view_own_attendance,manage_attendance')->name('tenant.attendance.breakRequests.index');
        Route::post('attendance/{attendance}/break-requests', [AttendanceBreakController::class, 'store'])
            ->middleware('tenant.auth:view_own_attendance')->name('tenant.attendance.breakRequests.store');
        Route::post('attendance/break-requests/{breakRequest}/review', [AttendanceBreakController::class, 'review'])
            ->middleware('tenant.auth:manage_attendance')->name('tenant.attendance.breakRequests.review');
        Route::post('attendance/clock-in', [AttendanceController::class, 'clockIn'])
            ->middleware(['tenant.auth:clock_own_attendance', 'throttle:30,1'])
            ->name('tenant.attendance.clockIn');
        Route::post('attendance/clock-out', [AttendanceController::class, 'clockOut'])
            ->middleware(['tenant.auth:clock_own_attendance', 'throttle:30,1'])
            ->name('tenant.attendance.clockOut');

        Route::middleware(['tenant.auth:view_own_attendance,view_team_attendance,view_attendance'])->group(function () {
            Route::get('attendance', [AttendanceController::class, 'index'])
                ->name('tenant.attendance.index');
            Route::get('attendance/manual', [AttendanceController::class, 'manual'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.manual');
            Route::get('attendance/sheet', [AttendanceController::class, 'sheet'])
                ->name('tenant.attendance.sheet');
            Route::get('attendance/schedules', [WorkScheduleController::class, 'index'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.schedules.index');
            Route::post('attendance/schedules', [WorkScheduleController::class, 'store'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.schedules.store');
            Route::put('attendance/schedules/{workSchedule}', [WorkScheduleController::class, 'update'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.schedules.update');
            Route::post('attendance/schedule-assignments', [WorkScheduleController::class, 'assign'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.schedules.assign');
            Route::put('attendance/schedule-assignments/{assignment}', [WorkScheduleController::class, 'updateAssignment'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.schedules.assignments.update');
            Route::delete('attendance/schedule-assignments/{assignment}', [WorkScheduleController::class, 'removeAssignment'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.schedules.assignments.remove');
            Route::post('attendance', [AttendanceController::class, 'store'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.store');
            Route::post('attendance/manual-review', [AttendanceController::class, 'reviewManual'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.manualReview');
            Route::put('attendance/{attendance}', [AttendanceController::class, 'update'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.update');
            Route::delete('attendance/{attendance}', [AttendanceController::class, 'destroy'])
                ->middleware('tenant.auth:manage_attendance')
                ->name('tenant.attendance.destroy');
        });

        // Leave Management & Approval Engine (Requires 'view_leaves' permission)
        Route::middleware(['tenant.auth:view_leaves'])->group(function () {
            Route::get('leaves', [LeaveController::class, 'index'])
                ->name('tenant.leaves.index');
            Route::post('leaves', [LeaveController::class, 'store'])
                ->middleware('tenant.auth:apply_leaves')
                ->name('tenant.leaves.store');
            Route::post('leaves/{leave}/cancel', [LeaveController::class, 'cancel'])
                ->middleware('tenant.auth:delete_leaves,apply_leaves')
                ->name('tenant.leaves.cancel');
            Route::get('leaves/{leave}/document', [LeaveController::class, 'downloadDocument'])
                ->name('tenant.leaves.document');
            Route::post('leaves/{leave}/upload-document', [LeaveController::class, 'uploadDocument'])
                ->name('tenant.leaves.upload-document');

            Route::post('leaves/{leave}/approve', [LeaveController::class, 'approve'])
                ->middleware('tenant.auth:approve_leaves')
                ->name('tenant.leaves.approve');
            Route::post('leaves/{leave}/reject', [LeaveController::class, 'reject'])
                ->middleware('tenant.auth:approve_leaves')
                ->name('tenant.leaves.reject');
        });

        // Payroll & Compensation Management (Requires 'view_payroll' permission)
        Route::middleware(['tenant.auth:view_payroll'])->group(function () {
            Route::get('payroll', [PayrollController::class, 'index'])
                ->name('tenant.payroll.index');
            Route::get('payroll/{payroll}', [PayrollController::class, 'show'])
                ->name('tenant.payroll.show');
            Route::get('payroll/{payroll}/export', [PayrollController::class, 'export'])->name('tenant.payroll.export');
            Route::post('payroll/{payroll}/adjustments', [PayrollController::class, 'adjustment'])->middleware('tenant.auth:process_payroll')->name('tenant.payroll.adjustment');
            Route::put('payroll/{payroll}/adjustments/{adjustment}', [PayrollController::class, 'updateAdjustment'])
                ->scopeBindings()->middleware('tenant.auth:process_payroll')->name('tenant.payroll.adjustment.update');
            Route::delete('payroll/{payroll}/adjustments/{adjustment}', [PayrollController::class, 'removeAdjustment'])
                ->scopeBindings()->middleware('tenant.auth:process_payroll')->name('tenant.payroll.adjustment.destroy');

            // Payroll Processing & Modifications
            Route::post('payroll/generate', [PayrollController::class, 'store'])
                ->middleware('tenant.auth:process_payroll')
                ->name('tenant.payroll.generate');
            Route::post('payroll/{payroll}/approve', [PayrollController::class, 'approve'])
                ->middleware('tenant.auth:approve_payroll,process_payroll')
                ->name('tenant.payroll.approve');
            Route::post('payroll/{payroll}/mark-paid', [PayrollController::class, 'markAsPaid'])
                ->middleware('tenant.auth:mark_paid_payroll,process_payroll')
                ->name('tenant.payroll.mark_paid');
            Route::delete('payroll/{payroll}', [PayrollController::class, 'destroy'])
                ->middleware('tenant.auth:delete_payroll,process_payroll')
                ->name('tenant.payroll.destroy');

            // Salary Structures Matrix
            Route::get('salary-structures', fn () => redirect()->route('tenant.salary_structures.index', request()->query()))
                ->middleware('tenant.auth:manage_salary_structures,process_payroll')
                ->name('tenant.salary_structures.legacy');
            Route::put('salary-structures/{employee}', [SalaryStructureController::class, 'update'])
                ->middleware('tenant.auth:manage_salary_structures,process_payroll')
                ->name('tenant.salary_structures.update');
            Route::get('salary-structures/{employee}/overtime-schedule', [SalaryStructureController::class, 'overtimeSchedule'])
                ->middleware('tenant.auth:manage_salary_structures,process_payroll')
                ->name('tenant.salary_structures.overtime_schedule');
            Route::get('salary-structures/{employee}/package', [SalaryStructureController::class, 'package'])
                ->middleware('tenant.auth:manage_salary_structures,process_payroll')
                ->name('tenant.salary_structures.package');
        });

        // Company Asset Management
        Route::middleware(['tenant.auth:view_assets,view_own_assets'])->group(function () {
            Route::get('assets', [AssetController::class, 'index'])
                ->name('tenant.assets.index');
            Route::get('assets/{asset}', [AssetController::class, 'show'])
                ->name('tenant.assets.show');
        });

        Route::middleware(['tenant.auth:view_assets'])->group(function () {
            Route::post('assets', [AssetController::class, 'store'])
                ->middleware('tenant.auth:create_assets')
                ->name('tenant.assets.store');
            Route::put('assets/{asset}', [AssetController::class, 'update'])
                ->middleware('tenant.auth:edit_assets')
                ->name('tenant.assets.update');
            Route::delete('assets/{asset}', [AssetController::class, 'destroy'])
                ->middleware('tenant.auth:delete_assets')
                ->name('tenant.assets.destroy');

            Route::middleware(['tenant.auth:manage_assets'])->group(function () {
                Route::post('assets/{asset}/assign', [AssetController::class, 'assign'])
                    ->name('tenant.assets.assign');
                Route::post('assets/{asset}/return', [AssetController::class, 'returnAsset'])
                    ->name('tenant.assets.return');
            });
        });

        // Executive Reports & Analytics (Requires 'view_reports' permission)
        Route::middleware(['tenant.auth:view_reports'])->group(function () {
            Route::get('reports/analytics', [ReportController::class, 'analytics'])
                ->name('tenant.reports.analytics');
            Route::get('reports/attendance', [ReportController::class, 'attendance'])
                ->name('tenant.reports.attendance');
            Route::get('reports/payroll', [ReportController::class, 'payroll'])
                ->name('tenant.reports.payroll');
        });

        // Audit Trail & Activity Logs (Requires 'view_audit_logs' permission)
        Route::middleware(['tenant.auth:view_audit_logs'])->group(function () {
            Route::get('audit-logs', [AuditLogController::class, 'index'])
                ->name('tenant.audit_logs.index');
        });

        // Organization Structure (Requires 'view_organization' or 'manage_settings' permission)
        Route::middleware(['tenant.auth:view_organization,manage_settings'])->group(function () {
            Route::get('branches', [BranchController::class, 'index'])->name('tenant.branches.index');
            Route::get('departments', [DepartmentController::class, 'index'])->name('tenant.departments.index');
            Route::get('designations', [DesignationController::class, 'index'])->name('tenant.designations.index');

            Route::middleware(['tenant.auth:create_organization,manage_settings'])->group(function () {
                Route::get('branches/create', [BranchController::class, 'create'])->name('tenant.branches.create');
                Route::post('branches', [BranchController::class, 'store'])->name('tenant.branches.store');
                Route::get('departments/create', [DepartmentController::class, 'create'])->name('tenant.departments.create');
                Route::post('departments', [DepartmentController::class, 'store'])->name('tenant.departments.store');
                Route::get('designations/create', [DesignationController::class, 'create'])->name('tenant.designations.create');
                Route::post('designations', [DesignationController::class, 'store'])->name('tenant.designations.store');
            });

            Route::middleware(['tenant.auth:edit_organization,manage_settings'])->group(function () {
                Route::get('branches/{branch}/edit', [BranchController::class, 'edit'])->name('tenant.branches.edit');
                Route::put('branches/{branch}', [BranchController::class, 'update'])->name('tenant.branches.update');
                Route::get('departments/{department}/edit', [DepartmentController::class, 'edit'])->name('tenant.departments.edit');
                Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('tenant.departments.update');
                Route::get('designations/{designation}/edit', [DesignationController::class, 'edit'])->name('tenant.designations.edit');
                Route::put('designations/{designation}', [DesignationController::class, 'update'])->name('tenant.designations.update');
            });

            Route::middleware(['tenant.auth:delete_organization,manage_settings'])->group(function () {
                Route::delete('branches/{branch}', [BranchController::class, 'destroy'])->name('tenant.branches.destroy');
                Route::delete('departments/{department}', [DepartmentController::class, 'destroy'])->name('tenant.departments.destroy');
                Route::delete('designations/{designation}', [DesignationController::class, 'destroy'])->name('tenant.designations.destroy');
            });
        });

        // Roles & Permissions Matrix Management (Requires 'manage_permissions' permission)
        Route::middleware(['tenant.auth:manage_permissions'])->group(function () {
            Route::get('roles', [RolePermissionController::class, 'index'])
                ->name('tenant.roles.index');
            Route::post('roles', [RolePermissionController::class, 'store'])
                ->name('tenant.roles.store');
            Route::get('roles/{role}/permissions', [RolePermissionController::class, 'edit'])
                ->name('tenant.roles.edit');
            Route::put('roles/{role}/permissions', [RolePermissionController::class, 'update'])
                ->name('tenant.roles.update');
            Route::delete('roles/{role}', [RolePermissionController::class, 'destroy'])
                ->name('tenant.roles.destroy');
        });
    });

    // 3. Workspace warning routes (allowed without auth, but managed by IdentifyTenant & VerifyTenantSubscription)
    Route::get('/workspace/expired', [SubscriptionStatusController::class, 'expired'])
        ->name('tenant.workspace.expired');

    Route::get('/workspace/suspended', function () {
        $tenant = request()->attributes->get('tenant');

        return view('errors.tenant-suspended', ['tenant' => $tenant]);
    })->name('tenant.workspace.suspended');
});
