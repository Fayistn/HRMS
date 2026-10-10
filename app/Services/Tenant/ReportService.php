<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Asset;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Department;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Payroll;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ReportService
{
    /**
     * Compile executive HR analytics and chart data.
     *
     * @return array<string, mixed>
     */
    public function getExecutiveAnalytics(): array
    {
        // 1. Headcount & Employee Stats
        $totalEmployees = Employee::count();
        $activeEmployees = Employee::where('employment_status', 'active')->count();
        $probationEmployees = Employee::where('employment_status', 'probation')->count();
        $terminatedEmployees = Employee::where('employment_status', 'terminated')->count();

        // 2. Department Distribution
        $departments = Department::withCount(['employees' => function ($q) {
            $q->where('employment_status', 'active');
        }])->get();

        $deptLabels = $departments->pluck('name')->toArray();
        $deptCounts = $departments->pluck('employees_count')->toArray();

        // If no departments have staff yet, provide placeholder
        if (empty($deptLabels)) {
            $deptLabels = ['General'];
            $deptCounts = [$activeEmployees];
        }

        // 3. Branch Distribution
        $branches = Branch::withCount(['employees' => function ($q) {
            $q->where('employment_status', 'active');
        }])->get();

        $branchLabels = $branches->pluck('name')->toArray();
        $branchCounts = $branches->pluck('employees_count')->toArray();

        // 4. Last 6 Months Payroll Expense Trend
        $payrollMonths = [];
        $payrollAmounts = [];
        $now = now();

        for ($i = 5; $i >= 0; $i--) {
            $dt = $now->copy()->subMonths($i);
            $m = (int) $dt->format('n');
            $y = (int) $dt->format('Y');

            $payroll = Payroll::where('month', $m)->where('year', $y)->first();

            $payrollMonths[] = $dt->format('M Y');
            $payrollAmounts[] = $payroll ? (float) $payroll->total_net : 0.00;
        }

        // 5. Attendance Rates (Last 30 Days)
        $last30Start = now()->subDays(30)->toDateString();
        $last30End = now()->toDateString();

        $presentCount = Attendance::whereBetween('date', [$last30Start, $last30End])->whereIn('status', ['present', 'late'])->count();
        $absentCount = Attendance::whereBetween('date', [$last30Start, $last30End])->where('status', 'absent')->count();
        $leaveCount = Attendance::whereBetween('date', [$last30Start, $last30End])->where('status', 'on_leave')->count();
        $halfDayCount = Attendance::whereBetween('date', [$last30Start, $last30End])->where('status', 'half_day')->count();

        // 6. Asset Stats
        $totalAssets = Asset::count();
        $assignedAssets = Asset::where('status', 'assigned')->count();
        $availableAssets = Asset::where('status', 'available')->count();
        $maintenanceAssets = Asset::where('status', 'under_maintenance')->count();

        return [
            'totalEmployees' => $totalEmployees,
            'activeEmployees' => $activeEmployees,
            'probationEmployees' => $probationEmployees,
            'terminatedEmployees' => $terminatedEmployees,

            'deptLabels' => $deptLabels,
            'deptCounts' => $deptCounts,

            'branchLabels' => $branchLabels,
            'branchCounts' => $branchCounts,

            'payrollMonths' => $payrollMonths,
            'payrollAmounts' => $payrollAmounts,

            'attendanceStats' => [
                'present' => $presentCount,
                'absent' => $absentCount,
                'leave' => $leaveCount,
                'half_day' => $halfDayCount,
            ],

            'assetStats' => [
                'total' => $totalAssets,
                'assigned' => $assignedAssets,
                'available' => $availableAssets,
                'maintenance' => $maintenanceAssets,
            ],
        ];
    }

    /**
     * Generate an employee attendance summary report across a specific date range.
     *
     * @return array<string, mixed>
     */
    public function getAttendanceSummaryReport(
        string $startDate,
        string $endDate,
        ?int $departmentId = null,
        ?int $branchId = null
    ): array {
        $query = Employee::with(['department', 'branch'])->where('employment_status', 'active');

        if ($departmentId) {
            $query->where('department_id', $departmentId);
        }

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }

        $employees = $query->orderBy('first_name', 'asc')->get();
        $totalDays = CarbonPeriod::create($startDate, $endDate)->count();

        $rows = [];

        foreach ($employees as $emp) {
            $attendances = Attendance::where('employee_id', $emp->id)
                ->whereDate('date', '>=', $startDate)
                ->whereDate('date', '<=', $endDate)
                ->get();

            $confirmedAttendances = $attendances;
            $present = $confirmedAttendances->whereIn('status', ['present', 'late'])->count();
            $late = $confirmedAttendances->where('status', 'late')->count();
            $halfDay = $confirmedAttendances->where('status', 'half_day')->count();
            $onLeave = $attendances->where('status', 'on_leave')->count();
            $holiday = $attendances->where('status', 'holiday')->count();
            $absent = $attendances->where('status', 'absent')->count();

            $totalWorkingDays = max(1, $totalDays - $holiday);
            $effectiveAttendedDays = $present + ($halfDay * 0.5) + $onLeave;
            $rate = min(100.0, round(($effectiveAttendedDays / $totalWorkingDays) * 100, 1));

            $rows[] = [
                'employee' => $emp,
                'present' => $present,
                'late' => $late,
                'half_day' => $halfDay,
                'on_leave' => $onLeave,
                'holiday' => $holiday,
                'absent' => $absent,
                'rate' => $rate,
            ];
        }

        return [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'totalDays' => $totalDays,
            'rows' => $rows,
        ];
    }

    /**
     * Generate an annual company payroll expenditure report.
     *
     * @return array<string, mixed>
     */
    public function getAnnualPayrollReport(int $year): array
    {
        $monthsData = [];
        $annualGross = 0.00;
        $annualDeductions = 0.00;
        $annualNet = 0.00;

        for ($m = 1; $m <= 12; $m++) {
            $payroll = Payroll::where('month', $m)->where('year', $year)->first();

            $gross = $payroll ? (float) $payroll->total_gross : 0.00;
            $ded = $payroll ? (float) $payroll->total_deductions : 0.00;
            $net = $payroll ? (float) $payroll->total_net : 0.00;
            $employees = $payroll ? $payroll->total_employees : 0;
            $status = $payroll ? $payroll->status_label : 'Not Processed';
            $badge = $payroll ? $payroll->status_badge_class : 'bg-light text-muted border';

            $annualGross += $gross;
            $annualDeductions += $ded;
            $annualNet += $net;

            $monthsData[] = [
                'month_num' => $m,
                'month_name' => Carbon::createFromDate($year, $m, 1)->format('F'),
                'gross' => $gross,
                'deductions' => $ded,
                'net' => $net,
                'employees' => $employees,
                'status' => $status,
                'badge_class' => $badge,
                'payroll' => $payroll,
            ];
        }

        return [
            'year' => $year,
            'annualGross' => $annualGross,
            'annualDeductions' => $annualDeductions,
            'annualNet' => $annualNet,
            'months' => $monthsData,
        ];
    }
}
