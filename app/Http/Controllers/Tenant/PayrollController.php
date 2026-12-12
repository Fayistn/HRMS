<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\GeneratePayrollRequest;
use App\Http\Requests\Tenant\SavePayrollAdjustmentRequest;
use App\Models\Tenant\Attendance;
use App\Models\Tenant\Employee;
use App\Models\Tenant\Payroll;
use App\Models\Tenant\PayrollAdjustment;
use App\Models\Tenant\SalarySlip;
use App\Services\Tenant\Money;
use App\Services\Tenant\OvertimeService;
use App\Services\Tenant\PayrollAdjustmentService;
use App\Services\Tenant\PayrollService;
use App\Services\Tenant\SalaryBreakdownService;
use App\Support\PayrollAttendanceSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function adjustment(SavePayrollAdjustmentRequest $request, Payroll $payroll): RedirectResponse
    {
        try {
            $this->adjustmentService->create($payroll, $request->validated());

            return back()->with('success', 'Adjustment recorded and draft recalculated. Review it before approval.');
        } catch (\InvalidArgumentException $error) {
            return back()->withInput()->with('error', $error->getMessage());
        }
    }

    public function updateAdjustment(SavePayrollAdjustmentRequest $request, Payroll $payroll, PayrollAdjustment $adjustment): RedirectResponse
    {
        try {
            $this->adjustmentService->update($payroll, $adjustment, $request->validated());

            return back()->with('success', 'Adjustment saved and draft recalculated. Review it before approval.');
        } catch (\InvalidArgumentException $error) {
            return back()->withInput()->with('error', $error->getMessage());
        }
    }

    public function removeAdjustment(Payroll $payroll, PayrollAdjustment $adjustment): RedirectResponse
    {
        try {
            $this->adjustmentService->remove($payroll, $adjustment);

            return back()->with('success', 'Adjustment removed and draft recalculated.');
        } catch (\InvalidArgumentException $error) {
            return back()->with('error', $error->getMessage());
        }
    }

    public function export(Payroll $payroll): StreamedResponse
    {
        abort_unless(in_array($payroll->status, ['approved', 'paid'], true), 409, 'Approve payroll before exporting the register.');

        return response()->streamDownload(function () use ($payroll): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Employee code', 'Name', 'Period', 'Currency', 'Gross', 'Overtime pay (included in gross)', 'Deductions', 'Net', 'Payment status'], ',', '"', '');
            foreach ($payroll->salarySlips()->with('employee')->get() as $slip) {
                $safe = fn ($value) => preg_match('/^[=+@\-\t\r\n]/', (string) $value) ? "'".$value : $value;
                fputcsv($out, [$safe($slip->employee_snapshot['code'] ?? $slip->employee->employee_code), $safe($slip->employee_snapshot['name'] ?? $slip->employee->full_name),
                    $payroll->formatted_period, $payroll->policy_snapshot['currency'] ?? request()->attributes->get('tenant')->currency,
                    Money::decimal(Money::minor($slip->basic_salary) + Money::minor($slip->total_allowances)),
                    $slip->earnings_breakdown['overtime_pay'] ?? '', $slip->total_deductions, $slip->net_salary, $slip->payment_status], ',', '"', '');
            }
            fclose($out);
        }, 'payroll-'.$payroll->year.'-'.$payroll->month.'.csv', ['Content-Type' => 'text/csv']);
    }

    public function __construct(
        protected PayrollService $payrollService,
        protected PayrollAdjustmentService $adjustmentService
    ) {}

    /**
     * Display payroll dashboard with batches and financial overview.
     */
    public function index(Request $request): View
    {
        $payrolls = Payroll::with(['processor', 'preparedBy'])
            ->orderBy('year', 'desc')
            ->orderBy('month', 'desc')
            ->paginate(12);

        $totalDisbursed = Payroll::where('status', 'paid')->sum('total_net');
        $draftBatchesCount = Payroll::where('status', 'draft')->count();
        $activeEmployeesCount = Employee::where('payroll_enabled', true)->where('employment_status', 'active')->count();

        return view('tenant.payroll.index', [
            'payrolls' => $payrolls,
            'totalDisbursed' => $totalDisbursed,
            'draftBatchesCount' => $draftBatchesCount,
            'activeEmployeesCount' => $activeEmployeesCount,
        ]);
    }

    /**
     * Run batch payroll calculation for a month/year.
     */
    public function store(GeneratePayrollRequest $request): RedirectResponse
    {
        $processor = auth()->user();

        try {
            $payroll = $this->payrollService->generateMonthlyPayroll(
                (int) $request->input('month'),
                (int) $request->input('year'),
                $processor
            );

            return redirect()->route('tenant.payroll.show', $payroll)
                ->with('success', "Payroll calculation for {$payroll->formatted_period} generated successfully. Please review calculations below.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * View detailed breakdown of a specific payroll batch.
     */
    public function show(Payroll $payroll): View
    {
        $payroll->load([
            'processor',
            'salarySlips.employee.branch',
            'salarySlips.employee.department',
            'salarySlips.employee.designation',
            'adjustments.employee',
        ]);

        return view('tenant.payroll.show', [
            'payroll' => $payroll,
            'attendancePendingDays' => $payroll->salarySlips->mapWithKeys(fn (SalarySlip $slip): array => [
                $slip->id => PayrollAttendanceSummary::pendingDays($slip->calculation_snapshot),
            ]),
            'overtimeRows' => $payroll->status === 'draft' ? resolve(OvertimeService::class)->rows(Attendance::with('employee')
                ->whereIn('employee_id', $payroll->salarySlips->pluck('employee_id'))
                ->whereYear('date', $payroll->year)->whereMonth('date', $payroll->month)->get()) : [],
        ]);
    }

    /**
     * Approve and lock a payroll batch.
     */
    public function approve(Payroll $payroll): RedirectResponse
    {
        $approver = auth()->user();

        try {
            $this->payrollService->approvePayroll($payroll, $approver);

            return back()->with('success', "Payroll for {$payroll->formatted_period} has been approved and locked.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Mark a payroll batch as disbursed/paid.
     */
    public function markAsPaid(Payroll $payroll): RedirectResponse
    {
        try {
            $this->payrollService->markPayrollAsPaid($payroll);

            return back()->with('success', "Payroll for {$payroll->formatted_period} marked as Paid. Employee salary slips are now live.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Soft-delete a draft payroll batch.
     */
    public function destroy(Payroll $payroll): RedirectResponse
    {
        try {
            $period = $payroll->formatted_period;
            $this->payrollService->deleteDraft($payroll);

            return redirect()->route('tenant.payroll.index')
                ->with('success', "Payroll batch for {$period} was removed.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Employee self-service view for personal payslips.
     */
    public function mySlips(Request $request): View
    {
        $employee = auth()->user()->employee;
        abort_unless($employee, 403, 'Personal payslips require an employee profile.');
        $slips = $employee ? $this->payrollService->getEmployeeSalarySlips($employee) : collect();

        return view('tenant.payroll.my_slips', [
            'employee' => $employee,
            'slips' => $slips,
        ]);
    }

    /**
     * Printable view of an individual salary slip.
     */
    public function printSlip(SalarySlip $slip): View
    {
        $this->authorizeSlip($slip);

        return view('tenant.payroll.print_slip', [
            'slip' => $slip,
            'pendingDays' => PayrollAttendanceSummary::pendingDays($slip->calculation_snapshot),
        ]);
    }

    public function breakdown(SalarySlip $slip, SalaryBreakdownService $breakdownService): View
    {
        $this->authorizeSlip($slip);

        return view('tenant.payroll.breakdown', [
            'slip' => $slip,
            'breakdown' => $breakdownService->explain($slip),
        ]);
    }

    private function authorizeSlip(SalarySlip $slip): void
    {
        $user = auth()->user();
        $employee = $user->employee;
        $canViewCompanyPayroll = $user->hasPermission('view_payroll');

        if (! $canViewCompanyPayroll && (! $employee || $slip->employee_id !== $employee->id)) {
            abort(403, 'Unauthorized to view this payslip.');
        }

        $slip->load([
            'payroll',
            'employee.branch',
            'employee.department',
            'employee.designation',
        ]);

        abort_if($slip->payroll === null, 404);

        if (! $canViewCompanyPayroll && ! in_array($slip->payroll->status, ['approved', 'paid'], true)) {
            abort(403, 'This payslip has not been published.');
        }

    }
}
