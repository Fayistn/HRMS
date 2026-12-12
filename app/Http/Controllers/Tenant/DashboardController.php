<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Department;
use App\Models\Tenant\Designation;
use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeDocument;
use App\Models\Tenant\LeaveBalance;
use App\Models\Tenant\LeaveType;
use App\Models\Tenant\SalarySlip;
use App\Services\Tenant\AttendanceService;
use App\Services\Tenant\LeaveService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected AttendanceService $attendanceService,
        protected LeaveService $leaveService
    ) {}

    /**
     * Show the main tenant portal dashboard screen.
     */
    public function index(): View
    {
        $tenant = request()->attributes->get('tenant');
        $user = auth()->user();
        $employee = $user->employee;

        $isAdmin = $user->hasPermission('manage_settings') ||
                   $user->hasPermission('view_reports') ||
                   $user->hasPermission('manage_employees') ||
                   $user->hasPermission('create_employees');

        // Admin Overview Dataset
        $stats = [
            'branches' => Branch::count(),
            'departments' => Department::count(),
            'designations' => Designation::count(),
            'employees' => Employee::count(),
            'active_employees' => Employee::where('employment_status', 'active')->count(),
            'on_leave_employees' => Employee::where('employment_status', 'on_leave')->count(),
        ];

        $todayWorkforceAttendance = $this->attendanceService->getDailyAttendanceStats(now()->toDateString());

        $recentEmployees = Employee::with(['branch', 'department', 'designation'])
            ->orderBy('id', 'desc')
            ->take(5)
            ->get();

        $branches = Branch::withCount(['departments', 'employees'])
            ->orderBy('name')
            ->get();

        $expiringDocuments = EmployeeDocument::with('employee')
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [now()->startOfDay(), now()->addDays(60)->endOfDay()])
            ->orderBy('expiry_date', 'asc')
            ->take(5)
            ->get();

        // Employee Self-Service (ESS) Dataset
        $essData = [];
        if ($employee) {
            $employee->load(['branch', 'department', 'designation', 'salaryStructure', 'assets']);

            // Ensure yearly leave balances exist
            $currentYear = (int) now()->format('Y');
            $leaveBalances = LeaveBalance::with('leaveType')
                ->where('employee_id', $employee->id)
                ->where('year', $currentYear)
                ->get();

            if ($leaveBalances->isEmpty()) {
                $this->leaveService->initializeYearlyBalances($employee, $currentYear);
                $leaveBalances = LeaveBalance::with('leaveType')
                    ->where('employee_id', $employee->id)
                    ->where('year', $currentYear)
                    ->get();
            }

            // Employee Today Attendance
            $todayEmpAttendance = $employee->current_shift_attendance;

            // Current Month Attendance Stats
            $startOfMonth = now()->startOfMonth()->toDateString();
            $endOfMonth = now()->endOfMonth()->toDateString();

            $monthAttendances = Attendance::where('employee_id', $employee->id)
                ->whereBetween('date', [$startOfMonth, $endOfMonth])
                ->get();

            $confirmedAttendances = $monthAttendances;
            $monthPresent = $confirmedAttendances->whereIn('status', ['present', 'late'])->count();
            $monthLate = $confirmedAttendances->where('status', 'late')->count();
            $monthHalfDay = $confirmedAttendances->where('status', 'half_day')->count();
            $monthOnLeave = $monthAttendances->where('status', 'on_leave')->count();
            $monthTotalHours = round((float) $confirmedAttendances->sum('total_hours'), 1);

            // Latest published payslip
            $latestSlip = SalarySlip::with('payroll')
                ->where('employee_id', $employee->id)
                ->whereHas('payroll', fn ($q) => $q->whereIn('status', ['approved', 'paid']))
                ->orderBy('id', 'desc')
                ->first();

            // Assigned Company Assets
            $assignedAssets = $employee->assets()->where('status', 'assigned')->get();

            // Recent Leave Requests
            $recentLeaves = $employee->leaveRequests()->with('leaveType')->orderBy('id', 'desc')->take(4)->get();
            $leaveTypes = LeaveType::all();

            $essData = [
                'employee' => $employee,
                'todayAttendance' => $todayEmpAttendance,
                'leaveBalances' => $leaveBalances,
                'leaveTypes' => $leaveTypes,
                'recentLeaves' => $recentLeaves,
                'latestSlip' => $latestSlip,
                'assignedAssets' => $assignedAssets,
                'monthPresent' => $monthPresent,
                'monthLate' => $monthLate,
                'monthHalfDay' => $monthHalfDay,
                'monthOnLeave' => $monthOnLeave,
                'monthTotalHours' => $monthTotalHours,
            ];
        }

        return view('tenant.dashboard_home', [
            'tenant' => $tenant,
            'isAdmin' => $isAdmin,
            'stats' => $stats,
            'todayWorkforceAttendance' => $todayWorkforceAttendance,
            'recentEmployees' => $recentEmployees,
            'branches' => $branches,
            'expiringDocuments' => $expiringDocuments,
            'essData' => $essData,
        ]);
    }
}
