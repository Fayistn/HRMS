<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Tenant\Branch;
use App\Models\Tenant\Department;
use App\Services\Tenant\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        protected ReportService $reportService
    ) {}

    /**
     * Display executive analytics dashboard with Chart.js charts.
     */
    public function analytics(): View
    {
        $analytics = $this->reportService->getExecutiveAnalytics();

        return view('tenant.reports.analytics', [
            'data' => $analytics,
        ]);
    }

    /**
     * Display employee attendance rate summary report.
     */
    public function attendance(Request $request): View
    {
        $startDate = $request->input('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', now()->endOfMonth()->toDateString());
        $deptId = $request->filled('department_id') ? (int) $request->input('department_id') : null;
        $branchId = $request->filled('branch_id') ? (int) $request->input('branch_id') : null;

        $report = $this->reportService->getAttendanceSummaryReport($startDate, $endDate, $deptId, $branchId);
        $departments = Department::all();
        $branches = Branch::where('is_active', true)->get();

        return view('tenant.reports.attendance', [
            'report'      => $report,
            'departments' => $departments,
            'branches'    => $branches,
            'startDate'   => $startDate,
            'endDate'     => $endDate,
        ]);
    }

    /**
     * Display annual company payroll expenditure report.
     */
    public function payroll(Request $request): View
    {
        $year = (int) $request->input('year', (int) now()->format('Y'));
        $report = $this->reportService->getAnnualPayrollReport($year);

        return view('tenant.reports.payroll', [
            'report' => $report,
            'year'   => $year,
        ]);
    }
}
