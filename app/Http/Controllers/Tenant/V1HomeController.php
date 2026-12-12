<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\CompanySetting;
use App\Models\Tenant\Employee;
use App\Models\Tenant\LeaveRequest;
use App\Models\Tenant\Payroll;
use App\Services\Tenant\LicensedUserUsage;
use App\Services\TenantService;
use App\Support\PlanFeatures;
use Illuminate\View\View;

class V1HomeController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();
        $canManage = $user->hasRole('Company Admin') || $user->hasRole('HR Manager');
        $pending = PlanFeatures::allows('leave_management')
            ? ($canManage ? LeaveRequest::where('status', 'pending')->count() : ($user->employee?->leaveRequests()->where('status', 'pending')->count() ?? 0))
            : null;
        $subscription = $user->hasRole('Company Admin') ? resolve(TenantService::class)->getTenant()?->subscription : null;
        $usedUsers = $subscription ? resolve(LicensedUserUsage::class)->current() : null;

        return view('tenant.v1-home', [
            'employeeCount' => PlanFeatures::allows('employee_management') && $user->hasPermission('view_employees') ? Employee::whereIn('employment_status', ['active', 'on_leave'])->count() : null,
            'pendingLeave' => $pending,
            'draftCount' => PlanFeatures::allows('payroll_processing') && $user->hasPermission('view_payroll') ? Payroll::where('status', 'draft')->count() : null,
            'settingsReviewed' => $user->hasPermission('manage_settings') ? (bool) CompanySetting::findOrFail(1)->reviewed_at : null,
            'allocatedUsers' => $subscription?->allocated_users,
            'usedUsers' => $usedUsers,
        ]);
    }
}
